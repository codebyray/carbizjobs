<?php

namespace App\Support;

use App\Models\CandidateProfile;
use App\Models\User;

final readonly class CandidateOnboarding
{
    // Each group requires at least one saved value, regardless of visibility.
    public const REQUIRED_GROUPS = [
        'handle' => ['handle'], 'name' => ['display_name'], 'headline' => ['headline'], 'intro' => ['intro'],
        'skills' => ['skills', 'specialties', 'practical_skills'], 'goals' => ['target_roles', 'dream_job', 'opportunity_types'],
    ];

    public array $checks;

    public ?string $next;

    public int $completed;

    public int $percent;

    public function __construct(?CandidateProfile $profile)
    {
        // A fully private profile can complete every step. Only saved fields count.
        $saved = array_map(
            fn ($fields) => collect($fields)->contains(fn ($field) => filled($profile?->{$field})),
            self::REQUIRED_GROUPS,
        );
        $this->checks = [
            'identity' => [
                'label' => 'Name and handle', 'done' => $saved['handle'] && $saved['name'],
                'tip' => 'Choose a permanent handle and the name you want to use. Your profile starts private.',
            ],
            'headline' => [
                'label' => 'Headline', 'done' => $saved['headline'],
                'tip' => 'Describe your role and specialty in one line, such as “Service advisor with fleet experience”.',
            ],
            'intro' => [
                'label' => 'Introduction', 'done' => $saved['intro'],
                'tip' => 'Write a few sentences about the work you enjoy and what you want to do next.',
            ],
            'skills' => [
                'label' => 'Skills', 'done' => $saved['skills'],
                'tip' => 'List practical skills, general skills or automotive specialties, such as diagnostics or parts sales.',
            ],
            'target_roles' => [
                'label' => 'Career goals', 'done' => $saved['goals'],
                'tip' => 'Choose early career opportunities, add a role to Interested in or describe your dream job.',
            ],
        ];

        $missing = array_filter($this->checks, fn ($check) => ! $check['done']);
        $this->next = array_key_first($missing);
        $this->completed = count($this->checks) - count($missing);
        $this->percent = (int) round(100 * $this->completed / count($this->checks));
    }

    public static function forUser(User $user): self
    {
        return new self(CandidateProfile::where('user_id', $user->id)->first(array_merge(...array_values(self::REQUIRED_GROUPS))));
    }
}
