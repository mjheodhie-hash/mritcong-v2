<?php
// Pure validation checks, independent of Laravel and the database.
require __DIR__.'/../app/Services/WorkflowInput.php';
use App\Services\WorkflowInput;
$cases = require __DIR__.'/../tests/Support/WorkflowInputCases.php';
foreach ($cases as $name => [$kind,$args,$expected]) {
    $result = match ($kind) {
        'phone' => WorkflowInput::contactNumber(...$args),
        'token' => WorkflowInput::sameToken(...$args),
        'time' => WorkflowInput::withinLifetime(...$args),
    };
    if ($result !== $expected) throw new RuntimeException('Workflow validation failed: '.$name);
    echo 'PASS: '.$name.PHP_EOL;
}
echo 'Workflow input regression: '.count($cases).' cases passed. No live services used.'.PHP_EOL;
