<?php

namespace App\Services;

use App\Models\EmployerVerification;
use App\Models\ExternalJob;
use App\Models\JobListing;

final class RecruitmentSafety
{
    private const SHORTENERS = ['bit.ly', 'tinyurl.com', 't.co', 'is.gd', 'rb.gy', 'cutt.ly', 'shorturl.at', 'rebrand.ly', 'ow.ly', 'tiny.cc', 'forms.gle'];

    private const MESSENGERS = ['wa.me', 'whatsapp.com', 't.me', 'telegram.me', 'telegram.org', 'signal.me', 'discord.gg', 'm.me'];

    private const PAYMENTS = ['cash.app', 'paypal.me', 'venmo.com', 'buy.stripe.com', 'ko-fi.com'];

    public static function application(JobListing|ExternalJob $job): array
    {
        $domain = $job instanceof JobListing && ! $job->is_confidential && $job->employer
            ? EmployerVerification::domainFor($job->employer) : null;

        return self::destination((string) $job->apply_url, $domain);
    }

    // Local checks only. Never fetch an employer-supplied URL or follow its redirects.
    public static function destination(string $url, ?string $domain = null): array
    {
        $host = strtolower(rtrim((string) parse_url($url, PHP_URL_HOST), '.'));
        $warnings = [];
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'http') {
            $warnings[] = 'This link uses HTTP. Information you enter may be exposed.';
        }
        if (self::matchesHost($host, self::SHORTENERS)) {
            $warnings[] = 'This shortened link hides the final destination.';
        }
        if (self::matchesHost($host, self::MESSENGERS)) {
            $warnings[] = 'This link opens a messaging service. Confirm the recruiter’s identity before moving the conversation.';
        }
        if (self::matchesHost($host, ['forms.office.com', 'forms.cloud.microsoft'])
            || ($host === 'docs.google.com' && str_starts_with((string) parse_url($url, PHP_URL_PATH), '/forms/'))) {
            $warnings[] = 'This link goes to a shared form. Confirm who collects the answers before entering personal information.';
        }
        if (self::matchesHost($host, self::PAYMENTS)) {
            $warnings[] = 'This link goes to a payment service. Do not pay to apply or secure a job.';
        }
        if (preg_match('/(^|\.)xn--/', $host)) {
            $warnings[] = 'This address uses an encoded domain. Check the spelling against the employer’s website.';
        }
        if ($domain && ! self::matchesHost($host, [$domain])
            && (str_contains($host, $domain.'.') || (strlen($domain) >= 8 && levenshtein(preg_replace('/^www\./', '', $host), $domain) === 1))) {
            $warnings[] = 'This address resembles the company website but belongs to another domain.';
        }

        return $warnings;
    }

    private static function matchesHost(string $host, array $domains): bool
    {
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    // Return guidance only. Message bodies and matches are never logged or sent to a third party.
    public static function prompts(string $text): array
    {
        $text = mb_strtolower(preg_replace('/\s+/u', ' ', $text));
        $warnings = [];
        if (HiringReviewSafety::pressure($text)) {
            $warnings[] = 'Hiring feedback is voluntary. You never need to prove, disclose or change a rating to be considered for a job. Report threats or pressure.';
        }
        if (preg_match('~
            \b(?:
                gift[ ]cards? | wire[ ](?:money|transfer) | cash[ ]?app | venmo | paypal\.me | crypto(?:currency)? | bitcoin
                | (?:send|wire|deposit|transfer)[ ](?:(?:us|me)[ ])?(?:money|funds|payment|\$\d+)
                | (?:pay|send|transfer)[ ](?:(?:us|me)[ ])?(?:a[ ])?(?:fee|deposit|payment)
                | (?:application|processing|training|equipment|background[ ]check|registration|onboarding)[ ]fees?
                | (?:pay|deposit|transfer|purchase|buy)\b.{0,32}(?:upfront|in[ ]advance|equipment|supplies|to[ ](?:apply|start|secure))
                | deposit[ ](?:this|the|a)[ ]check | payment[ ](?:is[ ])?required
            )\b~ux', $text)) {
            $warnings[] = 'Do not pay to apply, buy gift cards or deposit a check to purchase equipment.';
        }
        if (preg_match('~
            \b(?:
                ssn | social[ ]security | tax[ ]id | passport[ ]number | driver.s[ ]licen[cs]e[ ]number
                | send[ ](?:(?:me|us)[ ])?your[ ](?:id|passport)
                | bank[ ](?:account|details|info) | routing[ ]number | account[ ]number | (?:debit|credit)[ ]card
                | passwords? | passcode | one.time[ ](?:code|pin|password) | (?:login|verification|security)[ ]code
                | direct[ ]deposit[ ](?:details|form|info)
                | (?:photo|copy|picture|scan)[ ]of[ ](?:your[ ])?(?:id|passport|driver.s[ ]licen[cs]e)
            )\b~ux', $text)) {
            $warnings[] = 'Do not share identity documents, banking information, passwords or verification codes here.';
        }
        if (preg_match('~\b(?:whatsapp\b|telegram\b|signal\.me\b|t\.me/|wa\.me/|bit\.ly/|tinyurl\.com/)~u', $text)) {
            $warnings[] = 'Stay on Car Business Jobs until you independently confirm the recruiter’s identity.';
        }

        return $warnings;
    }
}
