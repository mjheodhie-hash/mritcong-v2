param([ValidateSet('Verify','Smoke','Schema','Lifecycle','Configuration','Invitations','Personnel','Email','All')][string]$Mode = 'Verify')
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
if ((Split-Path -Leaf $root) -ne 'mritcong-v2-testing') { throw 'Wrong worktree.' }
Push-Location $root
$setNames = @('APP_ENV','APP_KEY','DB_PASSWORD','MRITCONG_INTEGRATION_RUNNER')
try {
    $branch = git branch --show-current
    if ($LASTEXITCODE -ne 0 -or $branch -ne 'feature/foundation-integration-tests') { throw 'Wrong Git branch.' }
    if (Test-Path .env) { throw 'Unexpected .env; do not use the operational environment.' }
    if (Test-Path bootstrap/cache/config.php) { throw 'Unexpected configuration cache; stop and inspect.' }
    $inherited = @(Get-ChildItem Env: | Where-Object { $_.Name -match '^(DB_|DATABASE_|APP_|MAIL_|QUEUE_|SESSION_|CACHE_|REDIS_|SUPABASE_|MRITCONG_|PG|AWS_|FILESYSTEM_|HASH_|BROADCAST_|LOG_|TEST_TOKEN|LARAVEL_PARALLEL)' })
    if ($inherited.Count -gt 0) { throw ('Unexpected inherited environment names: ' + (($inherited | ForEach-Object Name) -join ', ')) }
    if (!(Test-Path vendor/autoload.php)) { throw 'Run composer install --no-scripts first.' }
    git check-ignore --quiet .env.testing
    if ($LASTEXITCODE -ne 0) { throw '.env.testing is not ignored by Git.' }
    if (git ls-files -- .env.testing) { throw '.env.testing is tracked by Git.' }
    if (!(Test-Path .env.testing)) { Copy-Item tests/Integration/testing.env.example .env.testing }
    if ((Get-FileHash .env.testing).Hash -ne (Get-FileHash tests/Integration/testing.env.example).Hash) { throw 'Testing environment differs from template.' }
    $secret = Read-Host 'Enter the LOCAL mritcong_tester password (not Supabase)' -AsSecureString
    $credential = New-Object System.Management.Automation.PSCredential('mritcong_tester', $secret)
    $env:DB_PASSWORD = $credential.GetNetworkCredential().Password
    if ([string]::IsNullOrEmpty($env:DB_PASSWORD)) { throw 'Empty password.' }
    $bytes = New-Object byte[] 32
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
    $env:APP_KEY = 'base64:' + [Convert]::ToBase64String($bytes)
    $env:APP_ENV = 'testing'
    $env:MRITCONG_INTEGRATION_RUNNER = '1'
    php tests/Integration/verify.php
    if ($LASTEXITCODE -ne 0) { throw 'Connection verification failed. Do not run tests.' }
    if ($Mode -eq 'Schema') {
        php tests/Integration/schema.php apply
        if ($LASTEXITCODE -ne 0) { throw 'Guarded schema migration failed. Do not reset the database.' }
    }
    if ($Mode -eq 'Lifecycle') {
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Schema or fixture isolation check failed.' }
        php vendor/bin/pest --configuration phpunit.integration.xml --filter CongressLifecycleTest
        $testExit = $LASTEXITCODE
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Post-test schema or fixture isolation check failed. Do not reset the database.' }
        if ($testExit -ne 0) { throw 'Congress lifecycle tests failed. Review the results above.' }
    }
    if ($Mode -eq 'Configuration') {
        php -r "exit(extension_loaded('gd') ? 0 : 1);"
        if ($LASTEXITCODE -ne 0) { throw 'GD is required for QR integration tests. Enable GD in the CLI PHP installation.' }
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Schema or fixture isolation check failed.' }
        php vendor/bin/pest --configuration phpunit.integration.xml --filter ConfigurationVersioningTest
        $testExit = $LASTEXITCODE
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Post-test schema or fixture isolation check failed. Do not reset the database.' }
        if ($testExit -ne 0) { throw 'Configuration versioning tests failed. Review the results above.' }
    }
    if ($Mode -eq 'Invitations') {
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Schema or fixture isolation check failed.' }
        php vendor/bin/pest --configuration phpunit.integration.xml --filter CommitteeInvitationTest
        $testExit = $LASTEXITCODE
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Post-test schema or fixture isolation check failed. Do not reset the database.' }
        if ($testExit -ne 0) { throw 'Committee invitation tests failed. Review the results above.' }
    }
    if ($Mode -eq 'Personnel') {
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Schema or fixture isolation check failed.' }
        php vendor/bin/pest --configuration phpunit.integration.xml --filter PersonnelSecurityTest
        $testExit = $LASTEXITCODE
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Post-test schema or fixture isolation check failed. Do not reset the database.' }
        if ($testExit -ne 0) { throw 'Personnel security tests failed. Review the results above.' }
    }
    if ($Mode -eq 'Email') {
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Schema or fixture isolation check failed.' }
        php vendor/bin/pest --configuration phpunit.integration.xml --filter EmailOutboxTest
        $testExit = $LASTEXITCODE
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Post-test schema or fixture isolation check failed. Do not reset the database.' }
        if ($testExit -ne 0) { throw 'Email outbox tests failed. Review the results above.' }
    }
    if ($Mode -eq 'All') {
        php -r "exit(extension_loaded('gd') ? 0 : 1);"
        if ($LASTEXITCODE -ne 0) { throw 'GD is required for QR integration tests. Enable GD in CLI PHP.' }
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Schema or fixture isolation check failed.' }
        php vendor/bin/pest --configuration phpunit.integration.xml --fail-on-skipped --fail-on-incomplete --fail-on-risky
        $testExit = $LASTEXITCODE
        php tests/Integration/schema.php check
        if ($LASTEXITCODE -ne 0) { throw 'Post-test schema or fixture isolation check failed. Do not reset the database.' }
        if ($testExit -ne 0) { throw 'Consolidated foundation tests failed. Review the results above.' }
        Write-Host 'A7.8 consolidated integration suite and fixture isolation passed.'
    }
    if ($Mode -eq 'Smoke') {
        php vendor/bin/pest --configuration phpunit.integration.xml --filter ConnectionSmokeTest
        if ($LASTEXITCODE -ne 0) { throw 'Smoke test failed.' }
    }
} finally {
    foreach ($name in $setNames) { Remove-Item "Env:$name" -ErrorAction SilentlyContinue }
    Remove-Variable secret,credential,bytes -ErrorAction SilentlyContinue
    Pop-Location
}
