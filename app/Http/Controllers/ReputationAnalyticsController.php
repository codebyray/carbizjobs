<?php

namespace App\Http\Controllers;

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Services\HiringFeedback;
use App\Services\HiringRecommendations;
use App\Services\ReputationAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReputationAnalyticsController
{
    private function approved(Request $request, Employer $company): Builder
    {
        return EmployerReputation::current()->where('employer_id', $company->id)->where('owner_id', $request->user()->id)
            ->where('on_hold', false)->whereNotNull('published')
            ->select(['employer_reputations.id', 'published', 'previous_scores', 'published_themes']);
    }

    public function employer(Request $request, ReputationAnalytics $analytics): Response
    {
        $data = $request->validate(['company' => 'sometimes|integer|min:1']);
        $companies = $request->user()->employers()->where('status', EmployerStatus::Active)
            ->orderBy('name')->get(['id', 'name', 'user_id', 'status', 'business_type']);
        $company = isset($data['company']) ? $companies->find($data['company']) ?? abort(404) : $companies->first();
        $profile = $company ? $this->approved($request, $company)->first() : null;
        $benchmarks = $company ? $analytics->benchmarks($company) : [];
        $tips = $profile ? HiringRecommendations::forProfile($profile) : [];
        $active = $profile?->improvements()->where('status', 'active')->orderBy('review_on')->get()->keyBy('category') ?? collect();
        $closed = $profile?->improvements()->whereNotNull('finished_at')->latest('finished_at')->limit(10)->get() ?? collect();

        return response()->view('employer.reputation-analytics', compact('company', 'companies', 'profile', 'benchmarks', 'tips', 'active', 'closed'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Employer $company): RedirectResponse
    {
        $data = $request->validate([
            'snapshot' => 'required|string|max:48',
            'category' => ['required', Rule::in(array_keys(HiringFeedback::RATINGS))],
            'plan' => 'required|string|min:10|max:400',
            'target' => 'required|numeric|between:1,5|decimal:0,1',
            'review_on' => 'required|date_format:Y-m-d|after:today',
        ]);
        DB::transaction(function () use ($request, $company, $data) {
            $profile = $this->approved($request, $company)->lockForUpdate()->firstOrFail();
            $score = $profile->published['categories'][$data['category']] ?? null;
            if (! $score || $data['snapshot'] !== $profile->snapshotKey()) {
                throw ValidationException::withMessages(['category' => 'Ratings have changed. Check the latest scores and try again.']);
            }
            if ($profile->improvements()->where('category', $data['category'])->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['category' => 'Finish the current plan for this category first.']);
            }
            if ($data['target'] < $score['average']) {
                throw ValidationException::withMessages(['target' => 'Choose a target at or above the current score.']);
            }
            $profile->improvements()->make()->forceFill([
                'category' => $data['category'], 'plan' => $data['plan'], 'target' => $data['target'], 'review_on' => $data['review_on'],
                'baseline' => $score['average'], 'baseline_count' => $score['count'],
            ])->saveOrFail();
        });

        return $this->plans($company, 'Improvement plan started.');
    }

    public function finish(Request $request, Employer $company, int $improvement): RedirectResponse
    {
        $status = $request->validate(['status' => 'required|in:completed,stopped'])['status'];
        DB::transaction(function () use ($request, $company, $improvement, $status) {
            $profile = $this->approved($request, $company)->lockForUpdate()->firstOrFail();
            $plan = $profile->improvements()->where('status', 'active')->lockForUpdate()->findOrFail($improvement);
            $score = $profile->published['categories'][$plan->category];
            $plan->forceFill(['status' => $status, 'finished_at' => now(), 'final_score' => $score['average'], 'final_count' => $score['count']])->saveOrFail();
        });

        return $this->plans($company, $status === 'completed' ? 'Improvement plan completed.' : 'Improvement plan stopped.');
    }

    private function plans(Employer $company, string $notice): RedirectResponse
    {
        return redirect(route('employer.analytics.reputation', ['company' => $company->id]).'#improvements')->with('notice', $notice);
    }

    public function platform(Request $request, ReputationAnalytics $analytics): Response
    {
        $days = (int) ($request->validate(['days' => 'sometimes|integer|in:7,30,90'])['days'] ?? 30);
        $end = CarbonImmutable::now('UTC');
        $start = $end->startOfDay()->subDays($days - 1);
        $current = $analytics->activity($start, $end->addSecond());
        $previous = $analytics->activity($start->subDays($days), $start);
        $benchmarks = $analytics->benchmarks();

        return response()->view('admin.reputation-analytics', compact('days', 'start', 'end', 'current', 'previous', 'benchmarks') + $analytics->overview())
            ->header('Cache-Control', 'private, no-store');
    }
}
