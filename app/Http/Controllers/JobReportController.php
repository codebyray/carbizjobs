<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class JobReportController
{
    private function target(string $kind, int $id): JobListing|ExternalJob
    {
        return ($kind === 'direct' ? JobListing::visible() : ExternalJob::visible())->findOrFail($id);
    }

    public function form(string $kind, int $id): View
    {
        $job = $this->target($kind, $id);

        return view('report', compact('kind', 'job'));
    }

    public function store(Request $request, string $kind, int $id): RedirectResponse|JsonResponse
    {
        $job = $this->target($kind, $id);
        $values = $request->validate([
            'reason' => ['required', 'string', Rule::in(array_keys(JobReport::REASONS))],
            'details' => ['required_if:reason,other', 'nullable', 'string', 'max:1000'],
        ]);
        $visitor = $request->user() ? 'user-'.$request->user()->id : $request->session()->remember('report_visitor', fn () => (string) Str::uuid());
        $key = hash_hmac('sha256', implode(':', [$kind, $id, $visitor, now()->toDateString()]), config('app.key'));

        DB::transaction(function () use ($key, $values, $kind, $id) {
            $field = $kind === 'direct' ? 'job_listing_id' : 'external_job_id';
            $report = JobReport::firstOrCreate(['report_key' => $key], $values + [$field => $id]);
            if ($report->wasRecentlyCreated) {
                NoticeCenter::admins(NoticeTopic::Reports, 'Job reported', JobReport::REASONS[$report->reason].'. Review the report before taking action.', 'admin.reports.index', ['report' => $report->id]);
            }
        });

        $message = 'Thank you. Your report was sent to our review team.';

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect()->to($job->publicUrl())->with('notice', $message);
    }

    public function index(Request $request): View
    {
        $reviewed = $request->boolean('reviewed');
        $reports = JobReport::with(['jobListing.employer', 'externalJob.source', 'reviewer']);
        if ($request->user()->can('support.manage')) {
            $reports->with('tickets:id,reference,related_report_id');
        }
        if ($request->has('report')) {
            $reports->whereKey($request->integer('report'));
        } elseif ($reviewed) {
            $reports->whereNotNull('reviewed_at')->latest('reviewed_at');
        } else {
            $reports->whereNull('reviewed_at')->oldest('id');
        }

        return view('admin.reports', ['reports' => $reports->paginate(15)->withQueryString(), 'reviewed' => $reviewed]);
    }

    public function resolve(Request $request, JobReport $report): RedirectResponse
    {
        $result = $request->validate(['resolution' => 'required|in:resolved,dismissed,confirmed']);
        $updated = DB::transaction(function () use ($request, $report, $result) {
            $row = JobReport::lockForUpdate()->findOrFail($report->id);
            if ($row->reviewed_at) {
                return false;
            }
            abort_if($result['resolution'] === 'confirmed' && ! $row->canConfirmViolation($request->user()), 403);
            $row->forceFill($result + ['reviewed_at' => now(), 'reviewed_by' => $request->user()->id])->saveOrFail();
            AdminAuditEvent::report($row);

            return true;
        });

        return to_route('admin.reports.index')->with('notice', $updated ? 'Report reviewed.' : 'This report was already reviewed.');
    }
}
