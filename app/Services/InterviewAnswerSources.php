<?php

namespace App\Services;

use App\Models\CandidateProfile;
use App\Models\InterviewAnswer;
use App\Models\InterviewPractice;
use App\Models\PortfolioProject;
use App\Models\SkillEndorsement;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class InterviewAnswerSources
{
    // Owner-only choices include private projects and credentials. No document or photo access is needed.
    public function choices(User $candidate, bool $lock = false): array
    {
        if (! $candidate->can('profile.own.view')) {
            return ['projects' => collect(), 'certificates' => collect(), 'skills' => []];
        }

        $projects = PortfolioProject::where('user_id', $candidate->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->latest('id')->get(['id', 'title'])->keyBy('id');
        $certificates = $candidate->certifications()->when($lock, fn ($q) => $q->lockForUpdate())
            ->latest('id')->get(['id', 'name', 'kind', 'expires_on'])->keyBy('id');
        $profile = CandidateProfile::where('user_id', $candidate->id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $skills = $profile ? SkillEndorsement::skills($profile) : [];

        return compact('projects', 'certificates', 'skills');
    }

    public function fields(InterviewAnswer $answer, User $candidate): array
    {
        $fields = $answer->only('kind', 'role', 'title', 'competency', 'revision') + $answer->details;
        if ($candidate->can('profile.own.view')) {
            return $fields + $answer->only('portfolio_project_id', 'candidate_certification_id');
        }

        return Arr::except($fields, ['skills']);
    }

    public function fromProject(User $candidate, int $id, array $skills): array
    {
        abort_unless($candidate->can('profile.own.view'), 403);
        $project = PortfolioProject::where('user_id', $candidate->id)->findOrFail($id);
        $details = $project->details;
        $matching = array_map(SkillEndorsement::keyFor(...), $details['skills'] ?? []);

        return [
            'kind' => 'accomplishment', 'title' => $project->title, 'portfolio_project_id' => $id,
            'result' => $details['result'] ?? null, 'month' => $details['completed'] ?? null,
            'skills' => array_values(array_intersect(array_keys($skills), $matching)),
            'reference' => $details['description'] ?? null,
        ];
    }

    public function fromPractice(User $candidate, int $id, int $position, array $roles): array
    {
        $practice = InterviewPractice::where('user_id', $candidate->id)->whereNotNull('completed_at')->findOrFail($id);
        $question = $practice->questions[$position] ?? null;
        abort_unless($question, 404);

        return [
            'kind' => 'star', 'title' => Str::limit($question['title'], 110),
            'role' => array_search($practice->role_name, $roles, true) ?: null,
            'competency' => $question['topic'] === 'situational' ? null : $question['topic'],
            'question' => $question['title'], 'reference' => $practice->responses[$position]['answer'] ?? null,
        ];
    }
}
