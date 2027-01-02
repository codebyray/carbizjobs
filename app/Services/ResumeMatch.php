<?php

namespace App\Services;

use App\Models\CandidateProfile;
use App\Models\ExternalJob;
use App\Models\InterviewAnswer;
use App\Models\JobListing;
use App\Models\ResumeDraft;
use App\Models\SkillEndorsement;
use App\Models\User;
use App\Support\AutomotiveDetails;
use App\Support\JobQualifications;
use Illuminate\Support\Str;

final class ResumeMatch
{
    private const LABELS = [
        'headline' => 'Headline', 'summary' => 'Professional summary', 'skills' => 'Skills & specialties',
        'certifications' => 'Certifications', 'experience' => 'Work experience',
        'education' => 'Education & training', 'accomplishments' => 'Accomplishments', 'text' => 'Resume text',
    ];

    public function listing(string $key): JobListing|ExternalJob
    {
        return $this->findListing($key) ?? abort(404);
    }

    public function findListing(string $key): JobListing|ExternalJob|null
    {
        abort_unless(preg_match('/^(direct|partner)-([1-9][0-9]{0,17})$/D', $key, $parts), 404);

        return ($parts[1] === 'direct' ? JobListing::visible()->with('employer:id,name') : ExternalJob::visible())
            ->forHiring()->find($parts[2]);
    }

    // Use only the printable fields. Contact information, version labels and hidden sections are never evidence.
    private function sections(ResumeDraft|string $resume): array
    {
        if (is_string($resume)) {
            return ['text' => Str::squish($resume)];
        }
        $content = $resume->content;
        $sections = ['headline' => $content['headline'] ?? ''];
        foreach (array_diff($content['order'] ?? ResumeDraft::SECTIONS, $content['hidden'] ?? []) as $key) {
            $value = $content[$key] ?? '';
            $sections[$key] = is_array($value)
                ? collect($value)->flatMap(fn ($entry) => array_values($entry))->filter('filled')->implode("\n")
                : $value;
        }

        return array_filter($sections, 'filled');
    }

    // Literal phrases with word boundaries keep A5 separate from A50 and EV from "service".
    private function mentions(string $text, string $term): bool
    {
        $phrase = str_replace(' ', '\s+', preg_quote(Str::squish($term), '~'));

        return $phrase !== '' && preg_match('~(?<![\pL\pN])'.$phrase.'(?![\pL\pN])~iu', $text) === 1;
    }

    private function topics(JobListing|ExternalJob $job, array $skills): array
    {
        $rows = $job instanceof JobListing ? JobQualifications::criteria($job) : [];
        $topics = [];
        $known = [];
        foreach ($rows as $row) {
            $label = JobQualifications::label($row);
            $term = $row['type'] === 'ase_certifications' ? $label : $row['value'];
            $known[Str::lower(Str::squish($term))] = true;
            $topics[] = $row + compact('term', 'label') + ['group' => $row['required'] ? 'required' : 'preferred'];
        }

        // Descriptive text and shop specialties are context only, never new employer requirements.
        $description = $job->summary."\n".$job->description;
        $shop = [...($job->specialties ?? []), ...($job->vehicle_brands ?? [])];
        $terms = [...$shop, ...array_values($skills)];
        foreach (config('career-paths') as $guide) {
            foreach ($guide['roles'] as $role) {
                array_push($terms, ...$role['skills']);
            }
        }
        preg_match_all('/\bASE\s+([A-Z]{1,3}[0-9]{1,2})\b/i', $description, $codes);
        $context = [];
        foreach (array_unique([...$codes[0], ...$terms]) as $term) {
            $key = Str::lower(Str::squish($term));
            if (isset($known[$key]) || (! in_array($term, $shop, true) && ! $this->mentions($description, $term))) {
                continue;
            }
            $known[$key] = true;
            $context[] = ['group' => 'context', 'type' => in_array($term, $codes[0], true) ? 'ase_certifications' : 'skills',
                'value' => $term, 'term' => $term, 'label' => $term];
        }

        return [...$topics, ...$context];
    }

    public function analyze(User $user, JobListing|ExternalJob $job, ResumeDraft|string $resume): array
    {
        $sections = $this->sections($resume);
        $profile = CandidateProfile::where('user_id', $user->id)->first(['skills', 'specialties', 'career_stage', 'practical_skills']);
        $skills = $profile ? SkillEndorsement::skills($profile) : [];
        $certificates = $user->certifications()->current()->where('use_for_matching', true)
            ->get(['kind', 'name'])->keyBy(fn ($item) => $item->field().':'.$item->key());

        $groups = ['required' => [], 'preferred' => [], 'context' => []];
        $ideas = [];
        $terms = [];
        foreach ($this->topics($job, $skills) as $row) {
            $type = $row['type'];
            $term = $row['term'];
            $found = [];
            $manual = $type === 'experience';
            if (! $manual) {
                foreach ($sections as $section => $text) {
                    if ($this->mentions($text, $term)) {
                        $found[] = self::LABELS[$section];
                    }
                }
                if (str_ends_with($type, '_certifications')) {
                    $key = $type.':'.AutomotiveDetails::key($type, $row['value']);
                    $certificate = $certificates->get($key);
                    if (! $found && $certificate) {
                        $ideas['cert:'.$key] = ['field' => 'certifications', 'value' => $certificate->label(),
                            'title' => $certificate->label(), 'reason' => 'Current certification enabled for matching'];
                    }
                } else {
                    $key = SkillEndorsement::keyFor($term);
                    $terms[$key] = $term;
                    if (! $found && isset($skills[$key])) {
                        $ideas['skill:'.$key] = ['field' => 'skills', 'value' => $skills[$key],
                            'title' => $skills[$key], 'reason' => 'This job mentions a skill on your profile'];
                    }
                }
            }
            $groups[$row['group']][] = ['label' => $row['label'], 'found' => $found, 'manual' => $manual];
        }

        if ($user->can('use-interviews')) {
            $examples = InterviewAnswer::ownedBy($user)->where('kind', 'accomplishment')->select(['title', 'details', 'role'])->latest('updated_at')->latest('id')
                ->cursor();
            $text = implode("\n", $sections);
            $count = 0;
            foreach ($examples as $example) {
                if ($this->mentions($text, $example->title)) {
                    continue;
                }
                $details = $example->details;
                $description = implode("\n", array_filter([$details['action'] ?? null, $details['result'] ?? null], 'filled'));
                $reason = null;
                foreach ($terms as $key => $term) {
                    if (in_array($key, $details['skills'] ?? [], true) && isset($skills[$key])) {
                        $reason = 'Tagged with the job skill “'.$term.'”';
                        break;
                    }
                    if ($this->mentions($example->title."\n".$description, $term)) {
                        $reason = 'Your example mentions “'.$term.'”';
                        break;
                    }
                }
                if (! $reason && $example->role && $example->role === $job->category?->slug) {
                    $reason = 'Saved for the same job category';
                }
                if ($reason) {
                    $ideas[] = ['field' => 'accomplishments', 'title' => $example->title, 'reason' => $reason,
                        'value' => ['title' => $example->title, 'description' => $description]];
                    if (++$count === 3) {
                        break;
                    }
                }
            }
        }

        return ['groups' => $groups, 'ideas' => array_values($ideas)];
    }
}
