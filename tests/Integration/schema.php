<?php

require __DIR__.'/bootstrap.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Tests\Integration\Safety;
use Tests\Integration\SchemaState;

try {
    $mode = $argv[1] ?? '';
    if (!in_array($mode, ['apply', 'check', 'upgrade-single-day', 'restore-single-day'], true)) {
        throw new RuntimeException('Use the guarded runner with Schema or Lifecycle mode.');
    }
    $app = Safety::boot();
    SchemaState::expectedMigrations();
    if (in_array($mode,['upgrade-single-day','restore-single-day'],true)) {
        $upgrade = $mode === 'upgrade-single-day';
        $db = $app->make('db')->connection('pgsql');
        // Only the verified empty isolated checkpoint can be temporarily changed.
        $result = $db->transaction(function () use ($app,$db,$upgrade) {
            $db->statement("SET LOCAL lock_timeout = '5s'");
            $tables = SchemaState::tables($app);
            if (count($tables) !== ($upgrade?55:56)) throw new RuntimeException('Unexpected table inventory.');
            foreach ($tables as $table) {
                if (!preg_match('/\A[a-z][a-z0-9_]*\z/D',$table)) throw new RuntimeException('Unexpected table name.');
            }
            $db->statement('LOCK TABLE '.implode(', ',array_map(fn ($name) => '"public"."'.$name.'"',$tables)).' IN ACCESS EXCLUSIVE MODE');
            SchemaState::check($app,$upgrade);
            $names=[SchemaState::SINGLE_DAY,SchemaState::FREE_REGISTRATION,SchemaState::PREFERRED_NAME,SchemaState::DELIVERY_VERIFICATION,SchemaState::DELIVERY_CORRECTION,SchemaState::REGISTRATION_EMAIL,SchemaState::EVALUATION_EMAIL];
            foreach ($upgrade?$names:array_reverse($names) as $name) {
                $migration = require database_path('migrations/'.$name.'.php');
                if ($upgrade) {
                    $migration->up();
                    $db->table('migrations')->insert(['migration'=>$name,'batch'=>1+(int)$db->table('migrations')->max('batch')]);
                } else {
                    $migration->down();
                    $db->table('migrations')->where('migration',$name)->delete();
                }
            }
            return SchemaState::check($app,!$upgrade);
        });
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
        echo $upgrade ? "Temporary single-date schema applied to isolated database.\n" : "Original 13-migration isolated schema restored and fixture isolation verified.\n";
        exit(0);
    }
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
