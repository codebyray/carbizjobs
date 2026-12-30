<?php

namespace App\Actions;

use App\Enums\PromotionType;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\Referral;
use App\Services\CompanyEntitlements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RedeemPromotionCredit
{
    public function handle(JobListing $listing, PromotionType $type, array $input): void
    {
        DB::transaction(function () use ($listing, $type, $input) {
            // Serialize spending across all of the company's listings, then exclude checkout races.
            $company = Employer::lockForUpdate()->findOrFail($listing->employer_id);
            $job = JobListing::where('employer_id', $company->id)->lockForUpdate()->findOrFail($listing->id);
            $company->openBilling()->lockForUpdate()->first();
            $job->setRelation('employer', $company);
            Gate::authorize('promote', $job);

            if (! PlatformSetting::option('paid_upgrades')) {
                throw ValidationException::withMessages(['credit' => 'Listing promotions are paused.']);
            }

            $access = new CompanyEntitlements($company);
            $reward = null;
            if (isset($input['referral'])) {
                $reward = Referral::availableFor($company)->where('reward_type', $type->value)
                    ->lockForUpdate()->find($input['referral']);
                if (! $reward) {
                    throw ValidationException::withMessages(['credit' => 'That referral credit is unavailable. Review your remaining credits.']);
                }
            }
            $balance = $access->promotionCredits()[$type->value];
            if (! $reward && ! $balance['remaining']) {
                throw ValidationException::withMessages(['credit' => 'No credits remain for this promotion. Review Plan and usage.']);
            }

            // Each confirmation is for one specific credit, publication and placement period.
            if ((int) $input['company'] !== $company->id || $input['month'] !== $access->month->format('Y-m')
                || (! $reward && (int) $input['number'] !== $balance['used'] + 1) || (int) $input['published'] !== $job->published_at->timestamp
                || (int) $input['days'] !== $type->days()) {
                throw ValidationException::withMessages(['credit' => 'The listing or credit balance changed. Refresh and confirm again.']);
            }
            if ($job->orders()->pending()->exists()) {
                throw ValidationException::withMessages(['credit' => 'Finish or cancel the existing checkout first.']);
            }
            $reason = StartPromotion::placementIssue($job, $type, $job->promotions()->active()->with('order')->get());
            if ($reason) {
                throw ValidationException::withMessages(['credit' => $reason]);
            }

            $order = StartPromotion::newOrder($job, $type);
            $order->amount_cents = 0;
            $order->credit_employer_id = $company->id;
            $order->credit_month = $access->month->toDateString();
            // Referral orders are unique by reward ID and never consume a plan sequence.
            $order->referral_id = $reward?->id;
            $order->credit_number = $reward ? null : $balance['used'] + 1;
            $order->credit_plan = $reward ? 'Referral reward' : $access->plan->name;
            $order->credit_title = $job->title;
            $job->orders()->save($order);
            $order->activatePlacement($order->created_at, $job);
        }, 3);
    }
}
