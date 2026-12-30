<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\User;
use App\Support\CandidateOnboarding;
use App\Support\EmployerOnboarding;

final class OnboardingReminders
{
    public const DAYS = [2, 7];

    // The scheduler and queued mail both check current progress. Never put private
    // profile content, company names or draft listing details into a reminder.
    public static function next(User $user): ?array
    {
        if (! $user->onboarding_started_at || $user->onboarding_dismissed_at || ! NoticeTopic::Onboarding->allowed($user)) {
            return null;
        }

        if ($user->can('employer-portal')) {
            $setup = EmployerOnboarding::dashboard($user);
            if (! $setup || $setup->step === 4 || $setup->company?->status === EmployerStatus::Suspended) {
                return null;
            }

            $step = match (true) {
                ! $setup->company => 'company',
                $setup->step === 1 => 'revise-company',
                ! $setup->job => 'listing',
                $setup->step === 2 => 'revise-listing',
                default => 'preview',
            };
            $message = match ($step) {
                'company' => 'Start with your dealership or shop name. You can draft a job while we review the company.',
                'revise-company' => 'Review the feedback on your company profile and resubmit it when you’re ready.',
                'listing' => 'Add a role, location and application method. Your draft stays private until publication.',
                'revise-listing' => 'Review the feedback on your job, make changes and resubmit it.',
                'preview' => 'Preview your draft and check how candidates will apply before submitting.',
            };

            return ['step' => $step, 'title' => 'Continue your first job listing', 'message' => $message];
        }

        $profile = CandidateOnboarding::forUser($user);

        return $profile->next ? [
            'step' => $profile->next, 'title' => 'Build your professional profile',
            'message' => $profile->checks[$profile->next]['tip'],
        ] : null;
    }

    public static function current(User $user, array $context, bool $forDelivery): bool
    {
        $next = self::next($user);

        return $next && $next['step'] === $context['step']
            && (! $forDelivery || $user->onboarding_started_at->addDays($context['day'] + 2)->isFuture());
    }
}
