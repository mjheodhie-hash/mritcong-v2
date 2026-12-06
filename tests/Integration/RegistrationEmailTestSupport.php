<?php
namespace Tests\Integration;

trait RegistrationEmailTestSupport
{
    protected function verifyRegistrationEmail(string $kind,string $email): void
    {
        $changes=['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY','mail.default'=>'smtp','mail.mailers'=>['smtp'=>['transport'=>'array','host'=>'smtp.example.invalid','username'=>'sender@example.invalid','password'=>'TEST ONLY']]];
        $old=[];foreach($changes as $key=>$value)$old[$key]=config($key);
        config($changes);
        try {
            $base='/register/'.$kind.'/email';
            $this->get('/register/'.$kind)->assertRedirect($base);
            $this->get($base)->assertOk()->assertSee('Verify your email address');
            $this->postJson($base.'/request',['email'=>$email,'email_confirmation'=>'wrong@example.invalid'])->assertUnprocessable();
            $this->postJson($base.'/request',['email'=>$email,'email_confirmation'=>$email])->assertRedirect($base);
            $job=\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\SendRegistrationVerification::class)->last();
            self::assertNotNull($job);
            $this->postJson($base.'/verify',['code'=>$job->code==='000000'?'111111':'000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
            $this->postJson($base.'/verify',['code'=>$job->code])->assertRedirect('/register/'.$kind);
            $this->assertDatabaseHas('registration_email_verifications',['ticket_key'=>$job->ticketKey,'email'=>$email,'kind'=>$kind,'code_hash'=>null]);
            $this->postJson($base.'/verify',['code'=>$job->code])->assertUnprocessable();
        } finally { config($old); }
    }

}
