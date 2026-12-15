<?php

namespace App\Services;

/** Pure validation shared by public and personnel workflows. */
final class WorkflowInput
{
    public static function sameToken(mixed $expected, mixed $supplied): bool
    {
        return is_string($expected) && $expected !== '' && is_string($supplied) && hash_equals($expected, $supplied);
    }

    public static function contactNumber(mixed $value): bool
    {
        return is_string($value) && strlen($value) >= 7 && strlen($value) <= 40
            && preg_match('/\A\+?[0-9(). -]+\z/D', $value) === 1
            && strlen(preg_replace('/\D/', '', $value)) >= 7;
    }

    public static function withinLifetime(mixed $issued, int $now, int $seconds): bool
    {
        return is_int($issued) && $issued >= $now - $seconds && $issued <= $now;
    }
}
