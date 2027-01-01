<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\TalentPoolEntry;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class SourcingAttribution
{
    public const CHANNELS = [
        'recommendation' => 'Suggested candidates',
        'alert' => 'Saved search alerts',
        'search' => 'Candidate search',
        'directory' => 'Candidate directory',
        'profile' => 'Candidate profiles',
        'pool' => 'Talent pools',
        'shortlist' => 'Shortlists',
        'record' => 'Recruiting records',
        'connection' => 'Existing contacts',
        'invitation' => 'Unattributed invitations',
        'apply' => 'Other Quick Apply',
        'contact' => 'Other employer contact',
    ];

    // Carry the rendered source through the composer, including across the public and app hosts.
    // This token is for measurement only. It never grants access to a profile or a job.
    public static function origin(int $profile, ?int $company = null, ?int $job = null, ?int $pool = null): ?string
    {
        $channel = match (true) {
            request()->routeIs('employer.search.recommendations') => 'recommendation',
            request()->routeIs('employer.search.matches') => 'alert',
            request()->routeIs('employer.search.index') => 'search',
            request()->routeIs('candidates.index') => 'directory',
            request()->routeIs('candidates.show') => 'profile',
            request()->routeIs('employer.pools.index') => 'pool',
            request()->routeIs('employer.shortlists.index') => 'shortlist',
            request()->routeIs('employer.contacts.index') => 'connection',
            request()->routeIs('employer.*.record') => 'record',
            default => null,
        };
        if (! $channel) {
            return null;
        }
        if ($channel === 'profile' && self::read(request()->query('origin'), request()->user(), $profile)) {
            return request()->query('origin');
        }

        return Crypt::encryptString(json_encode([
            'channel' => $channel, 'owner' => auth()->id(), 'profile' => $profile, 'company' => $company,
            'job' => $job, 'pool' => $pool, 'shown' => today('UTC')->toDateString(), 'until' => now()->addDay()->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    public static function read(mixed $token, ?User $user, int $profile): ?array
    {
        if (! $user || ! is_string($token) || $token === '' || strlen($token) > 2048) {
            return null;
        }
        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }
        if (($data['owner'] ?? null) !== $user->id || ($data['profile'] ?? null) !== $profile
            || ($data['until'] ?? 0) <= now()->timestamp || ! isset(self::CHANNELS[$data['channel'] ?? ''])) {
            return null;
        }

        return $data;
    }

    public static function visit(Request $request, Response $response): void
    {
        $view = $response->getOriginalContent();
        if (! $view instanceof View) {
            return;
        }
        $data = $view->getData();
        if ($request->routeIs('candidates.show') && isset($data['profile'])) {
            self::engage($request->query('origin'), $request->user(), $data['profile']->id, 'viewed');
        }
        if (! $request->routeIs('employer.search.recommendations') || ! isset($data['job'], $data['profiles']) || $data['profiles']->isEmpty()) {
            return;
        }

        $rows = [];
        foreach ($data['profiles'] as $profile) {
            $rows[] = [
                'owner_id' => $request->user()->id, 'employer_id' => $data['company']->id,
                'job_listing_id' => $data['job']->id, 'candidate_profile_id' => $profile->id,
                'shown_on' => today('UTC')->toDateString(),
            ];
        }
        DB::table('candidate_suggestion_days')->insertOrIgnore($rows);
    }

    public static function engage(mixed $token, User $user, int $profile, string $action, ?Employer $company = null, ?int $job = null): ?array
    {
        $data = self::read($token, $user, $profile);
        if (! $data || ($company && $data['company'] && $data['company'] !== $company->id)
            || ($data['job'] && in_array($action, ['contacted', 'invited'], true) && $data['job'] !== $job)) {
            return null;
        }
        if ($data['channel'] === 'pool' && (! $company || $company->user_id !== $user->id
            || ! TalentPoolEntry::visibleIn($user, $company)->where('talent_pool_id', $data['pool'])
                ->where('candidate_profile_id', $profile)->exists())) {
            return null;
        }
        if ($data['channel'] === 'recommendation') {
            DB::table('candidate_suggestion_days')->where([
                'owner_id' => $user->id, 'employer_id' => $data['company'], 'job_listing_id' => $data['job'],
                'candidate_profile_id' => $profile, 'shown_on' => $data['shown'],
            ])->update([$action => true]);
        }

        return $data;
    }
}
