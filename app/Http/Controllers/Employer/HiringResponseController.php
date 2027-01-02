<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Services\HiringRecommendations;
use App\Services\HiringReviewSafety;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HiringResponseController
{
    private function profiles(Request $request, Employer $company): Builder
    {
        abort_unless($company->user_id === $request->user()->id && $company->status === EmployerStatus::Active, 404);

        return EmployerReputation::current()->where('employer_id', $company->id)
            ->where('owner_id', $request->user()->id)->where('on_hold', false)->whereNotNull('published')
            ->select(['employer_reputations.id', 'published', 'published_themes', 'response_draft',
                'response_pending', 'published_response', 'response_version']);
    }

    public function show(Request $request, Employer $company): Response
    {
        $profile = $this->profiles($request, $company)->first();
        $company->loadExists('publicOpenings');
        $tips = $profile ? HiringRecommendations::forProfile($profile) : [];

        return response()->view('employer.companies.ratings', compact('company', 'profile', 'tips'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, Employer $company): RedirectResponse
    {
        $query = $this->profiles($request, $company);
        $data = $request->validate([
            'action' => 'required|in:submit,withdraw,remove',
            'version' => 'required|string|max:80',
            'acknowledge' => 'accepted_if:action,submit',
            'message' => ['exclude_unless:action,submit', 'required', 'string', 'min:30', 'max:800',
                'not_regex:~[<>@]|https?://|www\.|\b[\w-]+\.[a-z]{2,}\b|(?:\d[\s().+-]*){7}~iu'],
        ], [
            'message.not_regex' => 'Remove links, contact details and markup before submitting.',
            'acknowledge.accepted_if' => 'Confirm the response is suitable for public display.',
        ]);

        if ($data['action'] === 'submit' && HiringReviewSafety::unsafeReply($data['message'])) {
            throw ValidationException::withMessages(['message' => 'Focus on improvements. Remove threats, attempts to identify reviewers, requests to change feedback or requests for payment or personal information.']);
        }

        DB::transaction(function () use ($query, $data) {
            $profile = $query->lockForUpdate()->firstOrFail();
            $action = $data['action'];
            if ($profile->responseToken() !== $data['version']
                || ($action === 'withdraw' && ! $profile->response_draft)
                || ($action === 'remove' && ! $profile->published_response)) {
                throw ValidationException::withMessages(['action' => 'The ratings or response changed. Refresh this page and try again.']);
            }

            if ($action === 'submit') {
                $profile->response_draft = [
                    'body' => $data['message'], 'count' => $profile->published['categories']['overall']['count'],
                ];
                $profile->response_pending = true;
            } elseif ($action === 'withdraw') {
                $profile->response_draft = null;
                $profile->response_pending = false;
            } else {
                $profile->published_response = null;
            }

            $profile->saveDecision();
        }, 3);

        return to_route('employer.companies.ratings', $company)->with('notice', match ($data['action']) {
            'submit' => 'Your response was sent for review.',
            'withdraw' => 'Draft response withdrawn.',
            'remove' => 'Public response removed.',
        });
    }
}
