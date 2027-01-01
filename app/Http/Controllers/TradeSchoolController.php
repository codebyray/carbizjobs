<?php

namespace App\Http\Controllers;

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\State;
use App\Models\TradeSchool;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TradeSchoolController
{
    public function directory(Request $request): Response
    {
        $page = $request->integer('page', 1);
        abort_if(is_array($request->query('q')) || is_array($request->query('state')) || $page < 1 || $page > 100000, 404);
        $q = trim(mb_substr((string) $request->query('q'), 0, 100));
        $state = strtoupper((string) $request->query('state'));
        $states = State::orderBy('name')->pluck('name', 'code');
        abort_if($state !== '' && ! $states->has($state), 404);
        $schools = TradeSchool::verified()->select(['id', 'name', 'city', 'state_code'])->withCount('programs')
            ->with(['programs' => fn ($programs) => $programs->select(['id', 'name', 'trade_school_id'])->limit(3)])
            ->when($state !== '', fn ($query) => $query->where('state_code', $state))
            ->when($q !== '', fn ($query) => $query->where(fn ($match) => $match->whereLike('name', "%$q%")
                ->orWhereLike('city', "%$q%")->orWhereHas('programs', fn ($program) => $program
                ->where(fn ($fields) => $fields->whereLike('name', "%$q%")->orWhereLike('credential', "%$q%")->orWhereLike('description', "%$q%")))))
            ->orderBy('name')->orderBy('id')->paginate(12)->withQueryString();
        $indexable = ! $request->query() && $schools->isNotEmpty();

        return response()->view('schools.directory', compact('q', 'state', 'states', 'schools', 'indexable'), 200,
            $indexable ? [] : ['X-Robots-Tag' => 'noindex, follow']);
    }

    public function show(string $slug, int $id): View
    {
        $school = TradeSchool::verified()->with('programs')->findOrFail($id);
        abort_unless(route('schools.show', [$slug, $id]) === $school->publicUrl(), 404);
        $sources = $school->sourceIds();
        $jobs = $school->jobs()->publiclyAttributed()->forHiring()->whereIn('job_listings.employer_id', $sources)
            ->with('employer')->orderByDesc('published_at')->get();
        $events = $school->events()->visible()->whereIn('hiring_events.employer_id', $sources)
            ->with('company')->orderBy('starts_at')->get();

        return view('schools.show', compact('school', 'jobs', 'events'));
    }

    public function queue(Request $request): View
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:pending,verified,declined,suspended']);
        $schools = TradeSchool::with('company.user')->has('company')
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->whereLike('name', "%$term%"))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($request->integer('company'), fn ($query, $id) => $query->where('employer_id', $id))
            ->when($request->integer('school'), fn ($query, $id) => $query->whereKey($id))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('updated_at')->paginate(12)->withQueryString();

        return view('admin.schools', compact('schools', 'filters'));
    }

    public function review(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer', 'decision' => 'required|in:verified,declined,suspended',
            'feedback' => 'required_unless:decision,verified|nullable|string|max:500',
        ]);
        DB::transaction(function () use ($id, $request, $data) {
            $school = TradeSchool::lockForUpdate()->findOrFail($id);
            $company = $school->company()->where('user_id', $school->owner_id)->firstOrFail();
            abort_if($school->owner_id === $request->user()->id, 403);
            $decision = $data['decision'];
            $allowed = match ($school->status) {
                'pending' => ['verified', 'declined'],
                'verified' => ['suspended'],
                'suspended' => ['verified', 'declined'],
                default => [],
            };
            if ($school->revision !== (int) $data['revision'] || ! in_array($decision, $allowed, true)) {
                throw ValidationException::withMessages(['decision' => 'The school has changed. Review the latest submission.']);
            }
            if ($decision === 'verified' && ($company->status !== EmployerStatus::Active || $school->name !== $company->name)) {
                throw ValidationException::withMessages(['decision' => 'An approved organization with the submitted name is required.']);
            }
            $audit = AdminAuditEvent::begin($request->user(), $company, 'school-'.$decision);
            $audit->previous_status = $school->status;
            $audit->new_status = $school->status = $decision;
            $audit->comment = $school->feedback = $data['feedback'] ?? null;
            $school->reviewer_id = $request->user()->id;
            $school->reviewed_at = now();
            $school->revision++;
            $school->saveOrFail();
            $audit->finish('completed');
            NoticeCenter::send($company->user, NoticeTopic::Companies, 'Trade school review',
                $school->name.' · '.ucfirst($decision).'. View your school profile for details.',
                'employer.schools.index', ['company' => $company->id]);
        }, 3);

        return back()->with('notice', 'School review saved.');
    }
}
