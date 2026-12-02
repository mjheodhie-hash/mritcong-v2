<?php

require __DIR__.'/bootstrap.php';

use Tests\Integration\Safety;

try {
    $app = Safety::boot();
    $pdo = $app->make('db')->connection()->getPdo();
    $result = Safety::identity($pdo);
    $result['public_tables'] = (int) $pdo->query("SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public'")->fetchColumn();
    $result['environment'] = $app->environment();
    $result['mailer'] = $app['config']->get('mail.default');
    $result['queue'] = $app['config']->get('queue.default');
    $result['session'] = $app['config']->get('session.driver');
    $result['invitation_issuance_enabled'] = $app['config']->get('mritcong-invitations.enabled');
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
    echo "A7.2 read-only connection verification passed. No migrations or test fixtures executed.\n";
} catch (Throwable $e) {
    // Avoid dumping exception context that could include connection credentials.
    fwrite(STDERR, "A7.2 verification failed. No migrations or test fixtures were requested. Exception type: ".get_class($e)."\n");
    exit(1);
}
