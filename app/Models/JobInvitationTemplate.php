<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class JobInvitationTemplate extends Model
{
    public const DEFAULT_MESSAGE = 'Hi {first_name}, your experience caught my attention. Would you be interested in applying for {job} at {company}?';

    public const EARLY_CAREER_MESSAGE = 'Hi {first_name}, I’d like to invite you to apply for {job} at {company}. We’d love to hear about your training, hands-on projects and what you’d like to learn next.';

    protected $hidden = ['message'];

    protected function casts(): array
    {
        return ['message' => 'encrypted'];
    }

    public static function personalize(string $message, CandidateProfile $profile, JobListing $job): string
    {
        return strtr($message, [
            '{first_name}' => Str::before(trim($profile->display_name), ' '),
            '{job}' => $job->title,
            '{company}' => $job->employer->name,
        ]);
    }
}
