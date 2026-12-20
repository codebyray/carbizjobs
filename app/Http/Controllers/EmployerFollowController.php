<?php

namespace App\Http\Controllers;

use App\Models\Employer;
use App\Models\JobListing;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class EmployerFollowController
{
    public function index(Request $request): View
    {
        $follows = $request->user()->employerFollows()->withPublicEmployer()->latest('id')->paginate(12);

        return view('candidate.following', compact('follows'));
    }

    // A guest returns here after signing in. Following still requires a deliberate PUT.
    public function profile(int $company): RedirectResponse
    {
        return redirect()->to(Employer::has('publicOpenings')->findOrFail($company)->publicUrl());
    }

    public function store(Request $request, int $company): RedirectResponse
    {
        $employer = Employer::has('publicOpenings')->findOrFail($company);
        $follow = DB::transaction(function () use ($request, $employer) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            $follow = $user->employerFollows()->where('employer_id', $employer->id)->firstOrNew();
            if (! $follow->exists) {
                $follow->employer()->associate($employer);
                $follow->fill(['name' => $employer->name, 'filters' => [], 'frequency' => 'weekly', 'is_enabled' => true]);
                $follow->startWindow();
                $follow->save();
            }

            return $follow;
        });

        return $this->destination($request, $company)->with('followCompany', $company)->with('notice', $follow->wasRecentlyCreated
            ? 'Following '.$employer->name.'. New openings are checked weekly.' : 'You already follow this employer.');
    }

    public function update(Request $request, int $company): RedirectResponse
    {
        $frequency = $request->validate(['frequency' => 'required|in:daily,weekly,paused'])['frequency'];
        DB::transaction(function () use ($request, $company, $frequency) {
            $follow = $request->user()->employerFollows()->where('employer_id', $company)->lockForUpdate()->firstOrFail();
            $follow->is_enabled = $frequency !== 'paused';
            if ($follow->is_enabled) {
                $follow->frequency = $frequency;
            }
            if ($follow->isDirty('is_enabled')) {
                $follow->startWindow();
            } elseif ($follow->isDirty('frequency')) {
                $follow->next_check_at = $follow->last_checked_at->copy()->addDays($frequency === 'daily' ? 1 : 7);
            }
            $follow->save();
        });

        return to_route('candidate.following.index', ['page' => max(1, $request->integer('page', 1))])->with('notice', 'Employer updates saved.');
    }

    public function destroy(Request $request, int $company): RedirectResponse
    {
        $request->user()->employerFollows()->where('employer_id', $company)->firstOrFail()->delete();

        return $this->destination($request, $company)->with('followCompany', $company)->with('notice', 'Employer unfollowed.');
    }

    private function destination(Request $request, int $company): RedirectResponse
    {
        // Public and account pages can live on different hosts. Rebuild known URLs only.
        if ($request->input('from') === 'directory') {
            $filters = array_filter($request->only('q', 'location', 'radius', 'type', 'sort', 'page'), 'is_scalar');

            return redirect()->to(route('companies.index', $filters).'#company-'.$company);
        }
        if ($request->input('from') === 'profile' && $employer = Employer::has('publicOpenings')->find($company)) {
            return redirect()->to($employer->publicUrl());
        }
        if ($request->input('from') === 'listing' && $job = JobListing::publiclyAttributed()->where('employer_id', $company)->find($request->integer('job'))) {
            return redirect()->to($job->publicUrl());
        }

        return to_route('candidate.following.index');
    }
}
