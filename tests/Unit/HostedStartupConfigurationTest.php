<?php

use App\Services\HostedStartupConfiguration;

it('validates hosted startup configuration without exposing values', function (array $config, int $now, bool $argon, ?string $expectedMode, ?array $env, string $mode, array $expected): void {
    $result = HostedStartupConfiguration::inspect(static fn ($key) => $config[$key] ?? null, $now, $argon, $expectedMode, $env);
    $failures = array_keys(array_filter($result['checks'], static fn (bool $pass) => !$pass));
    sort($failures); sort($expected);
    expect($result['mode'])->toBe($mode)->and($failures)->toBe($expected);
    expect(json_encode($result))->not->toContain('TEST-ONLY-KEY')->not->toContain('sender@example.invalid');
})->with(require __DIR__.'/../Support/HostedStartupCases.php');
