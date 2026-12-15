<?php
// Standalone regression suite: no dependencies, configuration, credentials or database.
require __DIR__.'/../app/Services/HostedStartupConfiguration.php';
$cases = require __DIR__.'/../tests/Support/HostedStartupCases.php';
foreach ($cases as $name => [$config,$now,$argon,$expectedMode,$env,$mode,$expected]) {
    $result = \App\Services\HostedStartupConfiguration::inspect(static fn ($key) => $config[$key] ?? null, $now, $argon, $expectedMode, $env);
    $failures = array_keys(array_filter($result['checks'], static fn (bool $pass) => !$pass));
    sort($failures); sort($expected);
    $output = json_encode($result, JSON_THROW_ON_ERROR);
    if ($result['mode'] !== $mode || $failures !== $expected || str_contains($output,'TEST-ONLY-KEY') || str_contains($output,'sender@example.invalid')) {
        fwrite(STDERR,"FAIL: $name\n"); exit(1);
    }
    echo "PASS: $name\n";
}
echo 'Hosted startup regression: '.count($cases)." cases passed. No live services used.\n";
