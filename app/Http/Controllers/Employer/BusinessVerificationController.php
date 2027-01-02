<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Notifications\BusinessEmailCode;
use App\Services\BusinessDomain;
use App\Services\NoticeCenter;
use App\Support\ReviewDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class BusinessVerificationController
{
    private function company(Request $request, int $company, bool $lock = true): Employer
    {
        return $request->user()->employers()->where('status', EmployerStatus::Active)
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($company);
    }

    private function checkAvailability(Employer $company): void
    {
        if ($company->verifications()->where('status', 'pending')->exists()
            || $company->verifications()->where('status', 'approved')->where('expires_at', '>', now()->addDays(EmployerVerification::RENEW_DAYS))->exists()) {
            throw ValidationException::withMessages(['verification' => 'This company already has a pending or current verification.']);
        }
    }

    private function create(Employer $company, string $method): EmployerVerification
    {
        return EmployerVerification::forceCreate([
            'employer_id' => $company->id, 'owner_id' => $company->user_id,
            'business_name' => $company->name, 'domain' => EmployerVerification::domainFor($company),
            'method' => $method, 'status' => 'checking',
            'renewal' => $company->verifications()->whereNotNull('expires_at')->exists(),
        ]);
    }

    public function show(Request $request, int $company, CompanyController $companies): View
    {
        $company = $this->company($request, $company, false);
        $cases = $company->verifications()->where('owner_id', $request->user()->id);
        $current = $company->currentVerification;
        $pending = (clone $cases)->where('status', 'pending')->first();
        $checking = (clone $cases)->where('status', 'checking')->first();
        $history = $cases->whereNotNull('submitted_at')->latest('id')->paginate(8);
        $domain = EmployerVerification::domainFor($company);
        $canStart = ! $pending && (! $current || $current->expires_at->lte(now()->addDays(EmployerVerification::RENEW_DAYS)));

        $verification = compact('company', 'current', 'pending', 'checking', 'history', 'domain', 'canStart');

        return $request->hasHeader('X-Verification-Dialog')
            ? view('employer.companies.verification', $verification)
            : $companies->index($request, $verification);
    }

    public function send(Request $request, int $company): RedirectResponse
    {
        $email = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:254']])['email'];
        $code = (string) random_int(10000000, 99999999);
        DB::transaction(function () use ($request, $company, $email, $code) {
            $business = $this->company($request, $company);
            $this->checkAvailability($business);
            $domain = EmployerVerification::domainFor($business);
            if (! $domain || strtolower(Str::afterLast($email, '@')) !== $domain) {
                throw ValidationException::withMessages(['email' => 'Use an email at your company website domain or choose manual review.']);
            }
            $case = $business->verifications()->where('status', 'checking')->lockForUpdate()->first() ?? $this->create($business, 'domain');
            if ($case->email !== $email || $case->created_at->lte(now()->subDays(EmployerVerification::PROOF_DAYS))) {
                $case->domain_verified_at = null;
                $case->dns_token = 'carbizjobs-verification='.Str::random(40);
                $case->created_at = now();
            }
            $case->email = $email;
            $case->email_verified_at = null;
            $case->code_hash = Hash::make($code);
            $case->code_expires_at = now()->addMinutes(BusinessEmailCode::MINUTES);
            $case->save();
        });

        try {
            Notification::route('mail', $email)->notify(new BusinessEmailCode($code));
        } catch (Throwable) {
            throw ValidationException::withMessages(['email' => 'We could not send the code. Check the address and try again.']);
        }

        return to_route('employer.companies.verification', $company)->with('notice', 'A verification code was sent to your business email.');
    }

    public function confirm(Request $request, int $company, int $verification): RedirectResponse
    {
        DB::transaction(function () use ($request, $company, $verification) {
            $case = $this->company($request, $company)->verifications()->where('status', 'checking')->lockForUpdate()->findOrFail($verification);
            $code = $request->input('code');
            if ($case->created_at->lte(now()->subDays(EmployerVerification::PROOF_DAYS)) || ! $case->code_expires_at?->isFuture() || ! is_string($code) || ! preg_match('/^[0-9]{8}$/D', $code)
                || ! Hash::check($code, $case->code_hash)) {
                throw ValidationException::withMessages(['code' => 'Incorrect or expired code. Enter the latest code or request another.']);
            }

            $case->email_verified_at = now();
            $case->code_hash = $case->code_expires_at = null;
            $case->save();
        });

        return to_route('employer.companies.verification', $company)->with('notice', 'Business email confirmed.');
    }

    public function dns(Request $request, int $company, int $verification, BusinessDomain $resolver): RedirectResponse
    {
        $case = $this->company($request, $company, false)->verifications()->where('status', 'checking')
            ->whereNotNull('email_verified_at')->findOrFail($verification);
        if ($case->created_at->lte(now()->subDays(EmployerVerification::PROOF_DAYS))) {
            throw ValidationException::withMessages(['domain' => 'Your checks have expired. Request a fresh code.']);
        }
        if (! $resolver->confirmed($case->domain, $case->dns_token)) {
            throw ValidationException::withMessages(['domain' => 'No matching TXT record found. Check the name and value or try again after DNS updates.']);
        }
        // Never hold a company lock during a network lookup. Ignore stale responses.
        $updated = EmployerVerification::whereKey($case->id)->where('status', 'checking')
            ->where('dns_token', $case->dns_token)->whereNotNull('email_verified_at')->update(['domain_verified_at' => now()]);
        abort_unless($updated, 409);

        return to_route('employer.companies.verification', $company)->with('notice', 'Domain confirmed. Submit your request for review.');
    }

    public function submit(Request $request, int $company): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['domain', 'manual'])],
            'verification' => ['required_if:method,domain', 'nullable', 'integer'],
            'statement' => ['required_if:method,manual', 'nullable', 'string', 'min:10', 'max:1500'],
            'file' => ['nullable', 'file', 'extensions:pdf,png,jpg,jpeg', 'max:3072'],
            'consent' => ['accepted'],
        ]);
        $file = $request->file('file');
        $mime = $file ? ReviewDocument::inspect($file)['mime'] : null;
        $contents = $file ? Crypt::encryptString($file->get()) : null;
        DB::transaction(function () use ($request, $company, $data, $mime, $contents) {
            $business = $this->company($request, $company);
            $this->checkAvailability($business);
            $case = $business->verifications()->where('status', 'checking')->lockForUpdate()->first();
            if ($data['method'] === 'domain') {
                if (! $case || $case->id !== (int) $data['verification'] || ! $case->email_verified_at || ! $case->domain_verified_at
                    || $case->created_at->lte(now()->subDays(EmployerVerification::PROOF_DAYS))
                    || $case->domain !== EmployerVerification::domainFor($business)) {
                    throw ValidationException::withMessages(['domain' => 'Complete both checks within seven days before submitting.']);
                }
            } else {
                $case?->delete();
                $case = $this->create($business, 'manual');
            }

            $case->status = 'pending';
            $case->submitted_at = now();
            $case->dns_token = null;
            $case->statement = $data['statement'] ?? null;
            $case->mime = $mime;
            $case->save();
            if ($contents) {
                DB::table('employer_verification_documents')->insert(['verification_id' => $case->id, 'contents' => $contents]);
            }
            NoticeCenter::admins(NoticeTopic::BusinessQueue, 'Employer identity review requested',
                'A company has submitted a business verification request.', 'admin.verifications.index',
                ['verification' => $case->id], $business->user_id);
        });

        return to_route('employer.companies.verification', $company)->with('notice', 'Business verification submitted for review.');
    }

    public function withdraw(Request $request, int $company, int $verification): RedirectResponse
    {
        DB::transaction(function () use ($request, $company, $verification) {
            $case = $this->company($request, $company)->verifications()->where('status', 'pending')->lockForUpdate()->findOrFail($verification);
            $case->purgeEvidence();
            $case->status = 'withdrawn';
            $case->save();
        });

        return to_route('employer.companies.verification', $company)->with('notice', 'Verification request withdrawn.');
    }
}
