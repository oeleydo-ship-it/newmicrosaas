<?php

namespace App\Domain\Owner\Services;

class SystemDnsTxtResolver implements DnsTxtResolver
{
    public function lookupTxt(string $host): array
    {
        $records = @dns_get_record($host, DNS_TXT);
        if (! is_array($records)) {
            return [];
        }

        $values = [];
        foreach ($records as $record) {
            if (isset($record['txt']) && is_string($record['txt'])) {
                $values[] = $record['txt'];
            } elseif (isset($record['entries']) && is_array($record['entries'])) {
                $values[] = implode('', array_filter($record['entries'], 'is_string'));
            }
        }

        return $values;
    }
}
