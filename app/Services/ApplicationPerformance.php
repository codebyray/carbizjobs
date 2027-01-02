<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\CandidateResume;
use App\Models\JobApplication;
use App\Models\User;
use App\Support\JobQualifications;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ApplicationPerformance
{
    private const EMPTY_COUNTS = ['sent' => 0, 'eligible' => 0, 'responses' => 0, 'invites' => 0, 'bookings' => 0, 'letters' => 0];

    // Store only the version actually copied under the submission lock. Never put
    // library labels or identifiers in the applicant payload shared with employers.
    public static function materials(array $applicant, ?CandidateResume $file = null): array
    {
        $gaps = [];
        foreach ($applicant['qualifications'] ?? [] as $row) {
            if (($row['answer'] ?? null) === 'no' && isset($row['type'], $row['value'])) {
                $gaps[] = JobQualifications::label($row);
            }
        }

        return [
            'resume' => $file ? [
                'version' => $file->selectionKey(),
                'label' => $file->label,
                'uploaded' => $file->uploaded_at->toIso8601String(),
            ] : null,
            'attached' => isset($applicant['resume']),
            'letter' => filled($applicant['cover_letter'] ?? null),
            'gaps' => array_values(array_unique($gaps)),
        ];
    }

    public function report(User $candidate, int $days): array
    {
        $end = CarbonImmutable::now(JobApplication::TIMEZONE);
        $start = $end->startOfDay()->subDays($days - 1);
        $until = $end->utc()->toDateTimeString();
        $counts = self::EMPTY_COUNTS;
        $versions = [];
        $letters = ['with' => self::EMPTY_COUNTS, 'without' => self::EMPTY_COUNTS];
        $gaps = [];

        // Older receipts have the letter and attachment, but no reliable link to a version.
        $receipts = ApplicationSubmission::from('application_submissions as a')
            ->where('a.user_id', $candidate->id)->whereBetween('a.created_at', [$start->utc(), $until])
            ->select(['a.id', 'a.created_at', 'a.invited_at', 'a.rejected_at', 'a.hired_at', 'a.withdrawn_at', 'a.private_materials'])
            ->selectRaw('case when a.private_materials is null then a.applicant end as applicant')
            ->selectSub(DB::table('application_interview_events as e')
                ->join('interviews as i', 'e.interview_id', '=', 'i.id')
                ->whereColumn('i.application_submission_id', 'a.id')->whereColumn('i.job_listing_id', 'a.job_listing_id')
                ->whereNull('i.contact_request_id')->where('e.action', 'confirm')
                ->whereColumn('e.created_at', '>=', 'a.created_at')->selectRaw('min(e.created_at)'), 'first_booking');
        ApplicationMilestones::withFirstEvents($receipts->getQuery());

        foreach ($receipts->lazyByIdDesc(200, 'a.id', 'id') as $entry) {
            $row = (object) $entry->getRawOriginal();
            $cutoff = min($until, $row->withdrawn_at ?? $until);
            $response = ApplicationMilestones::firstResponse($row, $cutoff);
            $materials = $entry->private_materials ?? self::materials($entry->applicant ?? []);
            $file = $materials['resume'];
            $key = $file['version'] ?? ($materials['attached'] ? 'earlier' : 'summary');
            $versions[$key] ??= self::EMPTY_COUNTS + [
                'label' => $file['label'] ?? ($materials['attached'] ? 'Earlier attachments' : 'Experience summary only'),
                'uploaded' => $file ? CarbonImmutable::parse($file['uploaded'])->setTimezone(JobApplication::TIMEZONE) : null,
                'latest' => $entry->id,
            ];

            $outcomes = [
                'sent' => 1,
                'eligible' => (int) ($response || ! $row->withdrawn_at || $row->withdrawn_at > $until),
                'responses' => (int) (bool) $response,
                'invites' => (int) ($row->invited_at && $row->invited_at >= $row->created_at && $row->invited_at <= $cutoff),
                'bookings' => (int) ($row->first_booking && $row->first_booking <= $cutoff),
                'letters' => (int) $materials['letter'],
            ];
            foreach ($outcomes as $metric => $amount) {
                $counts[$metric] += $amount;
                $versions[$key][$metric] += $amount;
                $letters[$materials['letter'] ? 'with' : 'without'][$metric] += $amount;
            }
            foreach ($materials['gaps'] as $label) {
                $gaps[$label] = ($gaps[$label] ?? 0) + 1;
            }
        }

        arsort($gaps);
        $library = $candidate->resumes()->get(['id', 'label', 'is_default', 'resume_draft_id', 'draft_revision']);
        $revisions = $candidate->resumeDrafts()->pluck('revision', 'id');
        $outdated = $library->filter(fn ($file) => $file->hasNewerDraft($revisions))->count();
        $default = $library->firstWhere('is_default', true)?->label;
        $recommendations = $this->recommendations($candidate, $counts, $gaps, $outdated, $library->isEmpty());
        $versions = array_values($versions);

        return compact('start', 'end', 'days', 'counts', 'versions', 'letters', 'default', 'outdated', 'recommendations');
    }

    private function recommendations(User $user, array $counts, array $gaps, int $outdated, bool $empty): array
    {
        $actions = [];
        if ($outdated) {
            $actions[] = ['Review saved PDFs', $outdated.' '.Str::plural('PDF', $outdated).' in your library may be behind the editable version. Compare them before updating.', route('candidate.resumes.index')];
        } elseif ($empty) {
            $actions[] = ['Prepare a resume', 'You can apply with a summary alone. A saved resume lets you reuse work examples across applications.', route('candidate.resumes.index')];
        } elseif ($user->can('jobs.view')) {
            $actions[] = ['Check a resume against a job', 'Compare visible skills and certifications with the listing. Add examples only when they reflect your experience.', route('candidate.resumes.match')];
        }
        if ($gaps) {
            $label = array_key_first($gaps);
            $actions[] = ['Plan your next skill goal', 'You marked “Not yet” for '.$label.' on '.$gaps[$label].' '.Str::plural('application', $gaps[$label]).'. Consider adding a training goal.', route('candidate.development.index')];
        } elseif ($user->can('jobs.view')) {
            $actions[] = ['Explore skills for your target role', 'Compare your current skills with the role and find training to close any gaps.', route('candidate.skills-gap')];
        }
        if ($counts['invites'] && $user->can('use-interviews')) {
            $actions[] = ['Practice for interviews', 'You received an invitation. Rehearse a specific example of your work and prepare a question for the employer.', route('interviews.readiness')];
        } elseif ($counts['sent'] > $counts['letters'] && $user->can('profile.own.update')) {
            $actions[] = ['Try a tailored introduction', 'A cover letter is optional. Use a short example to explain why a particular role interests you.', route('candidate.letters.index')];
        }

        return $actions;
    }
}
