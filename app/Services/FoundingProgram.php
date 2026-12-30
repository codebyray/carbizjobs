<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\CompanySubscription;
use App\Models\Employer;
use App\Models\FoundingEmployer;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FoundingProgram
{
    public const DAYS = 90;

    public static function overview(): array
    {
        $limit = PlatformSetting::option('founding_limit');
        $enrolled = FoundingEmployer::enrolledCount();
        $remaining = max(0, $limit - $enrolled);
        $pro = self::pro();
        $open = PlatformSetting::option('founding_applications') && $remaining && $pro;

        return compact('limit', 'enrolled', 'remaining', 'pro', 'open');
    }

    private static function pro(bool $lock = false): ?SubscriptionPlan
    {
        return SubscriptionPlan::catalog()->where('is_free', false)->where('name', 'Pro')
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    public function apply(User $owner, int $id): void
    {
        DB::transaction(function () use ($owner, $id) {
            $settings = PlatformSetting::lockForUpdate()->findOrFail(1);
            $company = $owner->employers()->lockForUpdate()->findOrFail($id);
            if (! ($settings->options['founding_applications'] ?? PlatformSetting::defaults()['founding_applications'])) {
                throw ValidationException::withMessages(['company' => 'Founding employer applications are paused.']);
            }
            if ($company->foundingMembership()->exists()) {
                throw ValidationException::withMessages(['company' => 'This company already has a founding employer record.']);
            }
            $this->checkEligibility($company, $settings);

            $membership = new FoundingEmployer;
            $membership->company()->associate($company);
            $membership->status = 'pending';
            $membership->applied_at = now();
            $membership->saveOrFail();

            NoticeCenter::admins(NoticeTopic::FoundingQueue, 'Founding employer application',
                $company->name.' applied to become a founding employer.', 'admin.founding.index',
                ['company' => $company->id], $owner->id, 'founding-request-'.$membership->id);
        }, 3);
    }

    public function decide(User $admin, int $id, string $action, ?string $reason): void
    {
        DB::transaction(function () use ($admin, $id, $action, $reason) {
            // Serialize allocation of the last place with other decisions and cap edits.
            $settings = PlatformSetting::lockForUpdate()->findOrFail(1);
            $company = Employer::lockForUpdate()->findOrFail($id);
            $membership = $company->foundingMembership()->lockForUpdate()->first() ?? new FoundingEmployer;
            $previous = $membership->status;
            $allowed = match ($action) {
                'approve', 'decline' => $previous === 'pending',
                'enroll' => in_array($previous, [null, 'declined'], true),
                'revoke' => $previous === 'active',
                default => false,
            };
            if (! $allowed) {
                throw ValidationException::withMessages(['company' => 'Membership changed. Check the company and try again.']);
            }

            $membership->company()->associate($company);
            $changes = [];
            if ($action === 'approve' || $action === 'enroll') {
                $plan = $this->checkEligibility($company, $settings);
                $grant = new CompanySubscription;
                $grant->employer_id = $company->id;
                $grant->plan()->associate($plan);
                $grant->granted_by = $admin->id;
                $grant->starts_at = now('UTC');
                $grant->ends_at = $grant->starts_at->addDays(self::DAYS);
                $grant->saveOrFail();

                $membership->grant()->associate($grant);
                $membership->enrolled_at = $grant->starts_at;
                $membership->status = 'active';
                $changes = ['Complimentary plan' => $plan->name, 'Ends (UTC)' => $grant->ends_at->toDateTimeString()];
                $title = 'Welcome to the Founding Employer program';
                $message = 'Your badge is active. Complimentary Pro access ends '.$grant->ends_at->format('M j, Y \a\t H:i').' UTC. There is no automatic charge.';
            } elseif ($action === 'decline') {
                $membership->status = 'declined';
                $title = 'Founding employer application reviewed';
                $message = 'Your application was not approved. Your current plan is unchanged.';
            } else {
                // A later paid subscription or replacement grant belongs to a different agreement.
                $ended = $company->planGrants()->current()->whereKey($membership->company_subscription_id)
                    ->update(['revoked_at' => now()]);
                $membership->status = 'revoked';
                $changes = ['Founding grant ended early' => $ended ? 'Yes' : 'No'];
                $title = 'Founding employer membership ended';
                $message = $ended ? 'Your badge and complimentary Pro access have ended.' : 'Your badge has been removed. Your current plan is unchanged.';
            }
            $membership->saveOrFail();

            $event = AdminAuditEvent::begin($admin, $company, 'founding-'.$action);
            $event->previous_status = $previous ?? 'none';
            $event->new_status = $membership->status;
            $event->comment = $reason;
            $event->compare([], $changes);
            $event->finish('completed');

            NoticeCenter::send($company->user, NoticeTopic::Companies, $title, $company->name.' · '.$message,
                'employer.companies.index', [], 'founding-decision-'.$event->id,
                ['founding' => $company->id, 'status' => $membership->status]);
        }, 3);
    }

    private function checkEligibility(Employer $company, PlatformSetting $settings): SubscriptionPlan
    {
        if ($company->status !== EmployerStatus::Active || ! $company->user()->activePortalMember('employer', 'company.own.view')->exists()) {
            throw ValidationException::withMessages(['company' => 'An approved company with an active, verified employer account is required.']);
        }
        if ($company->openBilling()->exists() || $company->planGrants()->current()->exists()) {
            throw ValidationException::withMessages(['company' => 'This company already has a checkout, subscription or complimentary grant. Existing access has been preserved.']);
        }
        $limit = $settings->options['founding_limit'] ?? PlatformSetting::defaults()['founding_limit'];
        if (FoundingEmployer::enrolledCount() >= $limit) {
            throw ValidationException::withMessages(['company' => 'All founding employer places have been filled.']);
        }

        return self::pro(lock: true) ?? throw ValidationException::withMessages(['company' => 'The Pro plan is unavailable.']);
    }
}
