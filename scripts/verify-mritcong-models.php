<?php

// Read-only metadata verification. Never run migrations or write records here.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!isset($argv[1]) || config('database.default') !== 'pgsql' || config('database.connections.pgsql.username') !== $argv[1]) {
    fwrite(STDERR, "STOP: Expected new MRITCONG PostgreSQL connection.\n");
    exit(1);
}
$manifest = json_decode(file_get_contents(__DIR__.'/mritcong-model-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$columns = DB::table('information_schema.columns')->where('table_schema', 'public')->get(['table_name', 'column_name'])->groupBy('table_name')->map(fn ($rows) => $rows->pluck('column_name')->all());
$errors = [];
$relationCount = 0;
foreach ($manifest as $class => $spec) {
    try {
        $fqcn = 'App\\Models\\'.$class;
        $model = new $fqcn;
        $table = $model->getTable();
        $actual = $columns->get($table, []);
        if ($table !== $spec['table'] || !$actual) throw new RuntimeException('Table mapping missing or incorrect');
        if ($model->getKeyName() !== $spec['key'] || $model->usesTimestamps() !== $spec['timestamps']) throw new RuntimeException('Key or timestamp configuration mismatch');
        if (array_diff($spec['columns'], $actual) || array_diff($actual, $spec['columns'])) throw new RuntimeException('Column mismatch: expected-only '.implode(',', array_diff($spec['columns'], $actual)).'; database-only '.implode(',', array_diff($actual, $spec['columns'])));
        if (array_diff(array_keys($model->getCasts()), $actual)) throw new RuntimeException('Cast references missing column');
        if ($model->getGuarded() !== ['*']) throw new RuntimeException('Mass assignment not guarded');
        foreach ($spec['relations'] as $name => $r) {
            $relation = $model->$name();
            $expected = $r['type'] === 'BelongsTo' ? BelongsTo::class : HasMany::class;
            if (!$relation instanceof $expected || $relation->getRelated()->getTable() !== $r['table'] || $relation->getForeignKeyName() !== $r['foreign']) throw new RuntimeException("Relationship mismatch: $name");
            $foreignTable = $r['type'] === 'BelongsTo' ? $table : $r['table'];
            if (!in_array($r['foreign'], $columns->get($foreignTable, []), true)) throw new RuntimeException("Foreign column missing: $name");
            $relationCount++;
        }
        echo "[OK] $class ($table)\n";
    } catch (Throwable $e) {
        $errors[] = "$class: ".$e->getMessage();
    }
}
try {
    $user = new App\Models\User;
    if (!in_array(Laravel\Fortify\TwoFactorAuthenticatable::class, class_uses_recursive($user), true)) throw new RuntimeException('Two-factor trait missing');
    if (!$user instanceof Illuminate\Contracts\Auth\MustVerifyEmail) throw new RuntimeException('Email verification contract missing');
    if (!in_array(App\Models\Concerns\HasMritcongPersonnel::class, class_uses_recursive($user), true)) throw new RuntimeException('Personnel trait missing');
    foreach (['account_type', 'is_active', 'last_login_at', 'deactivated_at'] as $column) {
        if (!array_key_exists($column, $user->getCasts()) || $user->isFillable($column)) throw new RuntimeException("User cast or mass assignment protection missing: $column");
    }
    $user->account_type = App\Enums\AccountType::SuperAdmin;
    $user->is_active = true;
    if (!$user->isActiveSuperAdmin()) throw new RuntimeException('Super admin helper failed');
    $user->is_active = false;
    if ($user->isActiveSuperAdmin()) throw new RuntimeException('Inactive super admin helper failed');
    echo "[OK] User (authentication traits and personnel casts)\n";
} catch (Throwable $e) { $errors[] = 'User: '.$e->getMessage(); }
echo "\nModels checked: ".count($manifest)." + User\nRelationship mappings checked: $relationCount\nErrors: ".count($errors)."\n";
foreach ($errors as $error) echo "[FAIL] $error\n";
exit($errors ? 1 : 0);
