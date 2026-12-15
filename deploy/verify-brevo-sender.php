<?php
// Explicit hosted read-only request; not called during startup or automated tests.
use App\Services\BrevoSenderCheck;
use App\Services\DeliveryTransport;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Factory;

if (array_slice($argv, 1) !== ['--read-only']) {
    fwrite(STDERR, "Use --read-only to explicitly authorize one Brevo sender-list request.\n"); exit(1);
}
try {
    require __DIR__.'/../vendor/autoload.php';
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (!app()->isProduction() || config('app.debug') || !DeliveryTransport::configured()) {
        fwrite(STDERR, "Sender check refused: hosted email configuration is not ready.\n"); exit(1);
    }
    $result = BrevoSenderCheck::verify(app(Factory::class), config('mail.mailers.brevo.key'), config('mail.from.address'));
    $message = match ($result) {
        'active_sender' => 'PASS: configured sender is active in Brevo. No message sent.',
        'authorization_failed' => 'FAIL: Brevo rejected authorization; verify key, permissions and authorized IP settings privately.',
        'rate_limited' => 'FAIL: Brevo rate limited the read-only request; do not repeatedly retry.',
        'sender_not_active' => 'FAIL: configured sender is absent or inactive; verify sender in Brevo.',
        'invalid_response' => 'FAIL: unexpected Brevo response; inspect provider status privately.',
        'invalid_configuration' => 'FAIL: sender check configuration is invalid.',
        default => 'FAIL: provider unavailable or connection failed; no automatic retry.',
    };
    fwrite($result === 'active_sender' ? STDOUT : STDERR, $message.PHP_EOL);
    exit($result === 'active_sender' ? 0 : 1);
} catch (Throwable) {
    fwrite(STDERR, "Sender diagnostic could not complete; private details suppressed.\n"); exit(1);
}
