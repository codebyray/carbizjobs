<?php

namespace App\Http\Controllers;

use App\Models\EmployerReputation;
use App\Models\User;
use App\Services\HiringFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class HiringFeedbackController
{
    public function index(Request $request): Response
    {
        $sent = $request->boolean('sent');
        $query = HiringFeedback::opportunities($request->user());
        $jobs = $query->when($sent, fn ($q) => $q->whereNotNull('receipt.user_id'), fn ($q) => $q->whereNull('receipt.user_id'))
            ->orderByDesc('history.activity')->orderByDesc('job_listings.id')->paginate(10)->withQueryString();

        return response()->view('candidate.hiring-feedback.index', compact('jobs', 'sent'))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $listing): Response|RedirectResponse
    {
        $job = HiringFeedback::opportunities($request->user(), $listing)->firstOrFail();
        if ($job->sent) {
            return $this->receipt(false);
        }

        $canContribute = ! EmployerReputation::participated($job->employer_id, $request->user());

        return response()->view('candidate.hiring-feedback.form', compact('job', 'canContribute'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $listing): RedirectResponse
    {
        $saved = DB::transaction(function () use ($request, $listing) {
            // Serialize double clicks, recheck the original relationship and claim the unique receipt atomically.
            $candidate = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($candidate->can(['candidate-portal', 'applications.own.view', 'applications.own.update']), 403);
            $job = HiringFeedback::opportunities($candidate, $listing)->lockForUpdate()->firstOrFail();
            if ($job->sent) {
                return false;
            }

            $rating = ['required', 'integer', 'between:1,5'];
            $data = $request->validate([
                'overall' => $rating, 'communication' => $rating, 'professionalism' => $rating,
                'accuracy' => ['required', Rule::in(['unknown', 1, 2, 3, 4, 5])],
                'interview' => $job->interviewed ? $rating : ['missing'],
                'improvements' => ['required_with:share_themes', 'array', 'list', 'max:3'],
                'improvements.*' => ['string', 'distinct', Rule::in(array_keys(HiringFeedback::IMPROVEMENTS))],
                'consent' => ['accepted'],
                'share_ratings' => ['sometimes', 'accepted'],
                'share_themes' => ['sometimes', 'accepted', 'prohibited_unless:share_ratings,1'],
            ], [
                'consent.accepted' => 'Confirm that this was your experience and you agree to submit anonymously.',
                'improvements.required_with' => 'Select at least one improvement to contribute a theme.',
                'improvements.max' => 'Choose up to three improvements.',
            ]);

            if (isset($data['share_ratings'])) {
                EmployerReputation::contribute($job->employer_id, $candidate, $data);
            }

            DB::table('hiring_feedback_receipts')->insert(['user_id' => $candidate->id, 'job_listing_id' => $job->id]);
            DB::table('hiring_feedback')->insert([
                'id' => (string) Str::uuid(), 'employer_id' => $job->employer_id, 'month' => now('UTC')->startOfMonth()->toDateString(),
                'overall' => $data['overall'], 'communication' => $data['communication'], 'professionalism' => $data['professionalism'],
                'accuracy' => $data['accuracy'] === 'unknown' ? null : $data['accuracy'], 'interview' => $data['interview'] ?? null,
                'improvements' => json_encode($data['improvements'] ?? [], JSON_THROW_ON_ERROR), 'consent_version' => 1,
            ]);

            return true;
        }, 3);

        return $this->receipt($saved);
    }

    private function receipt(bool $saved): RedirectResponse
    {
        return to_route('candidate.hiring-feedback.index', ['sent' => 1])->with('notice', $saved
            ? 'Thank you. Your anonymous hiring feedback was received.'
            : 'You already submitted feedback for this job.');
    }
}
