<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/** Pure configuration checks: no database, network, queue, filesystem or secret output. */
final class HostedStartupConfiguration
{
    /** @return array{mode: string, checks: array<string, bool>} */
    public static function inspect(callable $get, int $now, bool $argon2id, ?string $expectedMode = null, ?array $environment = null): array
    {
        $key = $get('mail.mailers.brevo.key');
        $cutoff = $get('mail.operational.not_before');
        // Only null and the empty string mean disabled. Whitespace or a wrong type is invalid.
        $absent = static fn (mixed $value): bool => $value === null || $value === '';
        $disabled = $absent($key) && $absent($cutoff);
        $mode = $disabled ? 'disabled' : 'enabled';
        $checks = [
            'APP_ENV must be production' => $get('app.env') === 'production',
            'APP_DEBUG must be false' => $get('app.debug') === false,
            'SESSION_SECURE_COOKIE must be true' => $get('session.secure') === true,
            'DB_CONNECTION must be pgsql' => $get('database.default') === 'pgsql',
            'SESSION_DRIVER must be database' => $get('session.driver') === 'database',
            'CACHE_STORE must be database' => $get('cache.default') === 'database',
            'QUEUE_CONNECTION must be database' => $get('queue.default') === 'database',
            'MAIL_MAILER must be array' => $get('mail.default') === 'array',
            'Array mail transport must remain in memory' => $get('mail.mailers.array.transport') === 'array',
        ];
        if ($expectedMode !== null) {
            $checks['Startup email mode must match resolved Laravel configuration'] = $expectedMode === $mode;
        }
        if ($environment !== null) {
            // Compare without displaying either the raw or resolved value.
            foreach (['BREVO_API_KEY' => $key, 'MRITCONG_MAIL_NOT_BEFORE' => $cutoff] as $name => $resolved) {
                $raw = $environment[$name] ?? null;
                $checks[$name.' must match the application process environment'] =
                    ($absent($raw) && $absent($resolved)) || (is_string($raw) && is_string($resolved) && hash_equals($raw, $resolved));
            }
        }
        if ($disabled) {
            $checks['Email delivery must be disabled without credentials and cutoff'] = $get('mritcong-delivery.enabled') === false;
            $checks['Personnel invitations must be disabled without credentials and cutoff'] = $get('mritcong-invitations.enabled') === false;
        } else {
            $checks['BREVO_API_KEY must be nonempty without whitespace or control characters'] = is_string($key) && $key !== '' && preg_match('/[\x00-\x20\x7f]/', $key) === 0;
            $checks['MRITCONG_MAIL_NOT_BEFORE must be a valid UTC timestamp not in the future'] = self::validCutoff($cutoff, $now);
            $checks['MAIL_FROM_ADDRESS must be a valid email address'] = is_string($get('mail.from.address')) && filter_var($get('mail.from.address'), FILTER_VALIDATE_EMAIL) !== false;
            $name = $get('mail.from.name');
            $checks['MAIL_FROM_NAME must be nonempty without control characters'] = is_string($name) && trim($name) !== '' && preg_match('/[\x00-\x1f\x7f]/', $name) === 0;
            $checks['Brevo transport must be configured'] = $get('mail.mailers.brevo.transport') === 'brevo';
            $checks['Email delivery readiness must be enabled'] = $get('mritcong-delivery.enabled') === true;
            $checks['Personnel invitation readiness must be enabled'] = $get('mritcong-invitations.enabled') === true;
            $limit = $get('mail.operational.daily_attempt_limit');
            $checks['MRITCONG_BREVO_DAILY_ATTEMPT_LIMIT must be an integer from 1 to 300'] = (is_int($limit) || is_string($limit)) && preg_match('/\A[1-9][0-9]{0,2}\z/D', (string) $limit) === 1 && (int) $limit <= 300;
            $checks['Database queue driver must be database'] = $get('queue.connections.database.driver') === 'database';
            $checks['DB_QUEUE_RETRY_AFTER must exceed the 60-second worker timeout'] = is_int($get('queue.connections.database.retry_after')) && $get('queue.connections.database.retry_after') > 60;
            $checks['DB_QUEUE_CONNECTION must be pgsql or absent'] = in_array($get('queue.connections.database.connection'), [null, 'pgsql'], true);
            $checks['DB_QUEUE_TABLE must be jobs'] = $get('queue.connections.database.table') === 'jobs';
            $checks['HASH_DRIVER must be argon2id'] = $get('hashing.driver') === 'argon2id';
            $checks['PHP must support argon2id'] = $argon2id;
        }
        return ['mode' => $mode, 'checks' => $checks];
    }

    /** The exact UTC format and non-future boundary used by the operational policy. */
    public static function validCutoff(mixed $value, int $now): bool
    {
        if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/D', $value)) return false;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
        return $date !== false && $date->format('Y-m-d\TH:i:s\Z') === $value && $date->getTimestamp() <= $now;
    }
}
