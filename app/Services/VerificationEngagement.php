<?php

namespace App\Services;

use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class VerificationEngagement
{
    public const ACTIONS = [
        'filter' => 'Used the reviewed filter',
        'view' => 'Viewed a profile with a badge',
        'save' => 'Saved a profile with a badge',
        'contact' => 'Sent a contact request to a candidate with a badge',
    ];

    // Called only for successful, non-prefetched HTML visits. Use the effective
    // filter and the badges rendered for this viewer, never raw query parameters.
    public static function visit(Request $request, Response $response): void
    {
        if (! $request->routeIs('candidates.index', 'candidates.show', 'employer.search.index')) {
            return;
        }

        $view = $response->getOriginalContent();
        if (! $view instanceof View) {
            return;
        }

        $data = $view->getData();
        $viewer = $request->user();
        if ($request->routeIs('candidates.show')) {
            if ($data['profile']->user_id !== $viewer->id && $data['certifications']->contains('document_reviewed', true)) {
                self::record($viewer, 'view');
            }
        } elseif ($data['filters']['reviewed'] ?? false) {
            self::record($viewer, 'filter');
        }
    }

    // Evaluate visibility at the time of a successful save or introduction.
    // Keep profile IDs out of analytics, including for bulk actions.
    public static function interaction(User $viewer, string $action, array $profileIds): void
    {
        rescue(function () use ($viewer, $action, $profileIds) {
            if (CandidateProfile::query()->shared()->whereKey($profileIds)->where('user_id', '!=', $viewer->id)
                ->withReviewedCredential(true)->exists()) {
                self::record($viewer, $action);
            }
        });
    }

    private static function record(User $viewer, string $action): void
    {
        if (str_ends_with(strtolower($viewer->email), '@carbizjobs.invalid') || $viewer->hasRole('admin')
            || ! CandidateProfile::approvedEmployer($viewer)) {
            return;
        }

        DB::table('verification_activity_days')->insertOrIgnore([
            'user_id' => $viewer->id, 'active_on' => now('UTC')->toDateString(), 'action' => $action,
        ]);
    }
}
