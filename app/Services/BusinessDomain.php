<?php

namespace App\Services;

class BusinessDomain
{
    public function confirmed(string $domain, string $token): bool
    {
        $records = @dns_get_record('_carbizjobs.'.$domain.'.', DNS_TXT);
        foreach ($records ?: [] as $record) {
            if (($record['txt'] ?? null) === $token) {
                return true;
            }
        }

        return false;
    }
}
