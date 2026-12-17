<?php
// Explicit release modes: no-backup acceptance is not backup confirmation.
function mritcongReleaseIntent(array $args, string $environment, string|false $flag): string
{
    if ($args === []) {
        return 'plan';
    }
    if ($args === ['--apply', '--backup-confirmed']) {
        if ($environment === 'production' && $flag !== 'apply-30-after-backup') {
            throw new RuntimeException('Production backup mode requires its matching release instruction.');
        }
        if (!in_array($environment, ['production', 'local'], true)) {
            throw new RuntimeException('Unsupported release environment.');
        }
        return 'backup';
    }
    if ($args === ['--apply', '--no-backup-risk-accepted']
        && $environment === 'production'
        && $flag === 'apply-30-without-backup') {
        return 'no-backup';
    }
    throw new RuntimeException('Unrecognized or inconsistent release intent.');
}
