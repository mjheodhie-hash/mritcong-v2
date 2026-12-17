<?php
require __DIR__.'/../deploy/release-intent.php';
$cases = [
    [['--apply','--backup-confirmed'], 'production', 'apply-28-after-backup', null],
    [['--apply','--no-backup-risk-accepted'], 'production', 'apply-28-without-backup', null],
    [['--apply','--backup-confirmed'], 'production', 'apply-29-after-backup', null],
    [['--apply','--no-backup-risk-accepted'], 'production', 'apply-29-without-backup', null],
    [[], 'production', false, 'plan'],
    [[], 'production', 'apply-30-without-backup', 'plan'],
    [['--apply','--backup-confirmed'], 'production', 'apply-30-after-backup', 'backup'],
    [['--apply','--backup-confirmed'], 'local', false, 'backup'],
    [['--apply','--no-backup-risk-accepted'], 'production', 'apply-30-without-backup', 'no-backup'],
    [['--apply','--backup-confirmed'], 'production', 'apply-30-without-backup', null],
    [['--apply','--no-backup-risk-accepted'], 'production', 'apply-30-after-backup', null],
    [['--apply','--no-backup-risk-accepted'], 'production', false, null],
    [['--apply','--backup-confirmed'], 'production', false, null],
    [['--apply','--no-backup-risk-accepted'], 'local', 'apply-30-without-backup', null],
    [['--apply','--no-backup-risk-accepted'], 'testing', 'apply-30-without-backup', null],
    [['--apply'], 'production', 'apply-30-without-backup', null],
    [['--apply','--backup-confirmed','--no-backup-risk-accepted'], 'production', 'apply-30-without-backup', null],
    [['--no-backup-risk-accepted','--apply'], 'production', 'apply-30-without-backup', null],
    [['--apply','--no-backup-risk-accepted'], 'production', 'unknown', null],
    [['--apply','--backup-confirmed'], 'production', 'apply-27-after-backup', null],
    [['--apply','--no-backup-risk-accepted'], 'production', 'apply-27-without-backup', null],
];
foreach ($cases as $index => [$args,$env,$flag,$expected]) {
    try { $actual=mritcongReleaseIntent($args,$env,$flag); }
    catch (RuntimeException) { $actual=null; }
    if ($actual !== $expected) {
        fwrite(STDERR, "Release intent case ".($index+1)." failed.\n");
        exit(1);
    }
}
echo "Release intent regression: ".count($cases)." cases passed. No database or services used.\n";
