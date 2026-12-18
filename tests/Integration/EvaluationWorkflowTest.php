<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\IndividualRegistration;
use App\Services\PersonnelPrivacy;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class EvaluationWorkflowTest extends IntegrationTestCase
{
    use DatabaseTransactions;
    private int $admin;
    private int $edition;
    private int $setting;
    private int $institution;
    private int $method;
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(\Carbon\Carbon::parse('2035-01-10 10:00:00','Asia/Manila'));
        Storage::fake('local');

        self::assertSame('array', config('mail.default'));

        self::assertInstanceOf(
            \Illuminate\Mail\Transport\ArrayTransport::class,
            Mail::mailer('array')->getSymfonyTransport()
        );

        Queue::fake();
        $now=now();
        $this->admin=DB::table('users')->insertGetId(['name'=>'TEST ONLY admin','email'=>'individual-admin@example.invalid',
            'password'=>Hash::make('Integration-only!42'),'email_verified_at'=>$now,'account_type'=>'super_admin','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
        $this->edition=DB::table('congress_editions')->insertGetId(['edition_number'=>501,'year'=>$now->year,'title'=>'TEST ONLY congress',
            'slug'=>'test-only-individual','congress_date'=>\Carbon\CarbonImmutable::now('Asia/Manila')->addDay()->toDateString(),
            'capacity'=>1,'status'=>'published','is_current'=>true,'published_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
        $this->setting=DB::table('edition_settings')->insertGetId(['congress_edition_id'=>$this->edition,'version'=>1,'status'=>'published',
            'created_by'=>$this->admin,'published_by'=>$this->admin,'published_at'=>$now,'public_individual_enabled'=>true,
            'individual_opens_at'=>$now->subHour(),'individual_closes_at'=>$now->addHours(3),'regular_fee_centavos'=>50000,
            'registration_terms'=>'TEST ONLY terms','no_refund_policy'=>'TEST ONLY refund policy','created_at'=>$now,'updated_at'=>$now]);
        foreach (['personnel','participant'] as $audience) {
            $content='TEST ONLY privacy notice for '.$audience;
            DB::table('privacy_policies')->insert(['audience'=>$audience,'version'=>1,'title'=>'TEST ONLY notice',
                'content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$this->admin,
                'published_by'=>$this->admin,'published_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
        }
        $this->institution=DB::table('institutions')->insertGetId(['name'=>'TEST ONLY institution','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
        DB::table('edition_institutions')->insert(['edition_setting_id'=>$this->setting,'institution_id'=>$this->institution,
            'is_eligible'=>true,'created_at'=>$now,'updated_at'=>$now]);
        $this->method=DB::table('edition_payment_methods')->insertGetId(['edition_setting_id'=>$this->setting,'method_type'=>'bank_transfer',
            'provider_name'=>'TEST ONLY provider','account_name'=>'TEST ONLY account','account_number'=>'0000000000',
            'instructions'=>'TEST ONLY instructions','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    }

    private function details(array $extra=[]): array
    {
        return array_replace(['full_name'=>'TEST ONLY José Dela Cruz','email'=>'individual-test@example.invalid','contact_number'=>'09170000000',
            'institution_id'=>$this->institution,'institution_address'=>'TEST ONLY Calapan City','role'=>'student','role_detail'=>'TEST ONLY course','education_level'=>'undergraduate','program'=>'BS Information Technology','year_level'=>'1st Year','payment_method_id'=>$this->method,
            'payment_reference'=>'TESTONLY001','payment_amount'=>'500.00'],$extra);
    }

    private function receipt(): UploadedFile
    {
        return UploadedFile::fake()->image('test-only.png',128,128);
    }

    private function submit(): object
    {
        $service=app(IndividualRegistration::class);
        $config=$service->configuration();
        self::assertNotNull($config);
        $ticket=$service->ticket($config);$r=$service->submit($this->details(),$ticket,$this->receipt());
        $p=DB::table('participants')->where('registration_id',$r->id)->sole();
        self::assertFalse(\App\Services\CertificateDeliveryAddress::registeredEmailVerified($p));
        // This fixture represents an individual who verified before registration; public gate is tested separately.
        DB::table('registration_email_verifications')->insert(['ticket_key'=>$r->public_id,'congress_edition_id'=>$r->congress_edition_id,'kind'=>'individual','revision'=>$ticket['revision'],'email'=>$r->contact_email,'request_id'=>(string)\Illuminate\Support\Str::uuid(),'sender_name'=>'TEST ONLY','requests'=>1,'requested_at'=>now()->subMinute(),'expires_at'=>now()->addMinutes(9),'verified_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        self::assertTrue(\App\Services\CertificateDeliveryAddress::registeredEmailVerified($p));
        return $r;
    }

    private function adminBrowser(?int $actorId=null): void
    {
        $user=User::findOrFail($actorId??$this->admin);
        $privacy=app(PersonnelPrivacy::class);
        self::assertTrue($privacy->record($user->id,$privacy->ticket($privacy->current())));
        $guard=$this->app['auth']->guard('web');
        $guard->forgetUser();
        $session=$this->app['session']->driver();
        $session->invalidate();
        $session->regenerateToken();
        $this->actingAs($user,'web');
        $session->put($guard->getName(),$user->id);
        if ($user->account_type === \App\Enums\AccountType::Committee) {
            $session->put(\App\Services\PersonnelManagement::SESSION_GENERATION,(int)$user->session_generation);
        }
        $session->save();
        $this->withCookie($session->getName(),$session->getId())->withCredentials();
    }

    private function assertParticipantReportFacts(int $participant, int $present, int $evaluated, int $issued): void
    {
        $base=\App\Services\ReportingFacts::approved($this->edition)->where('p.id',$participant);
        $facts=\App\Services\ReportingFacts::counts($base)->first();
        self::assertSame([1,$present,$evaluated,$issued],[(int)$facts->approved,(int)$facts->present,(int)$facts->evaluated,(int)$facts->issued]);
    }

    public function test_matrix_configuration_is_versioned_and_rejects_duplicate_rows(): void
    {
        $this->adminBrowser();
        $url='/admin/congress-editions/'.$this->edition.'/evaluation/publish';
        $data=['title'=>'TEST ONLY grid','questions'=>[['prompt'=>'TEST ONLY experience','type'=>'matrix','matrix_rows'=>['Venue','Speakers'],'scale_labels'=>['Poor','Good','Excellent'],'section_title'=>'TEST ONLY program','help_text'=>'Rate each statement.']],'expected_version'=>0,'confirmed'=>true];
        $bad=$data;$bad['questions'][0]['matrix_rows']=['Venue',' Venue '];
        $this->postJson($url,$bad)->assertUnprocessable();
        $this->assertDatabaseCount('evaluation_versions',0);
        $this->postJson($url,$data)->assertRedirect();
        $question=DB::table('evaluation_questions')->sole();
        self::assertSame('scale',$question->question_type);
        $config=json_decode($question->configuration,true,512,JSON_THROW_ON_ERROR);
        self::assertSame(['Venue','Speakers'],$config['matrix_rows']);
        self::assertSame(['Poor','Good','Excellent'],$config['labels']);
        self::assertSame('TEST ONLY program',$config['section_title']);
        self::assertSame('Rate each statement.',$config['help_text']);
    }

    public function test_typed_evaluation_configuration_rejects_invalid_bounds_and_preserves_formats(): void
    {
        $this->adminBrowser();
        $url='/admin/congress-editions/'.$this->edition.'/evaluation/publish';
        $questions=[['prompt'=>'TEST ONLY number','type'=>'short_text','answer_format'=>'number','min_value'=>'0','max_value'=>'10.5'],['prompt'=>'TEST ONLY date','type'=>'short_text','answer_format'=>'date','min_value'=>'2028-01-01','max_value'=>'2028-12-31'],['prompt'=>'TEST ONLY email','type'=>'short_text','answer_format'=>'email','required'=>false]];
        $data=['title'=>'TEST ONLY typed questions','questions'=>$questions,'expected_version'=>0,'confirmed'=>true];
        $bad=$data;$bad['questions'][0]['min_value']='11';$this->postJson($url,$bad)->assertUnprocessable();
        $bad=$data;$bad['questions'][1]['min_value']='2028-02-30';$this->postJson($url,$bad)->assertUnprocessable();
        $this->assertDatabaseCount('evaluation_versions',0);
        $this->postJson($url,$data)->assertRedirect();
        $stored=DB::table('evaluation_questions')->orderBy('sort_order')->get();
        self::assertCount(3,$stored);
        self::assertSame('10.5',json_decode($stored[0]->configuration,true)['max_value']);
        self::assertSame('date',json_decode($stored[1]->configuration,true)['answer_format']);
        self::assertSame('email',json_decode($stored[2]->configuration,true)['answer_format']);
        self::assertFalse((bool)$stored[2]->is_required);
    }

    public function test_registration_rejection_queues_only_a_scoped_notice(): void
    {
        $r=$this->submit();$claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        DB::table('congress_editions')->where('id',$this->edition)->update(['slug'=>'qa-rejection']);
        $http=new \Illuminate\Http\Client\Factory;
        $http->preventStrayRequests();$http->fake(['https://api.brevo.com/v3/smtp/email'=>\Illuminate\Http\Client\Factory::response(['messageId'=>'<qa-rejection@example.invalid>'],201)]);
        app()->instance(\Illuminate\Http\Client\Factory::class,$http);
        config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY',
            'mail.default'=>'array','mail.mailers'=>['array'=>['transport'=>'array'],'brevo'=>['transport'=>'brevo','key'=>'TEST ONLY']],
            'mail.qa'=>['enabled'=>true,'edition_slug'=>'qa-rejection','recipients'=>$r->contact_email,'not_before'=>now()->utc()->subMinute()->format('Y-m-d\TH:i:s\Z')]]);
        Mail::purge('brevo');$this->adminBrowser();
        $this->postJson('/admin/system-customization',['kind'=>'registration_rejected','scope'=>'global','base_version'=>0,'subject'=>'Decision {{registration_reference}}','body'=>'TEST ONLY additional notice','sender'=>'TEST ONLY host','email_color'=>'#032902'])->assertRedirect();
        DB::table('edition_settings')->where('id',$this->setting)->update(['approval_email_enabled'=>true]);
        $this->postJson('/manage/registrations/'.$r->id.'/review',['claim_id'=>$claim->id,'decision'=>'rejected','reason'=>'TEST ONLY private review note'])->assertRedirect();
        $mail=DB::table('email_messages')->sole();
        self::assertSame('registration_rejected',$mail->kind);self::assertSame($r->contact_email,$mail->recipient_email);
        $this->assertDatabaseCount('qr_credentials',0);$this->assertDatabaseCount('payment_transactions',0);
        $deferred=(new \App\Jobs\SendCongressDelivery($mail->id))->withFakeQueueInteractions();
        $deferred->handle(app(\App\Services\CongressDelivery::class),new \App\Services\BrevoDeliveryDelay(static fn()=>false));
        $deferred->assertReleased(900);
        $this->assertDatabaseHas('email_messages',['id'=>$mail->id,'status'=>'pending','attempt_count'=>0,'last_error_code'=>'brevo_budget_deferred']);
        self::assertSame($mail->payload_ciphertext,DB::table('email_messages')->where('id',$mail->id)->value('payload_ciphertext'));
        $this->assertDatabaseCount('email_delivery_attempts',0);
        self::assertCount(0,$http->recorded());
        $job=new \App\Jobs\SendCongressDelivery($mail->id);$job->handle(app(\App\Services\CongressDelivery::class));$job->handle(app(\App\Services\CongressDelivery::class));
        self::assertCount(1,$http->recorded());$payload=$http->recorded()[0][0]->data();
        self::assertSame($r->contact_email,$payload['to'][0]['email']);self::assertStringContainsString($r->reference_code,$payload['textContent']);
        self::assertSame('Decision '.$r->reference_code,$payload['subject']);self::assertStringContainsString('TEST ONLY additional notice',$payload['textContent']);self::assertNotNull($mail->email_template_version_id);
        self::assertStringNotContainsString('private review note',$payload['textContent']);self::assertArrayNotHasKey('attachment',$payload);
        $this->assertDatabaseHas('email_messages',['id'=>$mail->id,'status'=>'accepted','payload_ciphertext'=>null]);
    }

    public function test_attendee_confirmation_retry_is_scoped_and_never_duplicates_accepted_delivery(): void
    {
        $r=$this->submit();$claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $member=DB::table('participants')->where('registration_id',$r->id)->sole();
        $url='/manage/attendees/'.$member->id.'/ticket-email';
        $data=['reason'=>'TEST ONLY confirmed delivery request','confirmed'=>true];
        $this->postJson($url,$data)->assertUnauthorized();
        $this->adminBrowser();
        $this->postJson('/manage/registrations/'.$r->id.'/review',['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY verified',
            'verified_reference'=>'TESTONLY001','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true])->assertRedirect();
        $this->postJson($url,$data)->assertForbidden();
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY reviewer','email'=>'retry-reviewer@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->adminBrowser($committee);
        $this->postJson($url,$data)->assertStatus(409);
        config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY',
            'mail.default'=>'smtp','mail.mailers'=>['smtp'=>['transport'=>'array','host'=>'smtp.example.invalid','username'=>'sender@example.invalid','password'=>'TEST ONLY']]]);
        Mail::purge('smtp');$transport=Mail::mailer('smtp')->getSymfonyTransport();
        self::assertInstanceOf(\Illuminate\Mail\Transport\ArrayTransport::class,$transport);
        DB::table('edition_settings')->where('id',$this->setting)->update(['approval_email_enabled'=>true]);
        $this->postJson($url,array_replace($data,['confirmed'=>false]))->assertUnprocessable();
        $this->postJson($url,$data+['email'=>'outsider@example.invalid'])->assertRedirect();
        $first=DB::table('email_messages')->where('kind','registration_approved')->sole();
        self::assertSame($member->email,$first->recipient_email);
        $this->postJson($url,$data)->assertStatus(409);
        DB::table('edition_settings')->where('id',$this->setting)->update(['approval_email_enabled'=>false]);
        (new \App\Jobs\SendCongressDelivery($first->id))->handle(app(\App\Services\CongressDelivery::class));
        $this->assertDatabaseHas('email_messages',['id'=>$first->id,'status'=>'cancelled']);
        DB::table('edition_settings')->where('id',$this->setting)->update(['approval_email_enabled'=>true]);
        $this->postJson($url,$data)->assertStatus(429);
        $this->travel(2)->minutes();
        $this->postJson($url,$data)->assertRedirect();
        $retry=DB::table('email_messages')->where('resend_of_id',$first->id)->sole();
        self::assertSame($first->qr_credential_id,$retry->qr_credential_id);
        self::assertSame($member->email,$retry->recipient_email);
        $job=new \App\Jobs\SendCongressDelivery($retry->id);
        $job->handle(app(\App\Services\CongressDelivery::class));$job->handle(app(\App\Services\CongressDelivery::class));
        self::assertCount(1,$transport->messages());
        $this->assertDatabaseHas('email_messages',['id'=>$retry->id,'status'=>'accepted']);
        $this->get('/manage/attendee-status?list_status=confirmation_accepted')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1)->where('rows.data.0.ticket_email_status','accepted'));
        $this->postJson($url,$data)->assertStatus(409);
        $this->assertDatabaseCount('qr_credentials',1);
        $this->assertDatabaseHas('audit_logs',['action'=>'participant.ticket_email_requested','actor_user_id'=>$committee]);
    }

    public static function deliveryModes(): array
    {
        return ['in-memory SMTP' => [false], 'restricted Brevo QA' => [true], 'verified alternate email in restricted Brevo QA' => [true,true]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('deliveryModes')]
    public function test_evaluation_access_submission_and_report_are_scoped(bool $qa, bool $alternate=false): void
    {
        if ($qa) DB::table('congress_editions')->where('id', $this->edition)->update(['slug'=>'qa-integration-delivery']);
        $r=$this->submit();
        $claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $this->adminBrowser();
        self::assertFalse(app(\App\Services\CongressDelivery::class)->ready());
        self::assertSame('array',config('mail.default'));
        config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY']);
        if ($qa) {
            $http = new \Illuminate\Http\Client\Factory;
            $http->preventStrayRequests();
            $http->fake(['https://api.brevo.com/v3/smtp/email'=>\Illuminate\Http\Client\Factory::response(['messageId'=>'<qa-test@example.invalid>'],201)]);
            app()->instance(\Illuminate\Http\Client\Factory::class,$http);
            config(['mail.default'=>'array','mail.mailers'=>['array'=>['transport'=>'array'],'brevo'=>['transport'=>'brevo','key'=>'TEST ONLY']],
                'mail.qa'=>['enabled'=>true,'edition_slug'=>'qa-integration-delivery','recipients'=>$r->contact_email,'not_before'=>now()->utc()->subMinute()->format('Y-m-d\\TH:i:s\\Z')]]);
            Mail::purge('brevo');
            $count = fn()=>count($http->recorded());
        } else {
            config(['mail.default'=>'smtp','mail.mailers'=>['smtp'=>['transport'=>'array','host'=>'smtp.example.invalid','username'=>'sender@example.invalid','password'=>'TEST ONLY']]]);
            Mail::purge('smtp');
            $transport=Mail::mailer('smtp')->getSymfonyTransport();
            self::assertInstanceOf(\Illuminate\Mail\Transport\ArrayTransport::class,$transport);
            $count = fn()=>$transport->messages()->count();
        }
        self::assertTrue(app(\App\Services\CongressDelivery::class)->ready());
        $body=$qa?\App\Services\EmailTemplateContent::encode('registration_approved','TEST ONLY approval subject',\App\Services\PolicyContent::PREFIX.json_encode([['tag'=>'strong','children'=>['TEST ONLY extra instructions']]]),'TEST ONLY custom sender','#032902','TEST ONLY heading','TEST ONLY footer'):'TEST ONLY extra instructions';
        $templateId=DB::table('email_template_versions')->insertGetId(['template_key'=>'registration_approved','version'=>1,'subject_template'=>'TEST ONLY approval subject','body_template'=>$body,'status'=>'published','created_by'=>$this->admin,'published_by'=>$this->admin,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_settings')->where('id',$this->setting)->update(['approval_email_enabled'=>true]);
        $this->postJson('/manage/registrations/'.$r->id.'/review',['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY verified',
            'verified_reference'=>'TESTONLY001','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true])->assertRedirect();
        $q=DB::table('qr_credentials')->where('registration_id',$r->id)->sole();
        $ticketMail=DB::table('email_messages')->where('kind','registration_approved')->sole();
        self::assertSame($r->contact_email,$ticketMail->recipient_email);
        self::assertSame($templateId,(int)$ticketMail->email_template_version_id);
        DB::table('email_template_versions')->where('id',$templateId)->update(['status'=>'retired','retired_at'=>now()]);
        $job=new \App\Jobs\SendCongressDelivery($ticketMail->id);config(['mritcong-delivery.enabled'=>false]);$job->handle(app(\App\Services\CongressDelivery::class));$this->assertDatabaseHas('email_messages',['id'=>$ticketMail->id,'status'=>'pending']);self::assertSame(0,$count());config(['mritcong-delivery.enabled'=>true]);
        if ($qa) {
            config(['mail.qa.recipients'=>'outsider@example.invalid']);
            $job->handle(app(\App\Services\CongressDelivery::class));
            $this->assertDatabaseHas('email_messages',['id'=>$ticketMail->id,'status'=>'pending']);
            self::assertSame(0,$count());
            config(['mail.qa.recipients'=>$r->contact_email]);
        }
        $job->handle(app(\App\Services\CongressDelivery::class));$job->handle(app(\App\Services\CongressDelivery::class));
        $this->assertDatabaseHas('email_messages',['id'=>$ticketMail->id,'status'=>'accepted','payload_ciphertext'=>null]);
        self::assertSame(1,$count());
        if ($qa) {
            $payload=$http->recorded()[0][0]->data();
            self::assertSame($r->contact_email,$payload['to'][0]['email']);
            self::assertSame($r->reference_code.'.png',$payload['attachment'][0]['name']);
            self::assertStringStartsWith("\x89PNG\r\n\x1a\n",base64_decode($payload['attachment'][0]['content'],true));
            self::assertSame('TEST ONLY custom sender',$payload['sender']['name']);
            self::assertStringContainsString('<strong>TEST ONLY extra instructions</strong>',$payload['htmlContent']);
            self::assertStringContainsString('max-width:600px',$payload['htmlContent']);
            $subject=$payload['subject'];$text=$payload['textContent'];
        } else {
            $message=$transport->messages()->first()->getOriginalMessage();self::assertSame('image/png',$message->getAttachments()[0]->getMediaType().'/'.$message->getAttachments()[0]->getMediaSubtype());
            $subject=$message->getSubject();$text=$message->getTextBody();
        }
        self::assertSame('TEST ONLY approval subject',$subject);
        self::assertStringContainsString('TEST ONLY extra instructions',$text);
        self::assertStringContainsString('Do not post it publicly',$text);
        $approvalAccess=DB::table('participant_access_credentials')->where('id',$ticketMail->participant_access_credential_id)->sole();
        $approvalCode=\Illuminate\Support\Facades\Crypt::decryptString($approvalAccess->token_ciphertext);
        self::assertSame(hash('sha256',$approvalCode),$approvalAccess->token_hash);
        self::assertNotSame($approvalCode,$approvalAccess->token_ciphertext);
        self::assertStringContainsString('https://mritcong.example.com/evaluation',$text);
        self::assertStringNotContainsString($approvalCode,$text);
        self::assertStringContainsString('requires recorded attendance',$text);
        $this->get('/evaluation/open')->assertRedirect('/evaluation');

        $token=\Illuminate\Support\Facades\Crypt::decryptString($q->token_ciphertext);
        self::assertSame(hash('sha256',$token),$q->token_hash);
        self::assertNotSame($token,$q->token_ciphertext);
        $data=['token'=>$token,'source'=>'keyboard_scanner','request_id'=>(string)\Illuminate\Support\Str::uuid()];
        $url='/manage/attendance/scan';
        $this->postJson($url,$data)->assertForbidden();
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY committee','email'=>'scan-test@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'competition_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->adminBrowser($committee);
        $this->postJson($url,$data)->assertForbidden();
        $this->get('/manage/attendee-status')->assertForbidden();
        DB::table('edition_memberships')->where('user_id',$committee)->update(['is_active'=>false,'deactivated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->adminBrowser($committee);
        $this->postJson($url,$data)->assertOk()->assertJsonPath('result','blocked');
        $this->get('/manage/attendee-status?list_status=attendance_pending')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1)->where('summary.present',0));
        $this->travel(1)->days();

        $this->adminBrowser($committee);
        $data['request_id']=(string)\Illuminate\Support\Str::uuid();
        $first=$this->postJson($url,$data)->assertOk()->assertJsonPath('result','success')->json();
        $this->postJson($url,$data)->assertOk()->assertJsonPath('result','success')->assertJsonPath('time',$first['time']);
        $data['request_id']=(string)\Illuminate\Support\Str::uuid();
        $this->postJson($url,$data)->assertOk()->assertJsonPath('result','already_scanned')->assertJsonPath('time',$first['time']);
        $this->assertDatabaseCount('attendance_records',1);
        $data['request_id']=(string)\Illuminate\Support\Str::uuid();$data['token']=str_repeat('a',64);
        $this->postJson($url,$data)->assertOk()->assertJsonPath('result','invalid');
        $this->assertDatabaseCount('attendance_records',1);

        $p=DB::table('participants')->where('registration_id',$r->id)->sole();
        $this->assertParticipantReportFacts($p->id,1,0,0);
        $this->postJson('/manage/evaluation/publish',[])->assertForbidden();
        $this->adminBrowser();
        $this->get('/manage/attendance?list_search='.urlencode($r->reference_code).'&list_status=keyboard_scanner&list_sort=asc')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1)->where('rows.data.0.reference_code',$r->reference_code));
        $this->get('/manage/evaluation?list_status=not_submitted&list_sort=desc')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1));
        $this->get('/manage/evaluation?list_status=submitted')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',0));
        $this->get('/manage/evaluation')->assertOk()->assertInertia(fn($page)=>$page->where('shareUrl','https://mritcong.example.com/evaluation'));
        $qrResponse=$this->get('/manage/evaluation/share-qr')->assertOk()->assertHeader('Content-Type','image/png');
        self::assertSame("\x89PNG\r\n\x1a\n",substr($qrResponse->getContent(),0,8));
        $originalDeadline=DB::table('edition_settings')->where('id',$this->setting)->value('evaluation_closes_at');
        $deadline=now()->addHour();
        DB::table('edition_settings')->where('id',$this->setting)->update(['evaluation_closes_at'=>$deadline]);
        $this->get('/manage/evaluation')->assertOk()->assertInertia(fn($page)=>$page->where('evaluationClosesAt',$deadline->setTimezone('Asia/Manila')->toIso8601String()));
        DB::table('edition_settings')->where('id',$this->setting)->update(['evaluation_closes_at'=>$originalDeadline]);
        $this->get('/manage/attendee-status?list_status=evaluation_pending&kind=individual')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1)->where('rows.data.0.id',$p->id)->where('summary.present',1));
        $this->get('/manage/attendee-status?kind=bulk')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',0));
        $this->get('/manage/attendee-status?list_status=invalid')->assertUnprocessable();
        $this->postJson('/manage/evaluation/publish',['title'=>'TEST ONLY evaluation','instructions'=>'TEST ONLY instructions','questions'=>[['prompt'=>'TEST ONLY rating','type'=>'scale','scale_labels'=>['Strongly disagree','Disagree','Neutral','Agree','Strongly agree']],['prompt'=>'TEST ONLY single','type'=>'single_choice','options'=>['Yes','No']],['prompt'=>'TEST ONLY multiple','type'=>'multiple_choice','options'=>['Learning','Networking'],'min_choices'=>2,'max_choices'=>2],['prompt'=>'TEST ONLY short','type'=>'short_text','min_length'=>3,'max_length'=>20],['prompt'=>'TEST ONLY feedback','type'=>'long_text'],['prompt'=>'TEST ONLY optional note','type'=>'short_text','required'=>false],['prompt'=>'TEST ONLY bulk-only feedback','type'=>'long_text','audience'=>'bulk'],['prompt'=>'TEST ONLY competition-only feedback','type'=>'long_text','audience'=>'competition'],['prompt'=>'TEST ONLY numeric response','type'=>'short_text','answer_format'=>'number','min_value'=>'1','max_value'=>'10'],['prompt'=>'TEST ONLY date response','type'=>'short_text','answer_format'=>'date'],['prompt'=>'TEST ONLY email response','type'=>'short_text','answer_format'=>'email'],['prompt'=>'TEST ONLY grid','type'=>'matrix','matrix_rows'=>['Venue','Speakers'],'scale_labels'=>['Poor','Good','Excellent'],'section_title'=>'TEST ONLY program']],'expected_version'=>0,'confirmed'=>true])->assertRedirect();
        $version=DB::table('evaluation_versions')->where('congress_edition_id',$this->edition)->sole();
        $questions=DB::table('evaluation_questions')->where('evaluation_version_id',$version->id)->orderBy('sort_order')->get();$question=$questions[0];
        if ($qa) {
            $image=UploadedFile::fake()->image('artwork.jpg',1600,900);
            $pdf=\App\Services\CertificatePdf::render(file_get_contents($image->getRealPath()),'TEST ONLY artwork','TEST-ARTWORK',str_repeat('a',64));
            $this->post('/manage/certificates/preview-artwork',['artwork'=>UploadedFile::fake()->createWithContent('artwork.pdf',$pdf)])->assertOk()->assertHeader('Content-Type','image/jpeg');
            $this->post('/manage/certificates/publish',['title'=>'TEST ONLY certificate','artwork'=>UploadedFile::fake()->createWithContent('artwork.pdf',$pdf),'expected_version'=>0,'confirmed'=>true,'name_center_x'=>360,'name_baseline_y'=>210,'name_max_width'=>500,'name_font_size'=>32,'name_color'=>'#123456'])->assertRedirect();
            DB::table('edition_settings')->where('id',$this->setting)->update(['certificate_generation_enabled'=>true,'certificate_delivery_enabled'=>true]);
            $this->assertDatabaseCount('certificates',0);
        }
        $this->postJson('/manage/evaluation/'.$p->id.'/access',['confirmed'=>true,'reason'=>'TEST ONLY identity verified'])->assertStatus(410);
        $this->postJson('/evaluation/access',['code'=>$approvalCode])->assertForbidden();
        $answers=['final_agreement'=>true,'preferred_certificate_name'=>'TEST ONLY José D. Cruz','version_id'=>$version->id,'answers'=>[$question->id=>'5',$questions[1]->id=>'Yes',$questions[2]->id=>['Learning','Networking'],$questions[3]->id=>'Student',$questions[4]->id=>'Helpful session',$questions[8]->id=>'5.5',$questions[9]->id=>'2028-02-29',$questions[10]->id=>'student@example.invalid',$questions[11]->id=>['2','3']]];
        $this->postJson('/evaluation/submit',$answers)->assertForbidden();
        $this->get('/evaluation')->assertOk()->assertSee('TEST ONLY privacy notice for participant')->assertSee('aria-label="I agree to the Terms and Privacy Notice"',false)->assertDontSee('name="final_agreement"',false)->assertDontSee('@endif',false)->assertDontSee('@if($authorized)',false)->assertDontSee('Sign out of evaluation');
        $this->postJson('/evaluation/email/request',['email'=>$p->email,'privacy'=>true,'privacy_policy_id'=>999999])->assertUnprocessable()->assertJsonValidationErrors('privacy');
        $this->postJson('/evaluation/email/request',['email'=>$p->email,'privacy'=>true,'privacy_policy_id'=>\App\Services\EvaluationEmailAccess::policy(app(\App\Services\IndividualAttendance::class)->current())->id])->assertRedirect('/evaluation');
        $job=Queue::pushed(\App\Jobs\SendRegistrationVerification::class)->last();self::assertNotNull($job);
        $this->postJson('/evaluation/email/verify',['code'=>$job->code==='000000'?'111111':'000000'])->assertUnprocessable();
        $this->postJson('/evaluation/email/verify',['code'=>$job->code])->assertRedirect('/evaluation');
        $this->assertDatabaseHas('audit_logs',['action'=>'evaluation.privacy_acknowledged','subject_type'=>'participant','subject_id'=>(string)$p->id,'actor_type'=>'public']);
        $session=$this->app['session']->driver();
        $this->withCookie($session->getName(),$session->getId());
        $this->postJson('/evaluation/submit',$answers)->assertForbidden();
        DB::table('edition_settings')->where('id',$this->setting)->update(['evaluation_enabled'=>true,'evaluation_opens_at'=>now()->subHour(),'evaluation_closes_at'=>now()->addHour()]);
        $this->get('/evaluation')->assertOk()->assertSee('TEST ONLY rating')->assertSee('aria-label="I confirm that my responses are ready for submission and acknowledge the Terms and Privacy Notice"',false)->assertDontSee('aria-label="I agree to the Terms and Privacy Notice"',false)->assertSee('TEST ONLY optional note')->assertSee('TEST ONLY grid')->assertSee('TEST ONLY program')->assertDontSee('TEST ONLY bulk-only feedback')->assertDontSee('TEST ONLY competition-only feedback')->assertSee('Sign out of evaluation')->assertDontSee('@endif',false)->assertDontSee('@if($authorized)',false);
        $this->travel(61)->seconds();
        $bad=$answers;$bad['answers'][$question->id]='6';$this->postJson('/evaluation/submit',$bad)->assertUnprocessable();
        $bad=$answers;$bad['answers'][$questions[1]->id]='Not listed';$this->postJson('/evaluation/submit',$bad)->assertUnprocessable();
        $bad=$answers;$bad['answers'][$questions[2]->id]=['Learning','Learning'];$this->postJson('/evaluation/submit',$bad)->assertUnprocessable();
        $bad=$answers;$bad['answers'][$questions[2]->id]=['Learning'];$this->postJson('/evaluation/submit',$bad)->assertUnprocessable();
        $bad=$answers;$bad['answers'][$questions[3]->id]='A';$this->postJson('/evaluation/submit',$bad)->assertUnprocessable();
        $bad=$answers;$bad['answers'][$questions[11]->id]=['2'];$this->postJson('/evaluation/submit',$bad)->assertUnprocessable();
        // Explicitly test the ten-submission limit, independent of unrelated routes.
        $bad=$answers;$bad['answers'][$questions[2]->id]=['Not listed'];for($i=0;$i<4;$i++)$this->postJson('/evaluation/submit',$bad)->assertUnprocessable();$this->postJson('/evaluation/submit',$bad)->assertStatus(429);
        $this->assertDatabaseCount('evaluation_submissions',0);
        $this->travel(61)->seconds();
        $this->postJson('/evaluation/submit',$bad)->assertUnprocessable();
        $this->assertDatabaseCount('evaluation_submissions',0);
        $this->postJson('/evaluation/submit',array_replace($answers,['final_agreement'=>false]))->assertUnprocessable()->assertJsonValidationErrors('final_agreement');
        $missing=$answers;unset($missing['answers'][$question->id]);$this->postJson('/evaluation/submit',$missing)->assertUnprocessable();
        $wrongAudience=$answers;$wrongAudience['answers'][$questions[6]->id]='TEST ONLY forged answer';$this->postJson('/evaluation/submit',$wrongAudience)->assertUnprocessable();
        $this->postJson('/evaluation/submit',array_replace($answers,['preferred_certificate_name'=>'<script>']))->assertUnprocessable()->assertJsonValidationErrors('preferred_certificate_name');
        $destination=$alternate?'certificate-test@example.invalid':$p->email;
        if($alternate){
            // Unlisted alternate addresses must not make a provider request.
            $answers['certificate_delivery_email']=$destination;$answers['certificate_delivery_email_confirmation']=$destination;
        }
        $this->postJson('/evaluation/submit',$answers)->assertRedirect('/evaluation');
        $this->assertDatabaseCount('evaluation_submissions',1);
        $this->assertDatabaseCount('evaluation_answers',9);
        self::assertSame([2,3],json_decode(DB::table('evaluation_answers')->where('evaluation_question_id',$questions[11]->id)->value('answer'),true,512,JSON_THROW_ON_ERROR));
        $this->assertDatabaseHas('evaluation_submissions',['participant_id'=>$p->id,'preferred_certificate_name'=>'TEST ONLY José D. Cruz']);
        $this->assertDatabaseHas('participants',['id'=>$p->id,'full_name'=>$p->full_name]);
        if ($qa) {
            $this->assertDatabaseCount('certificates',1);
            $this->assertDatabaseHas('certificates',['participant_id'=>$p->id,'status'=>'issued','requested_by'=>null]);
            $this->assertDatabaseHas('audit_logs',['action'=>'certificate.issued','actor_type'=>'system','actor_user_id'=>null]);
            $this->assertDatabaseCount('email_messages',$alternate?1:2);
            if($alternate){
                $this->assertDatabaseCount('certificates',1);
                $this->assertDatabaseMissing('email_messages',['kind'=>'certificate_issued']);
                $this->assertDatabaseHas('evaluation_submissions',['participant_id'=>$p->id,'certificate_delivery_email'=>$destination,'certificate_delivery_verified_at'=>null]);
                $this->assertDatabaseHas('participants',['id'=>$p->id,'email'=>$p->email]);
                $this->assertDatabaseMissing('email_messages',['kind'=>'email_verification']);
                $this->post('/evaluation/delivery/request')->assertRedirect('/evaluation');
                $this->assertDatabaseCount('email_messages',1);
                $wrongCode=str_repeat('a',32);
                $sub=DB::table('evaluation_submissions')->where('participant_id',$p->id)->sole();
                DB::table('evaluation_submissions')->where('id',$sub->id)->update(['certificate_delivery_token_hash'=>hash('sha256',$wrongCode),'certificate_delivery_expires_at'=>now()->addMinutes(30)]);
                $destination='corrected-certificate@example.invalid';
                $this->postJson('/evaluation/delivery/correct',['certificate_delivery_email'=>$destination,'certificate_delivery_email_confirmation'=>'different@example.invalid'])->assertUnprocessable();
                $this->post('/evaluation/delivery/correct',['certificate_delivery_email'=>$destination,'certificate_delivery_email_confirmation'=>$destination])->assertRedirect('/evaluation');
                $this->assertDatabaseHas('evaluation_submissions',['id'=>$sub->id,'certificate_delivery_email'=>$destination,'certificate_delivery_token_hash'=>null,'certificate_delivery_expires_at'=>null,'preferred_certificate_name'=>'TEST ONLY José D. Cruz']);
                $this->assertDatabaseHas('audit_logs',['action'=>'evaluation.delivery_email_corrected','actor_type'=>'public','subject_id'=>(string)$sub->id]);
                $this->assertDatabaseCount('evaluation_answers',9);
                $this->post('/evaluation/delivery/verify',['verification_code'=>$wrongCode])->assertRedirect('/evaluation');
                $this->assertDatabaseMissing('email_messages',['kind'=>'certificate_issued']);
                config(['mail.qa.recipients'=>$r->contact_email.','.$destination]);
                $this->post('/evaluation/delivery/request')->assertRedirect('/evaluation');
                $verify=DB::table('email_messages')->where('kind','email_verification')->sole();
                self::assertSame($destination,$verify->recipient_email);
                $secret=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($verify->payload_ciphertext),true)['code'];
                $this->post('/evaluation/delivery/request')->assertRedirect('/evaluation');
                $this->assertDatabaseCount('email_messages',2);
                (new \App\Jobs\SendCongressDelivery($verify->id))->handle(app(\App\Services\CongressDelivery::class));
                self::assertSame(2,$count());
                $verificationPayload=$http->recorded()[1][0]->data();
                self::assertSame($destination,$verificationPayload['to'][0]['email']);
                self::assertStringContainsString($secret,$verificationPayload['textContent']);
                self::assertArrayNotHasKey('attachment',$verificationPayload);
                $this->post('/evaluation/delivery/verify',['verification_code'=>str_repeat('0',32)])->assertRedirect('/evaluation');
                $this->assertDatabaseMissing('email_messages',['kind'=>'certificate_issued']);
                $this->post('/evaluation/delivery/verify',['verification_code'=>$secret])->assertRedirect('/evaluation');
                $this->post('/evaluation/delivery/verify',['verification_code'=>$secret])->assertRedirect('/evaluation');
                $this->assertDatabaseHas('evaluation_submissions',['participant_id'=>$p->id,'certificate_delivery_email'=>$destination,'certificate_delivery_token_hash'=>null,'certificate_delivery_expires_at'=>null]);
                self::assertNotNull(DB::table('evaluation_submissions')->where('participant_id',$p->id)->value('certificate_delivery_verified_at'));
                $this->postJson('/evaluation/delivery/correct',['certificate_delivery_email'=>'another@example.invalid','certificate_delivery_email_confirmation'=>'another@example.invalid'])->assertStatus(409);
                $this->assertDatabaseCount('email_messages',3);
                $this->assertDatabaseHas('email_messages',['kind'=>'certificate_issued','recipient_email'=>$destination,'status'=>'pending']);
            }

        } else $this->assertDatabaseCount('certificates',0);
        $this->assertParticipantReportFacts($p->id,1,1,$qa?1:0);
        $this->postJson('/evaluation/submit',$answers)->assertStatus(409);
        $this->get('/evaluation')->assertOk()->assertSee('Your evaluation has been recorded')->assertDontSee('@endif',false)->assertDontSee('@if($authorized)',false);
        $response=$this->get('/manage/reports/csv?status=approved')->assertOk();
        $reportCsv=$response->streamedContent();
        self::assertStringContainsString($r->reference_code,$reportCsv);
        $lines=preg_split('/\r\n|\n|\r/',trim($reportCsv));
        self::assertCount(2,$lines);
        $row=array_combine(str_getcsv($lines[0],',','"',''),str_getcsv($lines[1],',','"',''));
        $attendeeCode=DB::table('attendee_identities')->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version)->sole()->attendee_code;
        self::assertSame($attendeeCode,$row['Attendee ID']);
        self::assertSame($r->reference_code,$row['Reference']);
        self::assertSame($p->fee_class,$row['Fee class']);
        self::assertSame(number_format($p->slot_fee_centavos/100,2,'.',''),$row['Slot fee (PHP)']);
        $filtered=$this->get('/manage/reports/csv?evaluation=completed&fee_class='.$p->fee_class.'&fee='.rawurlencode($row['Slot fee (PHP)']))->assertOk()->streamedContent();
        self::assertStringContainsString($r->reference_code,$filtered);
        self::assertStringNotContainsString($r->reference_code,$this->get('/manage/reports/csv?evaluation=not_completed')->assertOk()->streamedContent());
        self::assertArrayHasKey('Certificate issued (Manila)',$row);
        $this->get('/manage/reports/csv?fee=invalid')->assertStatus(422);
        $schoolCsv=$this->get('/manage/reports/csv?view=schools')->assertOk()->streamedContent();
        $schoolLines=preg_split('/\r\n|\n|\r/',trim($schoolCsv));
        self::assertCount(2,$schoolLines);
        $schoolRow=array_combine(str_getcsv($schoolLines[0],',','"',''),str_getcsv($schoolLines[1],',','"',''));
        self::assertSame('100.00',$schoolRow['Turnout (%)']);
        $response=$this->get('/manage/reports/csv?status=rejected')->assertOk();
        self::assertStringNotContainsString($r->reference_code,$response->streamedContent());
        $this->get('/manage/reports/print?status=approved')->assertOk()->assertSee($r->reference_code)->assertSee('Generated (Manila)')->assertSee($attendeeCode)->assertSee($p->fee_class)->assertSee($row['Slot fee (PHP)']);
        $this->get('/manage/reports/print?status=rejected')->assertOk()->assertDontSee($r->reference_code);
        $this->get('/manage/reports/print?view=schools')->assertOk()->assertSee('Institution summary');
        foreach (['approved','rejected'] as $status) {
            $book=$this->get('/manage/reports/xlsx?status='.$status)->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->getContent();
            $temp=tempnam(sys_get_temp_dir(),'mrit-test-report-');
            self::assertIsString($temp);
            $zip=new \ZipArchive;
            try {
                file_put_contents($temp,$book);
                self::assertTrue($zip->open($temp));
                $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
                self::assertIsString($sheet);
                $document=new \DOMDocument; self::assertTrue($document->loadXML($sheet, LIBXML_NONET));
                if ($status==='approved') {
                    self::assertStringContainsString($r->reference_code,$sheet);
                    self::assertStringContainsString($attendeeCode,$sheet);
                    self::assertStringContainsString('<c r="K2" t="n"><v>'.($p->slot_fee_centavos/100).'</v></c>',$sheet);
                }
                else self::assertStringNotContainsString($r->reference_code,$sheet);
                self::assertStringContainsString('Filter: status',$zip->getFromName('xl/worksheets/sheet2.xml'));
                $zip->close();
            } finally { unlink($temp); }
        }
        $unsafe=\App\Services\ReportWorkbook::sheet([['=1+1','<name> & José',500]]);
        self::assertStringContainsString('t="inlineStr"',$unsafe);
        self::assertStringContainsString('=1+1',$unsafe);
        self::assertStringNotContainsString('<f>',$unsafe);
        self::assertStringContainsString('&lt;name&gt; &amp; José',$unsafe);
        self::assertStringContainsString('<v>500</v>',$unsafe);
        if (!$qa) $this->postJson('/manage/certificates/'.$p->id.'/issue',['confirmed'=>true,'reason'=>'TEST ONLY issue'])->assertStatus(409);
        $this->adminBrowser();
        if (!$qa) {
            $this->post('/manage/certificates/preview-artwork',['artwork'=>UploadedFile::fake()->image('artwork.png',1600,900)])->assertOk()->assertHeader('Content-Type','image/jpeg');
            $this->post('/manage/certificates/preview-artwork',['artwork'=>UploadedFile::fake()->image('artwork.png',800,800)])->assertStatus(422);
            $this->post('/manage/certificates/publish',['title'=>'TEST ONLY certificate','artwork'=>UploadedFile::fake()->image('artwork.jpg',1600,900),'expected_version'=>0,'confirmed'=>true,'name_center_x'=>360,'name_baseline_y'=>210,'name_max_width'=>500,'name_font_size'=>32,'name_color'=>'#123456'])->assertRedirect();
            DB::table('edition_settings')->where('id',$this->setting)->update(['certificate_generation_enabled'=>true,'certificate_delivery_enabled'=>true]);
        }
        $submissionId=DB::table('evaluation_submissions')->where('participant_id',$p->id)->value('id');
        $selection=['participant_id'=>(int)$p->id,'occupant_version'=>(int)$p->occupant_version,'submission_id'=>(int)$submissionId];
        $batch=['edition_id'=>$this->edition,'confirmed'=>true,'reason'=>'TEST ONLY batch','attendees'=>[$selection]];
        $this->postJson('/manage/certificates/issue-selected',array_replace($batch,['edition_id'=>$this->edition+1]))->assertStatus(409);
        $this->postJson('/manage/certificates/issue-selected',array_replace($batch,['attendees'=>[$selection,$selection]]))->assertUnprocessable();
        $stale=array_replace($selection,['occupant_version'=>$selection['occupant_version']+1]);
        $this->postJson('/manage/certificates/issue-selected',array_replace($batch,['attendees'=>[$stale]]))->assertOk()->assertJsonPath('results.0.status','not_completed');
        $this->postJson('/manage/certificates/'.$p->id.'/issue',['confirmed'=>true,'reason'=>'TEST ONLY stale','edition_id'=>$this->edition,'occupant_version'=>$stale['occupant_version'],'submission_id'=>$submissionId])->assertStatus(409);
        $this->assertDatabaseCount('certificates',$qa?1:0);
        $missing=array_replace($selection,['participant_id'=>$selection['participant_id']+1000000]);
        $this->postJson('/manage/certificates/issue-selected',array_replace($batch,['attendees'=>[$selection,$missing]]))->assertOk()->assertJsonPath('results.0.status','ready')->assertJsonPath('results.1.status','not_completed');
        $this->postJson('/manage/certificates/issue-selected',$batch)->assertOk()->assertJsonPath('results.0.status','ready');
        $this->postJson('/manage/certificates/'.$p->id.'/issue',['confirmed'=>true,'reason'=>'TEST ONLY issue'])->assertRedirect();
        $this->postJson('/manage/certificates/'.$p->id.'/issue',['confirmed'=>true,'reason'=>'TEST ONLY repeated'])->assertRedirect();
        $this->assertDatabaseCount('certificates',1);
        $cert=DB::table('certificates')->sole();self::assertSame('issued',$cert->status);self::assertSame('TEST ONLY José D. Cruz',$cert->recipient_name);
        $this->assertParticipantReportFacts($p->id,1,1,1);
        $this->get('/manage/certificates?list_search='.urlencode('José').'&list_status=issued&list_sort=desc')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1)->where('rows.data.0.certificate_id',$cert->id));
        $pdf=$this->get('/manage/certificates/'.$cert->id.'/download')->assertOk()->getContent();self::assertStringStartsWith('%PDF-1.4',$pdf);self::assertSame($cert->file_sha256,hash('sha256',$pdf));
        self::assertSame(360,json_decode($cert->render_snapshot,true)['name_center_x']);
        self::assertStringContainsString('<'.bin2hex(iconv('UTF-8','Windows-1252','TEST ONLY José D. Cruz')).'>',$pdf);
        self::assertStringContainsString(' 210 Tm ',$pdf);
        self::assertStringContainsString('0.07059 0.20392 0.33725 rg',$pdf);
        try { \App\Services\CertificatePdf::layout(['name_center_x'=>50,'name_max_width'=>680]);self::fail('Out-of-bounds name area accepted.'); } catch (\InvalidArgumentException $ex) { self::assertStringContainsString('inside the artwork',$ex->getMessage()); }
        $certificateMail=DB::table('email_messages')->where('kind','certificate_issued')->sole();
        self::assertSame($destination,$certificateMail->recipient_email);self::assertSame($cert->recipient_name,$certificateMail->recipient_name);
        $job=new \App\Jobs\SendCongressDelivery($certificateMail->id);$job->handle(app(\App\Services\CongressDelivery::class));$job->handle(app(\App\Services\CongressDelivery::class));
        self::assertSame($alternate?3:2,$count());
        if ($qa) {
            $payload=$http->recorded()[$alternate?2:1][0]->data();
            self::assertSame($destination,$payload['to'][0]['email']);
            self::assertSame($cert->reference_code.'.pdf',$payload['attachment'][0]['name']);
            self::assertSame($pdf,base64_decode($payload['attachment'][0]['content'],true));
            self::assertSame($alternate?3:2,DB::table('email_delivery_attempts')->where('provider','brevo')->where('status','accepted')->count());
        } else {
            $message=$transport->messages()->last()->getOriginalMessage();self::assertSame('application/pdf',$message->getAttachments()[0]->getMediaType().'/'.$message->getAttachments()[0]->getMediaSubtype());
        }
        $this->assertDatabaseHas('email_messages',['id'=>$certificateMail->id,'status'=>'accepted','payload_ciphertext'=>null]);
        $this->assertDatabaseCount('email_delivery_attempts',$alternate?3:2);
        $this->postJson('/manage/certificates/'.$cert->id.'/resend',['reason'=>'TEST ONLY duplicate','confirmed'=>true])->assertStatus(409);
        $export=$this->get('/manage/attendee-status/export?list_status=certificate_issued')->assertOk()->streamedContent();
        self::assertStringContainsString($r->reference_code,$export);
        // Authorized registry exports now include the registered contact email.
        // A different certificate-delivery address remains private.
        $csvLines = preg_split('/\r\n|\n|\r/', trim($export));
        self::assertCount(2, $csvLines);
        $headers = str_getcsv($csvLines[0], ',', '"', '');
        $values = str_getcsv($csvLines[1], ',', '"', '');
        self::assertCount(count($headers), $values);
        $record = array_combine($headers, $values);
        self::assertSame($p->email, $record['Email']);
        self::assertSame($p->contact_number, $record['Mobile number']);
        self::assertSame($r->reference_code, $record['Reference']);
        if ($alternate) {
            self::assertNotSame($p->email, $destination);
            self::assertStringNotContainsString($destination, $export);
            self::assertStringNotContainsString('certificate-test@example.invalid', $export);
        }
        $empty=$this->get('/manage/attendee-status/export?list_search=not-found')->assertOk()->streamedContent();self::assertStringNotContainsString($r->reference_code,$empty);
        if($alternate){
            // A definite failed delivery can be explicitly retried; a fresh row records its ancestry.
            DB::table('email_messages')->where('id',$certificateMail->id)->update(['status'=>'bounced','bounced_at'=>now()]);
            $this->travel(61)->seconds();
            $this->postJson('/manage/certificates/'.$cert->id.'/resend',['reason'=>'TEST ONLY confirmed bounce','confirmed'=>true])->assertRedirect();
            $retry=DB::table('email_messages')->where('resend_of_id',$certificateMail->id)->sole();
            self::assertSame($destination,$retry->recipient_email);
            $this->postJson('/manage/certificates/'.$cert->id.'/resend',['reason'=>'TEST ONLY duplicate','confirmed'=>true])->assertStatus(409);
            (new \App\Jobs\SendCongressDelivery($retry->id))->handle(app(\App\Services\CongressDelivery::class));
            $this->assertDatabaseHas('email_messages',['id'=>$retry->id,'status'=>'accepted']);
        }

        $verification=\Illuminate\Support\Facades\Crypt::decryptString($cert->verification_token_ciphertext);
        $this->post('/certificate/verify',['code'=>$verification])->assertOk()->assertSee('Valid certificate')->assertDontSee($cert->recipient_name);
        $this->get('/certificate/download')->assertForbidden();
        $this->get('/manage/attendee-status?list_status=certificate_issued')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1)->where('rows.data.0.email_status','accepted')->where('rows.data.0.pdf_requested_at',null));
        $this->postJson('/evaluation/email/request',['email'=>$p->email,'privacy'=>true,'privacy_policy_id'=>\App\Services\EvaluationEmailAccess::policy(app(\App\Services\IndividualAttendance::class)->current())->id])->assertRedirect('/evaluation');
        $job=Queue::pushed(\App\Jobs\SendRegistrationVerification::class)->last();self::assertNotNull($job);
        $this->postJson('/evaluation/email/verify',['code'=>$job->code==='000000'?'111111':'000000'])->assertUnprocessable();
        $this->postJson('/evaluation/email/verify',['code'=>$job->code])->assertRedirect('/evaluation');
        $session=$this->app['session']->driver();
        $this->withCookie($session->getName(),$session->getId());
        $this->get('/certificate/download')->assertOk();
        $this->get('/certificate/download')->assertOk();
        self::assertSame(1,DB::table('audit_logs')->where('action','certificate.personal_pdf_requested')->where('subject_id',(string)$cert->id)->count());
        $this->adminBrowser();
        $this->get('/manage/attendee-status?list_status=pdf_requested')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1)->where('summary.pdf_requested',1));
        // Date editing must not rewrite issued files, attendance, evaluations or email evidence.
        if (!$qa && !$alternate) {
            $this->travel(61)->seconds(); // retain the real shared administrative route throttle
            $tables=['attendance_records','evaluation_submissions','certificates','email_messages','qr_credentials'];
            $snapshot=fn()=>collect($tables)->mapWithKeys(fn($table)=>[$table=>DB::table($table)->where('congress_edition_id',$this->edition)->orderBy('id')->get()->toJson()])->all();
            $before=$snapshot();
            $oldDate=DB::table('congress_editions')->where('id',$this->edition)->value('congress_date');
            $newDate=\Carbon\CarbonImmutable::now('Asia/Manila')->addDay()->toDateString();
            $editDate=function(string $date) {
                $props=$this->get('/admin/congress-editions',['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props.editions');
                $this->patchJson('/admin/congress-editions/'.$this->edition.'/details',[
                    'revision'=>collect($props)->firstWhere('id',$this->edition)['revision'],
                    'confirmed'=>true,'theme'=>'TEST ONLY theme','venue'=>'TEST ONLY venue','congress_date'=>$date,
                ])->assertRedirect('/admin/congress-editions');
                $this->assertDatabaseHas('congress_editions',['id'=>$this->edition,'congress_date'=>$date]);
            };
            $editDate($newDate);
            self::assertSame($before,$snapshot());
            $this->assertParticipantReportFacts($p->id,1,1,1);
            $this->post('/certificate/verify',['code'=>$verification])->assertOk()->assertSee('Valid certificate');
            self::assertSame($pdf,$this->get('/manage/certificates/'.$cert->id.'/download')->assertOk()->getContent());
            // Restore the original fixture day before exercising its later attendance corrections.
            $editDate($oldDate);
            self::assertSame($before,$snapshot());
            $this->travel(61)->seconds();
        }
        $this->postJson('/manage/certificates/'.$cert->id.'/revoke',['password'=>'Integration-only!42','confirmed'=>true,'reason'=>'TEST ONLY revocation'])->assertRedirect();
        $this->post('/certificate/verify',['code'=>$verification])->assertOk()->assertSee('Not verified');
        $this->get('/manage/certificates/'.$cert->id.'/download')->assertNotFound();
        $this->assertParticipantReportFacts($p->id,1,1,0);
        $this->get('/manage/attendee-status?list_status=certificate_issued')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',0));
        $this->get('/manage/attendee-status?list_status=certificate_pending')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1)->where('rows.data.0.id',$p->id));
        self::assertStringNotContainsString($r->reference_code,$this->get('/manage/reports/csv?certificate=issued')->assertOk()->streamedContent());
        self::assertStringContainsString($r->reference_code,$this->get('/manage/reports/csv?certificate=not_issued')->assertOk()->streamedContent());
        $this->adminBrowser($committee);
        $attendance=DB::table('attendance_records')->where('participant_id',$p->id)->sole();
        $this->postJson('/manage/attendance/manual',['participant_id'=>$p->id,'version'=>$p->occupant_version,'attendance_id'=>$attendance->id,'request_id'=>(string)\Illuminate\Support\Str::uuid(),'reason'=>'TEST ONLY requested correction','confirmed'=>true])->assertStatus(409);
        $this->assertDatabaseHas('attendance_records',['id'=>$attendance->id,'voided_at'=>null]);

    }

}
