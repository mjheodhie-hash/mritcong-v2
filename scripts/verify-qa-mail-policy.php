<?php
// Offline policy and transport boundary checks, without booting Laravel or using a database.
require __DIR__.'/../vendor/autoload.php';
use App\Services\QaMailPolicy;
use App\Mail\BrevoTransport;
use Illuminate\Http\Client\Factory;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mailer\Exception\TransportException;
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$settings = ['enabled'=>true,'edition_slug'=>'qa-december','recipients'=>'one@example.invalid, TWO@example.invalid','not_before'=>'2035-01-01T00:00:00Z'];
$policy = new QaMailPolicy($settings);
$edition = (object) ['id'=>42,'slug'=>'qa-december','status'=>'published','is_current'=>true];
$message = (object) ['congress_edition_id'=>42,'kind'=>'registration_approved','recipient_email'=>'two@example.invalid','created_at'=>'2035-01-01 00:00:00+00'];
check($policy->valid() && $policy->allowsMessage($message,$edition), 'Eligible message rejected.');
foreach (['enabled'=>false,'edition_slug'=>'real-congress','recipients'=>'','not_before'=>'2035-02-31T00:00:00Z'] as $key=>$value) {
    $invalid = new QaMailPolicy(array_replace($settings,[$key=>$value]));
    check(!$invalid->valid() && !$invalid->allowsMessage($message,$edition), 'Invalid configuration allowed: '.$key);
}
foreach (['one@example.invalid,*@example.invalid','one@example.invalid,ONE@example.invalid','one@example.invalid,'] as $list) {
    check(!(new QaMailPolicy(array_replace($settings,['recipients'=>$list])))->valid(), 'Invalid allowlist accepted.');
}
foreach (['recipient_email'=>'outsider@example.invalid','created_at'=>'2034-12-31 23:59:59+00','kind'=>'email_verification','congress_edition_id'=>43] as $key=>$value) {
    check(!$policy->allowsMessage((object) array_replace((array)$message,[$key=>$value]),$edition), 'Out-of-scope message allowed: '.$key);
}
foreach (['slug'=>'qa-other','status'=>'archived','is_current'=>false] as $key=>$value) {
    check(!$policy->allowsMessage($message,(object)array_replace((array)$edition,[$key=>$value])), 'Wrong edition allowed: '.$key);
}
check($policy->allowsRegistrationVerification($edition,'two@example.invalid','2035-01-01 00:00:00+00'),'Valid pre-registration verification rejected.');
check(!$policy->allowsRegistrationVerification($edition,'outsider@example.invalid','2035-01-01 00:00:00+00'),'Unauthorized pre-registration address accepted.');
check(!$policy->allowsRegistrationVerification($edition,'two@example.invalid','2034-12-31 23:59:59+00'),'Old verification accepted.');
check(!$policy->allowsRegistrationVerification((object)array_replace((array)$edition,['is_current'=>false]),'two@example.invalid','2035-01-01 00:00:00+00'),'Noncurrent verification accepted.');
echo "PASS: strict opt-in, edition, address and creation-time scope\n";
$http = new Factory; $http->preventStrayRequests();
$http->fake(['https://api.brevo.com/v3/smtp/email'=>Factory::response(['messageId'=>'<fake@example.invalid>'],201)]);
$transport = new BrevoTransport($http,'TEST ONLY','sender@example.invalid',fn($recipient)=>$policy->allowsRecipient($recipient));
$make = fn($to)=>(new Email)->from('sender@example.invalid')->to($to)->subject('TEST ONLY')->text('TEST ONLY');
try { $transport->send($make('outsider@example.invalid')); throw new RuntimeException('Unauthorized address accepted.'); } catch (TransportException) {}
check(count($http->recorded())===0,'Blocked email made a provider request.');
$transport->send($make('two@example.invalid'));
check(count($http->recorded())===1 && $http->recorded()[0][0]->data()['to'][0]['email']==='two@example.invalid','Approved recipient was rewritten or not sent.');
echo "PASS: provider boundary blocks unauthorized email and never rewrites recipients\n";
$liveSettings = ['enabled'=>false,'live_enabled'=>true,'live_edition_slug'=>'9th-mimaropa-regional-it-congress','live_not_before'=>'2035-01-02T00:00:00Z'];
$live = new QaMailPolicy($liveSettings);
$official = (object) ['id'=>44,'slug'=>'9th-mimaropa-regional-it-congress','status'=>'published','is_current'=>true];
$new = (object) ['congress_edition_id'=>44,'kind'=>'registration_approved','recipient_email'=>'new@example.invalid','created_at'=>'2035-01-02 00:00:01+00'];
check($live->valid() && $live->allowsMessage($new,$official), 'New official message rejected.');
check($live->allowsRegistrationVerification($official,'new@example.invalid','2035-01-02 00:00:01+00'),'New official verification blocked.');
check(!$live->allowsRegistrationVerification($official,'new@example.invalid','2035-01-01 23:59:59+00'),'Old verification accepted.');
check(!$live->allowsMessage($message,$edition) && !$live->allowsEdition($edition),'QA records accepted in live mode.');
foreach (['enabled'=>true,'live_enabled'=>false,'live_edition_slug'=>'qa-december','live_not_before'=>'2035-02-31T00:00:00Z','creation_edition_number'=>'90'] as $key=>$value) {
    check(!(new QaMailPolicy(array_replace($liveSettings,[$key=>$value])))->valid(), 'Invalid live configuration accepted: '.$key);
}
foreach (['recipient_email'=>'*@example.invalid','created_at'=>'2035-01-01 23:59:59+00','congress_edition_id'=>42,'kind'=>'unknown'] as $key=>$value) {
    check(!$live->allowsMessage((object)array_replace((array)$new,[$key=>$value]),$official), 'Out-of-scope live message allowed: '.$key);
}
check(!$live->allowsEdition((object)array_replace((array)$official,['status'=>'archived'])),'Archived official edition accepted.');
echo "PASS: separate official edition, valid recipient, opt-in and cutoff scope\n";
echo "Hosted QA mail policy offline checks passed. No database, secrets or live email used.\n";
