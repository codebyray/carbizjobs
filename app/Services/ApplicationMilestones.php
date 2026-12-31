<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ApplicationMilestones
{
    // Both reports use the same first employer message and first linked offer per receipt.
    public static function withFirstEvents(Builder $receipts): Builder
    {
        return $receipts
            ->selectSub(DB::table('application_communications')->selectRaw('min(created_at)')
                ->whereColumn('application_submission_id', 'a.id')->whereColumn('created_at', '>=', 'a.created_at'), 'first_message')
            ->selectSub(DB::table('job_offers')->selectRaw('min(created_at)')
                ->whereColumn('application_submission_id', 'a.id')->whereColumn('owner_id', 'a.owner_id')
                ->whereColumn('candidate_id', 'a.user_id')->whereColumn('job_listing_id', 'a.job_listing_id')
                ->whereColumn('created_at', '>=', 'a.created_at'), 'first_offer');
    }

    public static function firstResponse(object $row, string $until): ?string
    {
        $first = null;
        foreach ([$row->first_message, $row->first_offer, $row->invited_at, $row->rejected_at, $row->hired_at] as $at) {
            if ($at && $at >= $row->created_at && $at <= $until && (! $first || $at < $first)) {
                $first = $at;
            }
        }

        return $first;
    }
}
