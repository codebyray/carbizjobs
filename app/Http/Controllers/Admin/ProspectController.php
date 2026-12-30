<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\EarlyAccessInvitation;
use App\Models\EmployerProspect;
use App\Models\PlatformSetting;
use App\Models\ProspectActivity;
use App\Models\State;
use App\Services\FoundingProgram;
use App\Services\InvitationDelivery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ProspectController
{
    public function index(Request $request): View
    {
        $waitlist = null;
        if ($request->has('waitlist')) {
            abort_unless($request->user()->can(['users.view', 'users.update']), 403);
            $id = $request->validate(['waitlist' => 'required|integer|min:1'])['waitlist'];
            $waitlist = EarlyAccessInvitation::where('role', 'employer')->whereNotNull('email')
                ->where('status', 'pending')->findOrFail($id);
        }

        $filters = $request->validate([
            'q' => 'nullable|string|max:150',
            'state' => 'nullable|required_with:city|string|size:2|exists:states,code',
            'city' => 'nullable|string|max:100',
            'stage' => ['nullable', 'string', Rule::in(array_keys(EmployerProspect::STAGES))],
            'owner' => 'nullable|integer|min:1',
            'when' => 'nullable|in:due,upcoming,unscheduled',
        ]);
        $query = EmployerProspect::with('owner:id,name')
            ->when($filters['state'] ?? null, fn ($q, $state) => $q->where('state', $state))
            ->when($filters['city'] ?? null, fn ($q, $city) => $q->whereRaw('lower(city) = ?', [Str::lower($city)]))
            ->when($filters['stage'] ?? null, fn ($q, $stage) => $q->where('stage', $stage))
            ->when($filters['owner'] ?? null, fn ($q, $owner) => $q->where('owner_id', $owner));
        if (filled($filters['q'] ?? null)) {
            $pattern = '%'.strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function ($q) use ($pattern) {
                foreach (['name', 'contact', 'email', 'city', 'state', 'source', 'phone'] as $field) {
                    $q->orWhereRaw("$field LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }
        if ($when = $filters['when'] ?? null) {
            match ($when) {
                'due' => $query->due(),
                'upcoming' => $query->where('follow_up_on', '>=', today('UTC')->addDay()->toDateString()),
                'unscheduled' => $query->whereNull('follow_up_on')->whereNotIn('stage', ['closed', 'registered']),
            };
        }
        $prospects = $query->orderByRaw('case when follow_up_on is null then 1 else 0 end')
            ->orderBy('follow_up_on')->latest('id')->paginate(20)->appends($filters);

        return view('admin.prospects', compact('filters', 'prospects', 'waitlist') + [
            'total' => EmployerProspect::count(), 'due' => EmployerProspect::due()->count(),
            'mine' => EmployerProspect::due()->where('owner_id', $request->user()->id)->count(),
            'registered' => EmployerProspect::whereNotNull('registered_at')->count(),
        ] + $this->options());
    }

    private function options(): array
    {
        return [
            'owners' => EmployerProspect::owners(), 'stages' => EmployerProspect::STAGES,
            'states' => State::orderBy('name')->pluck('name', 'code'),
        ];
    }

    private function details(Request $request, bool $creating): array
    {
        $rules = [
            'name' => 'required|string|max:150', 'contact' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:40', 'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|size:2|exists:states,code', 'source' => 'nullable|string|max:80',
        ];
        if ($creating) {
            if (is_string($request->input('email'))) {
                $request->merge(['email' => Str::lower($request->input('email'))]);
            }
            $rules['email'] = 'bail|required|string|email|max:255|unique:employer_prospects,email|unique:users,email';
            $rules['follow_up_on'] = 'nullable|date_format:Y-m-d|after_or_equal:today';
        } else {
            $rules['stage'] = 'required|in:new,contacted,interested,closed';
        }

        return $request->validate($rules, ['email.unique' => 'A prospect or account already uses that email address.']);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->details($request, true);
        $prospect = DB::transaction(function () use ($request, $data) {
            $prospect = EmployerProspect::create($data + ['owner_id' => $request->user()->id]);
            $prospect->log($request->user(), 'created');
            AdminAuditEvent::begin($request->user(), $prospect, 'prospect-created')->finish('completed');

            return $prospect;
        });

        return to_route('admin.prospects.show', $prospect)->with('notice', 'Prospect added.');
    }

    public function show(Request $request, EmployerProspect $prospect): View
    {
        $user = $request->user();
        $canInvite = $user->can(['users.view', 'users.update']);
        $canReview = $user->can(['employers.view', 'subscriptions.manage']);
        $prospect->load('owner:id,name');
        if ($prospect->user_id && $user->can('employers.view')) {
            $prospect->load('account.employers.foundingMembership');
        }

        return view('admin.prospect', [
            'prospect' => $prospect, 'channels' => ProspectActivity::CHANNELS,
            'activities' => $prospect->activities()->with('actor:id,name')->latest('id')->paginate(15),
            'canInvite' => $canInvite, 'canReview' => $canReview,
            'invitation' => $canInvite ? $prospect->invitation : null,
            'founding' => $canInvite && $canReview && $prospect->open() && FoundingProgram::overview()['open'],
            'paused' => PlatformSetting::registrationMode('employer') === 'paused',
        ] + $this->options());
    }

    public function update(Request $request, EmployerProspect $prospect): RedirectResponse
    {
        $data = $this->details($request, false);
        DB::transaction(function () use ($request, $prospect, $data) {
            $row = EmployerProspect::lockForUpdate()->findOrFail($prospect->id);
            if ($row->registered_at) {
                throw ValidationException::withMessages(['stage' => 'Registered prospects cannot be reopened.']);
            }
            $before = $row->stage;
            $row->fill($data);
            if (! $row->open()) {
                $row->follow_up_on = null;
                $row->reminder_version++;
            }
            $row->save();
            $changed = $before !== $row->stage;
            $row->log($request->user(), 'updated', $changed ? EmployerProspect::STAGES[$before].' → '.EmployerProspect::STAGES[$row->stage] : null);
            $event = AdminAuditEvent::begin($request->user(), $row, 'prospect-updated');
            $event->compare(['stage' => $before], ['stage' => $row->stage]);
            $event->finish('completed');
        });

        return back()->with('notice', 'Prospect updated.');
    }

    public function activity(Request $request, EmployerProspect $prospect): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in(array_keys(ProspectActivity::CHANNELS))],
            'body' => 'required|string|max:4000',
        ]);
        DB::transaction(function () use ($request, $prospect, $data) {
            $row = EmployerProspect::lockForUpdate()->findOrFail($prospect->id);
            if ($data['kind'] !== 'note') {
                $row->recordContact();
            }
            $row->log($request->user(), $data['kind'], $data['body']);
            AdminAuditEvent::begin($request->user(), $row, 'prospect-contact')->finish('completed');
        });

        return to_route('admin.prospects.show', $prospect)->with('notice', 'Activity recorded.');
    }

    private function requireOpen(EmployerProspect $row): void
    {
        if (! $row->open()) {
            throw ValidationException::withMessages(['stage' => 'This prospect is no longer open.']);
        }
    }

    public function followUp(Request $request, EmployerProspect $prospect): RedirectResponse
    {
        $data = $request->validate([
            'owner_id' => ['required', 'integer', Rule::in(EmployerProspect::owners()->keys())],
            'follow_up_on' => 'present|nullable|date_format:Y-m-d|after_or_equal:today',
        ]);
        DB::transaction(function () use ($request, $prospect, $data) {
            $row = EmployerProspect::lockForUpdate()->findOrFail($prospect->id);
            $this->requireOpen($row);
            $before = ['owner_id' => $row->owner_id, 'follow_up_on' => $row->follow_up_on?->toDateString()];
            $row->fill($data);
            if ($row->isClean()) {
                return;
            }
            $row->reminder_version++;
            $row->save();
            $row->log($request->user(), 'follow-up', $row->owner->name.' · '.($data['follow_up_on'] ?? 'No reminder'));
            $event = AdminAuditEvent::begin($request->user(), $row, 'prospect-follow-up');
            $event->compare($before, ['owner_id' => $row->owner_id, 'follow_up_on' => $row->follow_up_on?->toDateString()]);
            $event->finish('completed');
        });

        return back()->with('notice', 'Follow-up saved.');
    }

    public function invite(Request $request, EmployerProspect $prospect): RedirectResponse
    {
        $data = $request->validate(['program' => 'required|in:early,founding', 'action' => 'required|in:send,approve']);
        $founding = $data['program'] === 'founding';
        if ($founding) {
            abort_unless($request->user()->can(['employers.view', 'subscriptions.manage']), 403);
            if (! FoundingProgram::overview()['open']) {
                throw ValidationException::withMessages(['program' => 'Founding employer applications are unavailable.']);
            }
        }

        DB::transaction(function () use ($request, $prospect, $founding, $data) {
            $invite = EarlyAccessInvitation::where('email', $prospect->email)->where('role', 'employer')->lockForUpdate()->first();
            $row = EmployerProspect::lockForUpdate()->findOrFail($prospect->id);
            $this->requireOpen($row);
            if ($data['action'] === 'approve' ? $invite?->state() !== 'pending' : $invite !== null) {
                throw ValidationException::withMessages(['action' => 'Review the existing invitation in Early access.']);
            }
            $invite ??= new EarlyAccessInvitation(['email' => $row->email, 'role' => 'employer']);
            InvitationDelivery::issue($request->user(), $invite, 7, founding: $founding);
            AdminAuditEvent::begin($request->user(), $invite, 'invite-'.$data['action'])->finish('completed');
            AdminAuditEvent::begin($request->user(), $row, 'prospect-invite')->finish('completed');
        }, 3);

        return to_route('admin.prospects.show', $prospect)->with('notice', 'Invitation queued for delivery.');
    }
}
