<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContentDispute;
use App\Models\PortfolioProject;
use App\Models\ProfileReport;
use App\Services\NoticeCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ProfileReportController
{
    public function profile(Request $request, string $handle, ?int $project = null): JsonResponse
    {
        return DB::transaction(function () use ($request, $handle, $project) {
            $viewer = $request->user();
            $profile = CandidateProfile::readableBy($viewer)->where('handle', $handle)->lockForUpdate()->firstOrFail();
            $sample = $project === null ? null : PortfolioProject::onProfile($profile, CandidateProfile::approvedEmployer($viewer))
                ->lockForUpdate()->findOrFail($project);

            return $this->submit($request, $profile, $sample);
        });
    }

    // Quick Apply readers can flag a linked project without learning a candidate's handle.
    public function application(Request $request, int $id, int $project): JsonResponse
    {
        return DB::transaction(function () use ($request, $id, $project) {
            $viewer = $request->user();
            $entry = ApplicationSubmission::readableByEmployer($viewer)->lockForUpdate()->findOrFail($id);
            $profile = CandidateProfile::readableBy($viewer)->where('user_id', $entry->user_id)->lockForUpdate()->firstOrFail();
            $sample = $entry->portfolioProjects()->onProfile($profile, CandidateProfile::approvedEmployer($viewer))
                ->lockForUpdate()->findOrFail($project);

            return $this->submit($request, $profile, $sample);
        });
    }

    private function submit(Request $request, CandidateProfile $profile, ?PortfolioProject $project): JsonResponse
    {
        abort_if($profile->user_id === $request->user()?->id, 403);
        $parts = $project ? ['project', ...$project->photoFields()] : ['profile'];
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'part' => ['required', 'string', Rule::in($parts)],
            'reason' => ['required', 'string', Rule::in(array_keys(ProfileReport::reasons($project !== null)))],
            'details' => ['required_if:reason,other', 'nullable', 'string', 'max:1000'],
        ]);
        if ((int) $data['revision'] !== ($project ?? $profile)->revision) {
            throw ValidationException::withMessages(['revision' => 'This content changed. Refresh the page and review it before reporting.']);
        }

        if ($request->boolean('claim')) {
            abort_unless($project && $data['reason'] === 'stolen' && $request->user()?->hasVerifiedEmail(), 403);
            $request->validate(['details' => 'required|string|min:15|max:1000'], [
                'details.required' => 'Explain your connection to the work and include the original source if available.',
            ]);
            // Keep the statement in the private case, separate from ordinary anonymous reports.
            $report = ProfileReport::create([
                'report_key' => hash('sha256', (string) Str::uuid()), 'revision' => $project->revision,
                'part' => $data['part'], 'reason' => 'stolen', 'candidate_profile_id' => $profile->id,
                'portfolio_project_id' => $project->id, 'label' => $project->title,
            ]);
            ContentDispute::file($request->user(), $profile, 'ownership', 'ownership:'.$project->selectionKey().':'.$data['part'],
                'Project #'.$project->id.' · '.ProfileReport::PARTS[$data['part']], $data['details'], $report);

            return response()->json(['message' => 'Ownership claim filed. Track it under Disputes & appeals.']);
        }

        $viewer = $request->user() ? 'user-'.$request->user()->id : $request->session()->remember('report_visitor', fn () => (string) Str::uuid());
        $key = hash_hmac('sha256', implode(':', ['profile-report', $profile->id, $project?->id, $data['part'], $viewer, today('UTC')->toDateString()]), config('app.key'));
        $report = ProfileReport::firstOrCreate(['report_key' => $key], $data + [
            'candidate_profile_id' => $profile->id,
            'portfolio_project_id' => $project?->id,
            'label' => $project?->title ?? $profile->display_name,
        ]);
        if ($report->wasRecentlyCreated) {
            NoticeCenter::admins(NoticeTopic::ProfileReports, 'New candidate content report',
                'A profile or portfolio item needs review.', 'admin.profile-reports.index', ['report' => $report->id],
                except: $profile->user_id);
        }

        return response()->json(['message' => $report->wasRecentlyCreated
            ? 'Thank you. Your report was sent to our review team.'
            : 'You already reported this item today.']);
    }
}
