<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\CertificationReview;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CertificationReviewController
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'review' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', Rule::in(array_keys(CertificationReview::TYPES))],
            'status' => ['nullable', Rule::in(['all', ...array_keys(CertificationReview::STATUSES)])],
        ]);
        $status = $filters['status'] ?? (isset($filters['review']) ? 'all' : 'pending');
        $query = CertificationReview::visibleToReviewer($request->user())
            ->select(['id', 'status', 'request_type', 'previous_review_id', 'consented_at', 'reviewed_at', 'superseded_at'])
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('request_type', $type))
            ->when($filters['review'] ?? null, fn ($q, $id) => $q->whereKey($id));
        if ($status === 'pending') {
            $query->awaitingReview()->oldest('id');
        } else {
            $query->latest('id');
            if ($status === 'all') {
                $query->where(fn ($q) => $q->where('status', '!=', 'pending')->orWhere(fn ($pending) => $pending->awaitingReview()));
            } else {
                $query->where('status', $status);
            }
        }
        $reviews = $query->paginate(15)->appends($filters);

        return view('admin.certification-reviews.index', compact('reviews', 'status', 'filters'));
    }

    public function history(Request $request, int $review): View
    {
        $actor = $request->user();
        $case = CertificationReview::visibleToReviewer($actor)->findOrFail($review);
        $history = CertificationReview::where('candidate_certification_id', $case->candidate_certification_id)
            ->with('reviewer:id,name')->latest('id')->get();
        AdminAuditEvent::begin($actor, $case, 'credential-history')->finish('completed');

        return view('admin.certification-reviews.history', compact('case', 'history'));
    }

    public function inspect(Request $request, int $review): View
    {
        return DB::transaction(function () use ($request, $review) {
            [$case] = $this->open($request->user(), $review);
            AdminAuditEvent::begin($request->user(), $case, 'credential-inspect')->finish('completed');

            $case->load('previousReview:id,status,feedback,reviewer_id');

            return view('admin.certification-reviews.inspect', ['case' => $case, 'item' => $case->certification]);
        });
    }

    public function document(Request $request, int $review): Response
    {
        return DB::transaction(function () use ($request, $review) {
            [$case, $bytes] = $this->open($request->user(), $review);
            AdminAuditEvent::begin($request->user(), $case, 'credential-preview')->finish('completed');

            return response($bytes, 200, [
                'Content-Type' => $case->certification->mime,
                'Content-Disposition' => 'inline',
                'Cache-Control' => 'private, no-store',
                'Content-Security-Policy' => "default-src 'none'; object-src 'self'; frame-ancestors 'self'",
                'X-Content-Type-Options' => 'nosniff',
            ]);
        });
    }

    public function decide(Request $request, int $review): RedirectResponse
    {
        // The private preview can be the last GET in the session. Always redirect to the queue.
        $queue = route('admin.certification-reviews.index');
        $validator = Validator::make($request->all(), [
            'decision' => ['required', 'string', Rule::in(array_keys(CertificationReview::DECISIONS))],
            'feedback' => ['required_unless:decision,approved', 'nullable', 'string', 'min:5', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:1000'],
        ], ['feedback.required_unless' => 'Tell the candidate what needs attention.']);

        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($queue);
        }
        $data = $validator->validated();

        DB::transaction(function () use ($request, $review, $data, $queue) {
            $actor = $request->user();
            [$case] = $this->open($actor, $review);
            if (! AdminAuditEvent::whereMorphedTo('subject', $case)->where('actor_id', $actor->id)
                ->where('action', 'credential-preview')->where('outcome', 'completed')->exists()) {
                throw ValidationException::withMessages(['decision' => 'Preview the submitted document before deciding.'])->redirectTo($queue);
            }

            $case->status = $data['decision'];
            $case->reviewer_id = $actor->id;
            $case->reviewed_at = now();
            $case->feedback = $data['feedback'] ?? null;
            $case->internal_note = $data['internal_note'] ?? null;
            $case->saveOrFail();
            $case->certification->increment('revision');

            $audit = AdminAuditEvent::begin($actor, $case, 'credential-'.$case->status);
            $audit->previous_status = 'pending';
            $audit->new_status = $case->status;
            $audit->finish('completed');

            NoticeCenter::send($case->certification->user, NoticeTopic::CertificationDecision, 'Certification review update',
                'Open your certification library to see the outcome and any next steps.', 'candidate.certifications.index',
                event: 'credential-decision-'.$case->id, context: ['review' => $case->id]);
        });

        return redirect($queue)->with('notice', 'Review #'.$review.' saved. '.CertificationReview::DECISIONS[$data['decision']].'.');
    }

    // Use the same lock order as candidate edits and withdrawals. Recheck on every access.
    private function open(User $actor, int $id): array
    {
        $owner = User::whereKeyNot($actor->id)->activePortalMember('candidate', 'candidate.dashboard.view', 'profile.own.view')
            ->whereHas('certifications.reviews', fn ($q) => $q->whereKey($id))->lockForUpdate()->firstOrFail();
        $item = $owner->certifications()->whereHas('reviews', fn ($q) => $q->whereKey($id))->lockForUpdate()->firstOrFail();
        $case = $item->reviews()->awaitingReview()->lockForUpdate()->findOrFail($id);
        $bytes = $case->consentedDocument();
        abort_if($bytes === null, 404);
        $item->setRelation('user', $owner);
        $case->setRelation('certification', $item);

        return [$case, $bytes];
    }
}
