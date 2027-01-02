<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EmployerVerificationController
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'verified', 'expired', 'history'])],
            'verification' => ['nullable', 'integer', 'min:1'],
            'company' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:150'],
        ]);
        $status = $filters['status'] ?? (isset($filters['company']) ? 'history' : 'pending');
        $query = EmployerVerification::whereNotNull('submitted_at')->where('owner_id', '!=', $request->user()->id)
            ->when($filters['verification'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($filters['company'] ?? null, fn ($q, $id) => $q->where('employer_id', $id))
            ->when($filters['q'] ?? null, fn ($q, $name) => $q->whereLike('business_name', '%'.$name.'%'));

        match ($status) {
            'pending' => $query->reviewableBy($request->user())->oldest('submitted_at'),
            'verified' => $query->current()->orderBy('expires_at'),
            'expired' => $query->where('status', 'approved')->where('expires_at', '<=', now())->latest('expires_at'),
            'history' => $query->latest('id'),
        };
        $cases = $query->select(['id', 'employer_id', 'business_name', 'method', 'renewal', 'submitted_at',
            'status', 'reviewed_at', 'expires_at', 'reviewer_id'])->with('reviewer:id,name')->paginate(15)->withQueryString();

        return view('admin.verifications.index', compact('cases', 'filters', 'status'));
    }

    private function open(User $actor, int $id, bool $revoke = false): EmployerVerification
    {
        $business = Employer::whereHas('verifications', fn ($q) => $q->whereKey($id))
            ->where('status', EmployerStatus::Active)->where('user_id', '!=', $actor->id)->lockForUpdate()->firstOrFail();
        $query = $business->verifications();
        $case = ($revoke ? $query->current() : $query->reviewableBy($actor))->lockForUpdate()->findOrFail($id);
        abort_unless($case->business_name === $business->name && $case->domain === EmployerVerification::domainFor($business), 409);
        $case->setRelation('company', $business);

        return $case;
    }

    public function inspect(Request $request, int $verification): Response
    {
        return DB::transaction(function () use ($request, $verification) {
            $case = $this->open($request->user(), $verification);
            AdminAuditEvent::begin($request->user(), $case, 'business-inspect')->finish('completed');

            return response()->view('admin.verifications.inspect', ['case' => $case, 'company' => $case->company])
                ->header('Cache-Control', 'private, no-store');
        });
    }

    public function document(Request $request, int $verification): Response
    {
        return DB::transaction(function () use ($request, $verification) {
            $case = $this->open($request->user(), $verification);
            $document = DB::table('employer_verification_documents')->where('verification_id', $case->id)->value('contents');
            abort_unless($document && $case->mime, 404);
            AdminAuditEvent::begin($request->user(), $case, 'business-document')->finish('completed');

            return response(Crypt::decryptString($document), 200, [
                'Content-Type' => $case->mime, 'Content-Disposition' => 'inline',
                'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; object-src 'self'; frame-ancestors 'self'",
            ]);
        });
    }

    public function decide(Request $request, int $verification): RedirectResponse
    {
        $queue = route('admin.verifications.index');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'declined', 'revoked'])],
            'feedback' => ['required_unless:decision,approved', 'nullable', 'string', 'min:5', 'max:1000'],
            'checked' => ['accepted_if:decision,approved'],
        ]);
        DB::transaction(function () use ($data, $request, $verification, $queue) {
            $actor = $request->user();
            $decision = $data['decision'];
            $case = $this->open($actor, $verification, $decision === 'revoked');
            $audit = AdminAuditEvent::begin($actor, $case, 'business-'.$decision);
            $audit->previous_status = $case->status;
            if ($decision === 'revoked') {
                $case->revoked_at = now();
                $case->revocation_reason = $data['feedback'];
                // Cancel outstanding renewal attempts so a stale decision cannot reinstate access.
                $case->company->verifications()->whereIn('status', ['checking', 'pending'])->get()->each(function ($other) {
                    $other->purgeEvidence();
                    $other->status = 'withdrawn';
                    $other->save();
                });
            } else {
                $inspections = AdminAuditEvent::whereMorphedTo('subject', $case)->where('actor_id', $actor->id)
                    ->where('outcome', 'completed')->pluck('action');
                if (! $inspections->contains('business-inspect') || ($case->mime && ! $inspections->contains('business-document'))) {
                    throw ValidationException::withMessages(['decision' => 'Inspect the request and any supporting document before deciding.'])->redirectTo($queue);
                }

                if ($decision === 'approved') {
                    abort_if($case->method === 'domain' && (! $case->domain_verified_at || ! $case->email_verified_at), 409);
                    $previous = $case->company->currentVerification;
                    $case->expires_at = ($previous?->expires_at ?? now())->addYearNoOverflow();
                    $previous?->forceFill(['status' => 'replaced'])->save();
                }

                $case->feedback = $data['feedback'] ?? null;
                $case->reviewer_id = $actor->id;
                $case->reviewed_at = now();
                $case->purgeEvidence();
            }
            $case->status = $decision;
            $case->save();
            $audit->new_status = $decision;
            $audit->finish('completed');
            NoticeCenter::send($case->company->user, NoticeTopic::BusinessIdentity, 'Business verification '.$decision,
                'Open business verification under Companies for the decision and next steps.', 'employer.companies.verification',
                ['company' => $case->employer_id], event: 'business-'.$case->id.'-'.$decision,
                context: ['verification' => $case->id, 'status' => $decision]);
        });

        return redirect($queue)->with('notice', 'Business verification '.$data['decision'].'.');
    }
}
