<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Http\Requests\HiringEventRequest;
use App\Jobs\NotifyEventAttendees;
use App\Models\Employer;
use App\Models\HiringEvent;
use App\Models\PlatformSetting;
use App\Services\EmployerTrust;
use App\Services\EventAttendance;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class HiringEventController
{
    private function companies(Request $request): Builder
    {
        return Employer::where('user_id', $request->user()->id)->where('status', EmployerStatus::Active);
    }

    public function index(Request $request): View
    {
        $input = $request->validate(['company' => 'nullable|integer|min:1', 'tab' => 'sometimes|in:upcoming,drafts,history', 'visits' => 'sometimes|boolean']);
        $companies = $this->companies($request)->orderBy('name')->get(['id', 'name']);
        $company = isset($input['company']) ? $companies->find($input['company']) ?? abort(404) : null;
        $tab = $input['tab'] ?? 'upcoming';
        $visits = $request->boolean('visits');
        $query = HiringEvent::ownedBy($request->user())->with('company:id,name')
            ->when($visits, fn ($q) => $q->whereNotNull('visit_type'))
            ->when($company, fn ($q) => $q->where('employer_id', $company->id));
        $events = match ($tab) {
            'drafts' => $query->whereNull('published_at')->latest('updated_at'),
            'history' => $query->whereNotNull('published_at')->where(fn ($q) => $q->whereNotNull('cancelled_at')
                ->orWhere('ends_at', '<=', now()))->latest('starts_at'),
            default => $query->whereNotNull('published_at')->whereNull('cancelled_at')->where('ends_at', '>', now())->orderBy('starts_at'),
        };
        $events = $events->orderBy('id')->paginate(12)->withQueryString();

        return view('employer.events.index', compact('events', 'companies', 'company', 'tab', 'visits'));
    }

    public function create(Request $request, int $company): View
    {
        $event = new HiringEvent;
        if ($request->boolean('visit')) {
            $event->visit_type = 'shop_tour';
            $event->capacity = 1;
        }

        return $this->form($this->companies($request)->findOrFail($company), $event);
    }

    public function edit(Request $request, int $id): View
    {
        $event = HiringEvent::ownedBy($request->user())->findOrFail($id);
        abort_unless($event->editable(), 404);

        return $this->form($event->company, $event);
    }

    private function form(Employer $company, HiringEvent $event): View
    {
        $jobs = $company->publicOpenings()->forHiring()->orderBy('title')->get();
        $selected = $event->exists ? $event->openings()->pluck('job_listings.id')->all() : [];

        return view('employer.events.form', compact('company', 'event', 'jobs', 'selected'));
    }

    public function save(HiringEventRequest $request, int $company, ?int $id = null): RedirectResponse
    {
        $details = $request->details();
        $event = DB::transaction(function () use ($request, $company, $id, $details) {
            $host = $this->companies($request)->lockForUpdate()->findOrFail($company);
            $event = new HiringEvent;
            if ($id !== null) {
                $event = $this->locked($request, $id);
                abort_unless($event->employer_id === $host->id && $event->editable(), 404);
                if ((bool) $event->visit_type !== (bool) $details['visit_type']) {
                    throw ValidationException::withMessages(['visit_type' => 'Create a separate appointment to switch between a visit and a hiring event.']);
                }
                $event->revision++;
            } else {
                $event->owner_id = $request->user()->id;
                $event->employer_id = $host->id;
                $event->revision = 1;
            }

            $ids = $request->validated('jobs', []);
            if ($ids && $host->publicOpenings()->forHiring()->whereKey($ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['jobs' => 'Select only live, public openings from this company.']);
            }
            $event->forceFill($details);
            if ($event->exists) {
                EventAttendance::checkEdit($event);
            }
            if (! $event->published_at) {
                $label = Str::ascii($event->title.' '.$host->name.' '.$event->location());
                $event->slug = rtrim(substr(Str::slug(preg_replace('/[^a-z0-9]+/i', ' ', $label)), 0, 160), '-') ?: 'hiring-event';
            }
            $event->saveOrFail();
            $event->jobs()->sync($ids);
            if ($event->published_at && $event->accept_rsvps) {
                if ($event->wasChanged(['instructions', 'visitor_requirements', 'registration_closes_at', 'title'])) {
                    NotifyEventAttendees::dispatch($event->id, 'updated')->afterCommit();
                }
                EventAttendance::promote($event);
            }

            return $event;
        });

        return to_route('employer.events.show', $event)->with('notice', $event->published_at ? 'Event updated.' : 'Event draft saved.');
    }

    private function locked(Request $request, int $id): HiringEvent
    {
        $event = HiringEvent::ownedBy($request->user())->lockForUpdate()->findOrFail($id);
        if ($event->revision !== $request->integer('revision')) {
            throw ValidationException::withMessages(['revision' => 'This event changed. Reopen it before making changes.']);
        }

        return $event;
    }

    public function change(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['action' => 'required|in:publish,cancel,discard', 'revision' => 'required|integer|min:1']);
        $action = $input['action'];
        DB::transaction(function () use ($request, $id, $action) {
            $event = $this->locked($request, $id);
            if ($action === 'discard') {
                abort_if($event->published_at, 404);
                $event->delete();

                return;
            }
            if ($action === 'publish') {
                abort_if($event->published_at || ! PlatformSetting::option('posting'), 403);
                if (! $event->starts_at->isFuture() || $event->registration_closes_at?->lte(now())) {
                    throw ValidationException::withMessages(['starts_at' => 'Update the event start and registration deadline before publishing.']);
                }
                $event->published_at = now();
            } else {
                abort_unless($event->published_at && ! $event->cancelled_at && $event->ends_at->isFuture(), 404);
                $event->cancelled_at = now();
                if ($event->accept_rsvps) {
                    NotifyEventAttendees::dispatch($event->id, 'cancelled')->afterCommit();
                }
            }
            $event->revision++;
            $event->saveOrFail();
        });

        return match ($action) {
            'discard' => to_route('employer.events.index', ['tab' => 'drafts'])->with('notice', 'Draft discarded.'),
            'publish' => to_route('employer.events.show', $id)->with('notice', 'Hiring event published.'),
            'cancel' => to_route('employer.events.show', $id)->with('notice', 'Hiring event cancelled.'),
        };
    }

    public function show(Request $request, int $id): View
    {
        $event = HiringEvent::ownedBy($request->user())->findOrFail($id);

        $event->loadCount(['confirmed', 'waiting']);
        $slots = $event->slots()->with(['booking' => fn ($q) => $q->eligibleFor($event)->with('user:id,name')])->withExists('booking')->get();
        $guests = $event->registrations()->eligibleFor($event)->where('status', '!=', 'cancelled')
            ->with(['user:id,name', 'slot', 'visit:id,event_registration_id,checked_in_at'])->orderBy('status')->orderBy('id')->paginate(20);

        return view('employer.events.show', ['event' => $event, 'jobs' => $event->openings()->get(), 'slots' => $slots, 'guests' => $guests]);
    }

    public function preview(Request $request, int $id): Response
    {
        return $this->page(HiringEvent::ownedBy($request->user())->findOrFail($id), true);
    }

    public function landing(string $slug, int $id): Response|RedirectResponse
    {
        $event = HiringEvent::publicPage()->findOrFail($id);
        if ($slug !== $event->slug) {
            return redirect()->to($event->publicUrl(), 301);
        }

        return $this->page($event, false);
    }

    private function page(HiringEvent $event, bool $preview): Response
    {
        $company = $event->company;
        $careers = Employer::publicCareers()->whereKey($company)->exists();
        $jobs = $event->cancelled_at ? collect() : $event->openings()->with('employmentType')->get();

        $trust = $event->cancelled_at ? null : EmployerTrust::forCompany($company);

        return response()->view('hiring-event', compact('trust', 'event', 'company', 'jobs', 'careers', 'preview'))
            ->header('Cache-Control', 'private, no-store');
    }
}
