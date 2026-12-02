<?php

require __DIR__.'/bootstrap.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Tests\Integration\Safety;
use Tests\Integration\SchemaState;

try {
    $mode = $argv[1] ?? '';
    if (!in_array($mode, ['apply', 'check'], true)) {
        throw new RuntimeException('Use the guarded runner with Schema or Lifecycle mode.');
    }
    $app = Safety::boot();
    SchemaState::expectedMigrations();
    if ($mode === 'apply' && SchemaState::tables($app) === []) {
        $kernel = $app->make(Kernel::class);
        $code = $kernel->call('migrate', ['--database' => 'pgsql', '--force' => true]);
        echo $kernel->output();
        if ($code !== 0) {
            throw new RuntimeException('Forward migration returned nonzero exit status.');
        }
    }
    // Existing partial/nonempty schemas are refused, never wiped or reset.
    echo json_encode(SchemaState::check($app), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
    echo "A7.3 schema and fixture isolation verified.\n";
} catch (Throwable $e) {
    // Do not dump arbitrary exception context, DSNs, or environment variables.
    fwrite(STDERR, 'A7.3 failed: '.get_class($e).PHP_EOL);
    if ($e instanceof QueryException) {
        fwrite(STDERR, 'SQLSTATE: '.($e->errorInfo[0] ?? 'unknown').PHP_EOL);
        // Only migration SQL is executed by this entry point; report its driver diagnostic.
        fwrite(STDERR, (string) ($e->errorInfo[2] ?? '').PHP_EOL);
    } elseif (get_class($e) === RuntimeException::class) {
        fwrite(STDERR, $e->getMessage().PHP_EOL);
    }
    exit(1);
}
