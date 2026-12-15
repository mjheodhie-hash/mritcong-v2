<?php

use App\Services\WorkflowInput;

it('validates workflow inputs before using them', function (string $kind, array $args, bool $expected): void {
    $result = match ($kind) {
        'phone' => WorkflowInput::contactNumber(...$args),
        'token' => WorkflowInput::sameToken(...$args),
        'time' => WorkflowInput::withinLifetime(...$args),
    };
    expect($result)->toBe($expected);
})->with(require __DIR__.'/../Support/WorkflowInputCases.php');
