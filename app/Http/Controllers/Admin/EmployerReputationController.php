<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\EmployerReputation;
use App\Models\HiringMember;
use App\Models\HiringReviewCase;
use App\Models\User;
use App\Services\HiringReviewSafety;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmployerReputationController
{
    private function reviewable(User $staff): Builder
    {
        return EmployerReputation::current()->where('owner_id', '!=', $staff->id)
            ->whereNotIn('employer_id', HiringMember::where('user_id', $staff->id)->whereNotNull('accepted_at')->select('employer_id'))
            ->where(fn ($q) => $q->whereNotNull('pending')->orWhereNotNull('published'));
    }

    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => 'sometimes|in:ready,public,hidden,responses', 'company' => 'sometimes|integer|min:1']);
        $status = $filters['status'] ?? 'ready';
        $query = $this->reviewable($request->user())
            ->select(['employer_reputations.id', 'employer_id', 'business_name', 'pending', 'published', 'version', 'on_hold', 'published_response'])
            ->when($status === 'responses', fn ($q) => $q->addSelect('response_draft'))
            ->when(isset($filters['company']), fn ($q) => $q->where('employer_id', $filters['company']));
        match ($status) {
            'ready' => $query->where('on_hold', false)->whereNotNull('pending'),
            'responses' => $query->where('on_hold', false)->whereNotNull('published')->where('response_pending', true),
            'public' => $query->where('on_hold', false)->whereNotNull('published'),
            'hidden' => $query->where('on_hold', true),
        };
        $profiles = $query->orderBy('business_name')->orderBy('employer_id')->paginate(8)->withQueryString();

        $concerns = HiringReviewCase::where('status', 'open')->whereIn('employer_id', $profiles->pluck('employer_id'))
            ->pluck('employer_id')->flip();

        return view('admin.reputations', compact('profiles', 'status', 'filters', 'concerns'));
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:publish,hide,restore,approve-response,return-response,remove-response',
            'version' => 'required|uuid',
            'reason' => 'exclude_unless:action,return-response|required|string|min:10|max:300',
            'review_note' => 'exclude_if:action,hide|nullable|string|min:15|max:500',
        ]);
        DB::transaction(function () use ($request, $data, $id) {
            $profile = $this->reviewable($request->user())->select('employer_reputations.*')
                ->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if(EmployerReputation::participated($profile->employer_id, $request->user()), 403);
            abort_if(HiringReviewCase::where('employer_id', $profile->employer_id)->where('requester_id', $request->user()->id)
                ->where('status', 'open')->exists(), 403);
            $action = $data['action'];
            if ($profile->version !== $data['version'] || $profile->on_hold !== ($action === 'restore')
                || ($action === 'publish' && ! $profile->pending)
                || (in_array($action, ['approve-response', 'return-response']) && ! $profile->response_pending)
                || ($action === 'remove-response' && ! $profile->published_response)) {
                throw ValidationException::withMessages(['action' => 'This summary changed. Review the latest ratings before deciding.']);
            }

            if ($action === 'approve-response' && HiringReviewSafety::unsafeReply($profile->response_draft['body'])) {
                throw ValidationException::withMessages(['action' => 'Return this response for changes. It contains a potential safety violation.']);
            }

            $needsReview = in_array($action, ['publish', 'approve-response', 'restore']) &&
                (($action === 'publish' && ! empty($profile->pending['warnings'])) ||
                    HiringReviewCase::where('employer_id', $profile->employer_id)->where('status', 'open')->lockForUpdate()->exists());
            if ($needsReview && empty($data['review_note'])) {
                throw ValidationException::withMessages(['action' => 'Review the safety flags and record why publication is appropriate.']);
            }

            $audit = AdminAuditEvent::begin($request->user(), $profile->company, 'reputation-'.$action);
            if ($action === 'publish') {
                $summary = $profile->pending;
                $totals = $profile->totals;
                unset($summary['warnings'], $totals['signals']);
                $profile->totals = $totals;
                $profile->publishSummary($summary);
                $profile->pending = null;
                $profile->published_themes = $profile->pending_themes;
                $profile->pending_themes = null;
            } elseif ($action === 'approve-response') {
                $draft = $profile->response_draft;
                $profile->published_response = [
                    'body' => $draft['body'], 'count' => $draft['count'], 'date' => now('UTC')->toDateString(),
                ];
                $profile->response_draft = null;
                $profile->response_pending = false;
            } elseif ($action === 'return-response') {
                $profile->response_draft = $profile->response_draft + ['reason' => $data['reason']];
                $profile->response_pending = false;
            } elseif ($action === 'remove-response') {
                $profile->published_response = null;
            } else {
                $profile->on_hold = $action === 'hide';
            }
            $profile->saveDecision();
            if ($needsReview) {
                $audit->comment = $data['review_note'];
            }
            $audit->finish('completed');
        }, 3);

        $filters = match ($data['action']) {
            'approve-response', 'return-response' => ['status' => 'responses'],
            'remove-response' => ['status' => 'public'],
            default => [],
        };

        return to_route('admin.companies.reputations.index', $filters)->with('notice', match ($data['action']) {
            'approve-response' => 'Company response published.',
            'return-response' => 'Response returned to the owner for changes.',
            'remove-response' => 'Company response removed.',
            'publish' => 'Hiring ratings approved for publication.',
            'hide' => 'Hiring ratings hidden.',
            'restore' => 'Hold lifted. Only previously approved ratings can appear.',
        });
    }
}
