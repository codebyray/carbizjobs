<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\EmployerVerification;

final class BusinessVerificationMaintenance
{
    public function run(): void
    {
        EmployerVerification::where('status', 'checking')
            ->where('created_at', '<=', now()->subDays(EmployerVerification::PROOF_DAYS))->delete();

        EmployerVerification::current()->where('expires_at', '<=', now()->addDays(EmployerVerification::RENEW_DAYS))
            ->whereDoesntHave('company.verifications', fn ($q) => $q->where('status', 'pending'))
            ->with('company.user')->eachById(function (EmployerVerification $case) {
                NoticeCenter::send($case->company?->user, NoticeTopic::BusinessIdentity, 'Renew your business verification',
                    'Your verification expires on '.$case->expires_at->format('M j, Y').'. Submit a new request to keep it current.',
                    'employer.companies.verification', ['company' => $case->employer_id], event: 'business-renew-'.$case->id,
                    context: ['verification' => $case->id, 'status' => 'approved']);
            });
    }
}
