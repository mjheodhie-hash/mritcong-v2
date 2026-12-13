<?php
// Offline checks: no application bootstrap, .env, database, live credentials or network.
require __DIR__.'/../vendor/autoload.php';

use App\Mail\BrevoTransport;
use Illuminate\Http\Client\Factory;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;

const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';
const SENDER = 'sender@example.invalid';
const RECIPIENT = 'recipient@example.invalid';
const FAKE_KEY = 'TEST-ONLY-NOT-A-REAL-KEY';

function check(bool $value, string $message): void {
    if (!$value) throw new RuntimeException($message);
}
function fakeTransport(int $status = 201, array $response = ['messageId' => '<fake@example.invalid>']): array {
    $http = new Factory;
    $http->preventStrayRequests();
    $http->fake([ENDPOINT => Factory::response($response, $status)]);
    return [$http, new BrevoTransport($http, FAKE_KEY, SENDER)];
}
function message(): Email {
    return (new Email)->from('MRITCONG <'.SENDER.'>')->to(RECIPIENT)->subject('TEST ONLY')->text('Text <bold> & more');
}
function rejects(callable $action): void {
    try { $action(); } catch (TransportException) { return; }
    throw new RuntimeException('Expected transport rejection.');
}

[$http, $transport] = fakeTransport();
$sent = $transport->send(message()->attach('PNG bytes', 'ATT-IND-000001.png', 'image/png')->attach('PDF bytes', 'CERT-000001.pdf', 'application/pdf'));
check($sent->getMessageId() === '<fake@example.invalid>', 'Provider ID not retained.');
check(count($http->recorded()) === 1, 'Expected exactly one request.');
$request = $http->recorded()[0][0]; $payload = $request->data();
check($request->url() === ENDPOINT && $request->method() === 'POST' && $request->hasHeader('api-key', FAKE_KEY), 'Request destination or authentication mismatch.');
check($payload['sender'] === ['email' => SENDER, 'name' => 'MRITCONG'] && $payload['to'][0]['email'] === RECIPIENT && count($payload['to']) === 1, 'Incorrect sender or recipient.');
check($payload['replyTo']['email'] === SENDER && $payload['to'][0]['contactPixelTrackingConsent'] === false && $payload['to'][0]['removeTrackingPixel'] === true, 'Reply-to or privacy option missing.');
check($payload['subject'] === 'TEST ONLY' && $payload['textContent'] === 'Text <bold> & more' && str_contains($payload['htmlContent'], '&lt;bold&gt; &amp; more'), 'Literal text was not preserved.');
check($payload['attachment'] === [['name'=>'ATT-IND-000001.png','content'=>base64_encode('PNG bytes')], ['name'=>'CERT-000001.pdf','content'=>base64_encode('PDF bytes')]], 'Attachment data mismatch.');
echo "PASS: API request, sender, recipient, reply-to, text escaping, QR/PDF attachments and provider ID\n";

[$http, $transport] = fakeTransport();
$transport->send(message()->html('<p>Approved HTML</p>'));
check($http->recorded()[0][0]->data()['htmlContent'] === '<p>Approved HTML</p>', 'HTML was altered.');
echo "PASS: existing HTML invitation content\n";

foreach ([400, 401, 429, 500, 302] as $status) {
    [$http, $transport] = fakeTransport($status, ['message'=>'TEST ONLY response']);
    rejects(fn () => $transport->send(message()));
    check(count($http->recorded()) === 1, 'Unexpected retry or redirect.');
}
echo "PASS: unsuccessful responses fail closed without retry or redirect\n";

[$http, $transport] = fakeTransport(201, ['messageId'=>'']);
rejects(fn () => $transport->send(message()));
check(count($http->recorded()) === 1, 'Unexpected retry.');
echo "PASS: missing provider ID is not accepted\n";

[$http, $transport] = fakeTransport();
rejects(fn () => $transport->send(message()->from('different@example.invalid')));
rejects(fn () => $transport->send(message()->addTo('other@example.invalid')));
rejects(fn () => $transport->send(message()->bcc('other@example.invalid')));
rejects(fn () => $transport->send(message()->replyTo('other@example.invalid')));
rejects(fn () => $transport->send(message()->attach('bad', 'bad.exe', 'application/octet-stream')));
rejects(fn () => $transport->send(message()->attach('bad', 'bad.pdf', 'image/png')->embed('x', 'embedded.png', 'image/png')));
check(count($http->recorded()) === 0, 'Invalid message reached the provider.');
echo "PASS: wrong sender, multiple recipients, BCC, reply-to and unsupported attachments blocked\n";

$http = new Factory;
$http->preventStrayRequests();
$http->fake([ENDPOINT => fn () => throw new \Illuminate\Http\Client\ConnectionException('TEST ONLY private error')]);
$transport = new BrevoTransport($http, FAKE_KEY, SENDER);
try {
    $transport->send(message());
    throw new RuntimeException('Expected connection failure.');
} catch (TransportException $e) {
    check(!str_contains($e->getMessage(), 'private error') && $e->getPrevious() === null, 'Provider exception leaked.');
}
echo "PASS: transport exceptions are redacted\n";
[$http, $transport] = fakeTransport();
$transport = new BrevoTransport($http, FAKE_KEY, SENDER, static fn (string $email): bool => false);
rejects(fn () => $transport->send(message()));
check(count($http->recorded()) === 0, 'Rejected recipient reached the provider.');
echo "PASS: recipient authorization guard\n";
echo "Brevo offline transport checks passed. No live email, database access or environment changes.\n";
