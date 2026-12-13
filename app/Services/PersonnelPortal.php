<?php

namespace App\Services;

final class PersonnelPortal
{
    public static function baseUrl(): string
    {
        $host = strtolower(trim((string) config('mritcong-access.personnel_host')));
        if ($host === '') return rtrim((string) config('app.url'), '/');
        abort_unless(filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME), 503);
        return 'https://'.$host;
    }
}
