<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\HiringEvent;
use App\Models\JobListing;
use App\Models\SchoolPartnership;
use App\Models\State;
use App\Models\TradeSchool;
use App\Rules\PublicWebLink;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SchoolController
{
    public function index(Request $request): View
    {
        $companies = $request->user()->employers()->where('status', EmployerStatus::Active)->orderBy('name')->get();
        $company = $request->filled('company') ? $companies->find($request->integer('company')) : $companies->first();
        abort_if($request->filled('company') && ! $company, 404);
        $target = $request->filled('school') ? TradeSchool::verified()->findOrFail($request->integer('school')) : null;
        $school = $company ? TradeSchool::where('employer_id', $company->id)->where('owner_id', $request->user()->id)->first() : null;
        $live = $school && TradeSchool::verified()->whereKey($school)->exists();
        $outgoing = $company ? SchoolPartnership::with('school')->where('owner_id', $request->user()->id)
            ->where('employer_id', $company->id)->latest('updated_at')->get() : collect();
        $incoming = $school ? $school->partnerships()->eligible()->with('company')->latest('updated_at')->get() : collect();
        $states = State::orderBy('name')->pluck('name', 'code');
        $boards = [];
        $programIds = [];
        if ($live) {
            $sources = $school->sourceIds();
            $programIds = $school->jobs()->pluck('school_job_listings.school_program_id', 'job_listings.id')->all();
            foreach (['jobs', 'events'] as $kind) {
                $items = $this->available($kind, $sources)->get();
                $selected = $school->{$kind}()->allRelatedIds()->flip();
                $boards[$kind] = $items->partition(fn ($item) => $selected->has($item->id));
            }
        }

        return view('employer.schools.index', compact('companies', 'company', 'target', 'school', 'live', 'states', 'outgoing', 'incoming', 'boards', 'programIds'));
    }

    public function submit(Request $request, int $company): RedirectResponse
    {
        $data = $request->validate([
            'city' => 'required|string|max:100', 'state_code' => 'required|string|size:2|exists:states,code',
            'website' => ['required', 'string', 'max:500', new PublicWebLink],
            'summary' => 'required|string|min:20|max:1500', 'evidence' => 'required|string|min:10|max:1000',
            'revision' => 'required|integer|min:0', 'authorized' => 'accepted',
        ]);
        DB::transaction(function () use ($request, $company, $data) {
            $organization = $request->user()->employers()->where('status', EmployerStatus::Active)->lockForUpdate()->findOrFail($company);
            $school = TradeSchool::where('employer_id', $company)->lockForUpdate()->first() ?? new TradeSchool;
            abort_if($school->status === 'suspended' || ($school->exists && $school->owner_id !== $organization->user_id), 403);
            if ((int) $data['revision'] !== (int) $school->revision) {
                throw ValidationException::withMessages(['revision' => 'Reload to see the latest school details.']);
            }
            $school->employer_id = $company;
            $school->owner_id = $organization->user_id;
            $school->name = $organization->name;
            foreach (['city', 'state_code', 'website', 'summary', 'evidence'] as $field) {
                $school->{$field} = $data[$field];
            }
            $school->status = 'pending';
            $school->revision = (int) $school->revision + 1;
            $school->feedback = $school->reviewer_id = $school->reviewed_at = null;
            $school->saveOrFail();
            NoticeCenter::admins(NoticeTopic::CompanyQueue, 'School verification requested', $school->name.' is ready for review.',
                'admin.schools.index', ['school' => $school->id], $school->owner_id);
        }, 3);

        return to_route('employer.schools.index', compact('company'))->with('notice', 'School submitted for verification.');
    }

    private function managed(Request $request, int $id): TradeSchool
    {
        return TradeSchool::verified()->where('owner_id', $request->user()->id)->lockForUpdate()->findOrFail($id);
    }

    public function program(Request $request, int $id, ?int $program = null): RedirectResponse
    {
        DB::transaction(function () use ($request, $id, $program) {
            $school = $this->managed($request, $id);
            $item = $program !== null ? $school->programs()->findOrFail($program) : $school->programs()->make();
            if ($request->isMethod('delete')) {
                $item->delete();

                return;
            }
            $data = $request->validate([
                'name' => ['required', 'string', 'max:120', Rule::unique('school_programs')->where('trade_school_id', $id)->ignore($item)],
                'credential' => 'required|string|max:80', 'months' => 'required|integer|min:1|max:120',
                'format' => ['required', Rule::in(TradeSchool::FORMATS)], 'description' => 'required|string|max:1000',
                'url' => ['nullable', 'string', 'max:500', new PublicWebLink],
            ]);
            $item->fill($data)->saveOrFail();
        }, 3);

        return back()->with('notice', $request->isMethod('delete') ? 'Program removed.' : 'Program published.');
    }

    private function available(string $kind, array $sources): Builder
    {
        return $kind === 'jobs'
            ? JobListing::publiclyAttributed()->forHiring()->whereIn('employer_id', $sources)->select(['id', 'title', 'employer_id', 'city', 'state_code', 'workplace', 'slug', 'is_confidential'])->with('employer')->orderBy('title')
            : HiringEvent::visible()->whereIn('employer_id', $sources)->with('company')->orderBy('starts_at');
    }

    public function feature(Request $request, int $id, string $kind): RedirectResponse
    {
        $item = $request->validate(['item' => 'required|integer|min:1'])['item'];
        DB::transaction(function () use ($request, $id, $kind, $item) {
            $school = $this->managed($request, $id);
            if ($request->isMethod('delete')) {
                $school->{$kind}()->detach($item);

                return;
            }
            $entry = $this->available($kind, $school->sourceIds())->findOrFail($item);
            $pivot = ['employer_id' => $entry->employer_id];
            if ($kind === 'jobs') {
                $request->validate(['school_program_id' => ['nullable', 'integer', 'min:1', Rule::exists('school_programs', 'id')->where('trade_school_id', $school->id)]]);
                $program = $request->integer('school_program_id') ?: null;
                $previous = $school->jobs()->whereKey($entry)->first();
                if ($previous && $previous->pivot->school_program_id === $program) {
                    return;
                }
                $pivot += ['school_program_id' => $program, 'featured_at' => now()];
            }
            $school->{$kind}()->syncWithoutDetaching([$item => $pivot]);
        }, 3);

        return back()->with('notice', $request->isMethod('delete') ? 'Removed from the school page.' : 'Added to the school page.');
    }
}
