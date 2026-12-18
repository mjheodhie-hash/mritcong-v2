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

final class IndividualRegistrationTest extends IntegrationTestCase
{
    use DatabaseTransactions, RegistrationEmailTestSupport;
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
        Mail::fake();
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
        return array_replace(['final_agreement'=>true,'full_name'=>'TEST ONLY José Dela Cruz','email'=>'individual-test@example.invalid','contact_number'=>'09170000000',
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
        return $service->submit($this->details(),$service->ticket($config),$this->receipt());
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
            $session->put(
                \App\Services\PersonnelManagement::SESSION_GENERATION,
                (int) $user->session_generation
            );
        }

        $session->save();
        $this->withCookie($session->getName(),$session->getId())->withCredentials();
    }

    public function test_unified_registration_policy_replaces_legacy_without_rewriting_history(): void
    {
        $service=app(IndividualRegistration::class);
        $old=$service->configuration();
        self::assertNotNull($old);
        $ticket=$service->ticket($old);
        $this->adminBrowser();
        $url='/admin/registration-privacy';
        $text=str_repeat('TEST ONLY unified registration policy content. ',4);
        $content=\App\Services\PolicyContent::PREFIX.json_encode([['tag'=>'p','children'=>[['tag'=>'strong','children'=>[$text]]]]],JSON_THROW_ON_ERROR);
        $payload=['audience'=>'registration','base_version'=>1,'content'=>$content];
        $this->postJson($url,array_replace($payload,['content'=>\App\Services\PolicyContent::PREFIX.json_encode([['tag'=>'script','children'=>[$text]]])]))->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->postJson($url,$payload)->assertRedirect();
        $new=$service->configuration();
        self::assertNotNull($new);
        self::assertSame('Registration Privacy Policy',$new['privacy']->title);
        self::assertNotSame($old['privacy']->id,$new['privacy']->id);
        self::assertSame($new['privacy']->id,app(\App\Services\RegistrationPrivacy::class)->resolve($this->edition,'representative')->id);
        self::assertFalse($service->validTicket($ticket,$new));
        $this->assertDatabaseHas('privacy_policies',['id'=>$old['privacy']->id,'status'=>'retired','content_hash'=>$old['privacy']->content_hash]);
        $this->postJson($url,$payload)->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->assertDatabaseCount('registrations',0);
        $this->assertDatabaseHas('audit_logs',['action'=>'privacy.published','actor_user_id'=>$this->admin]);
    }

    public function test_public_and_personnel_notices_are_published_independently(): void
    {
        $service=app(IndividualRegistration::class);
        $old=$service->configuration();
        $ticket=$service->ticket($old);
        $this->adminBrowser();
        $personnel=app(PersonnelPrivacy::class);
        $oldPersonnel=$personnel->current();
        self::assertTrue($personnel->acknowledged($this->admin,$oldPersonnel));
        $url='/admin/registration-privacy';
        $content=str_repeat('TEST ONLY public participant privacy. ',4);
        $this->postJson($url,['audience'=>'unified','base_version'=>1,'content'=>$content])->assertUnprocessable()->assertJsonValidationErrors('audience');
        $this->postJson($url,['audience'=>'registration','base_version'=>1,'content'=>$content])->assertRedirect();
        $new=$service->configuration();
        self::assertSame($oldPersonnel->id,$personnel->current()->id);
        self::assertTrue($personnel->acknowledged($this->admin,$personnel->current()));
        self::assertSame($new['privacy']->id,app(\App\Services\RegistrationPrivacy::class)->resolve($this->edition,'representative')->id);
        self::assertFalse($service->validTicket($ticket,$new));
        $private=str_repeat('TEST ONLY separate personnel privacy. ',4);
        $this->postJson($url,['audience'=>'personnel','base_version'=>1,'content'=>$private])->assertRedirect(route('personnel.privacy.show'));
        $policy=$personnel->current();
        self::assertNotSame($oldPersonnel->id,$policy->id);
        self::assertSame($new['privacy']->id,$service->configuration()['privacy']->id);
        self::assertFalse($personnel->acknowledged($this->admin,$policy));
        $this->assertDatabaseHas('privacy_acknowledgments',['privacy_policy_id'=>$oldPersonnel->id,'user_id'=>$this->admin]);
        $this->assertDatabaseHas('privacy_policies',['id'=>$oldPersonnel->id,'status'=>'retired']);
        $this->postJson(route('personnel.privacy.store'),['acknowledge'=>true,'policy_id'=>$policy->id,'policy_hash'=>$policy->content_hash])->assertRedirect();
        self::assertTrue($personnel->acknowledged($this->admin,$policy));
    }

    public function test_public_tracking_verifies_email_and_never_exposes_another_record(): void
    {
        $r=$this->submit();
        $base='/track-registration';
        $email=$this->details()['email'];
        config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY','mail.default'=>'smtp','mail.mailers'=>['smtp'=>['transport'=>'array','host'=>'smtp.example.invalid','username'=>'sender@example.invalid','password'=>'TEST ONLY']]]);
        $policy=app(\App\Services\RegistrationPrivacy::class)->resolve($this->edition,'participant');
        $revision=hash('sha256',implode('|',['tracking',$this->edition,$policy->id,$policy->content_hash]));
        $this->get($base)->assertOk()->assertDontSee('Registered email address');
        $this->postJson($base.'/payment',['claim_id'=>1])->assertForbidden();
        $this->postJson($base.'/request',['reference'=>$r->reference_code,'email'=>$email])->assertStatus(409);
        $this->postJson($base.'/acknowledge',['revision'=>$revision,'privacy'=>true])->assertRedirect($base);
        $session=$this->app['session']->driver();$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $this->postJson($base.'/request',['reference'=>$r->reference_code,'email'=>$email])->assertRedirect($base);
        $job=Queue::pushed(\App\Jobs\SendRegistrationVerification::class)->last();self::assertNotNull($job);
        $this->assertDatabaseHas('registration_email_verifications',['ticket_key'=>$job->ticketKey,'kind'=>'tracking','tracking_policy_id'=>$policy->id,'verified_at'=>null]);
        $this->get($base)->assertOk()->assertDontSee('Registration status')->assertDontSee($r->contact_name);
        $this->postJson($base.'/request',['reference'=>'ATT-IND-999999','email'=>$email])->assertUnprocessable();
        $this->postJson($base.'/verify',['code'=>$job->code==='000000'?'111111':'000000'])->assertUnprocessable();
        $this->postJson('/register/individual/email/verify',['code'=>$job->code])->assertStatus(409);
        $this->postJson($base.'/verify',['code'=>$job->code])->assertRedirect($base);
        $this->withCookie($session->getName(),$session->getId())->withCredentials();
        $response=$this->get($base)->assertOk()->assertSee('Registration status')->assertSee('pending')->assertDontSee($r->contact_name)->assertDontSee($email);
        self::assertStringContainsString('no-store',(string)$response->baseResponse->headers->get('Cache-Control'));
        $claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $original=DB::table('registration_files')->where('id',$claim->receipt_file_id)->sole();
        $response->assertDontSee('Update payment receipt');
        DB::table('registrations')->where('id',$r->id)->update(['status'=>'on_hold','reviewed_by'=>$this->admin,'reviewed_at'=>now(),'review_reason'=>'TEST ONLY incorrect receipt']);
        DB::table('payment_claims')->where('id',$claim->id)->update(['status'=>'on_hold','reviewed_by'=>$this->admin,'reviewed_at'=>now(),'review_reason'=>'TEST ONLY incorrect receipt']);
        $this->get($base)->assertOk()->assertDontSee('Update payment receipt');
        $this->post($base.'/payment',['claim_id'=>$claim->id,'payment_reference'=>'TESTDISABLED001','receipt'=>$this->receipt()])->assertStatus(409);
        DB::table('edition_settings')->where('id',$this->setting)->update(['payment_resubmission_enabled'=>true]);
        $this->get($base)->assertOk()->assertSee('Update payment receipt');
        $this->post($base.'/payment',['claim_id'=>$claim->id,'payment_reference'=>'TESTCORRECTED001','receipt'=>$this->receipt()])->assertRedirect($base);
        $new=DB::table('payment_claims')->where('previous_claim_id',$claim->id)->sole();
        self::assertSame('pending',$new->status);
        self::assertSame('TESTCORRECTED001',$new->normalized_reference);
        self::assertSame((int)$claim->submitted_amount_centavos,(int)$new->submitted_amount_centavos);
        $this->assertDatabaseHas('payment_claims',['id'=>$claim->id,'status'=>'superseded','review_reason'=>'TEST ONLY incorrect receipt']);
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'status'=>'pending']);
        $this->assertDatabaseCount('payment_allocations',0);
        $this->assertDatabaseCount('payment_transactions',0);
        Storage::disk('local')->assertExists($original->storage_path);
        $replacement=DB::table('registration_files')->where('id',$new->receipt_file_id)->sole();
        Storage::disk('local')->assertExists($replacement->storage_path);
        self::assertNotSame($original->storage_path,$replacement->storage_path);
        $this->assertDatabaseHas('audit_logs',['action'=>'payment.receipt_resubmitted','subject_id'=>(string)$r->id]);
        $this->get($base)->assertOk()->assertDontSee('Update payment receipt');
        $this->post($base.'/payment',['claim_id'=>$claim->id,'payment_reference'=>'TESTSTALE001','receipt'=>$this->receipt()])->assertStatus(409);
        $this->assertDatabaseCount('payment_claims',2);

        $this->postJson($base.'/verify',['code'=>$job->code])->assertUnprocessable();
        $this->travel(11)->minutes();
        $this->get($base)->assertOk()->assertDontSee('Registration status');
        $this->postJson($base.'/restart')->assertRedirect($base);
        $this->postJson($base.'/acknowledge',['revision'=>$revision,'privacy'=>true])->assertRedirect($base);
        $this->postJson($base.'/request',['reference'=>$r->reference_code,'email'=>'unrelated-tracker@example.invalid'])->assertRedirect($base);
        $other=Queue::pushed(\App\Jobs\SendRegistrationVerification::class)->last();self::assertNotSame($job->ticketKey,$other->ticketKey);
        $this->postJson($base.'/verify',['code'=>$other->code])->assertRedirect($base);
        $this->withCookie($session->getName(),$session->getId())->withCredentials();
        $this->get($base)->assertOk()->assertSee('No matching record')->assertDontSee('Registration status')->assertDontSee($r->contact_name);
        $this->post($base.'/payment',['claim_id'=>$new->id,'payment_reference'=>'TESTOTHER001','receipt'=>$this->receipt()])->assertStatus(409);
        $this->assertDatabaseCount('payment_claims',2);
        $this->postJson($base.'/restart')->assertRedirect($base);
        $this->get($base)->assertOk()->assertDontSee('No matching record');
    }

    public function test_policy_gate_blocks_unacknowledged_submission_and_stale_agreements(): void
    {
        $service=app(IndividualRegistration::class);
        $config=$service->configuration();
        self::assertNotNull($config);
        $this->postJson('/register/individual',$this->details())->assertUnprocessable()->assertJsonValidationErrors('registration');
        $this->postJson('/register/individual/acknowledge',['revision'=>$config['revision'],'privacy'=>true,'terms'=>false,'refund'=>true])
            ->assertUnprocessable()->assertJsonValidationErrors('terms');
        $this->postJson('/register/individual/acknowledge',['revision'=>str_repeat('a',64),'privacy'=>true,'terms'=>true,'refund'=>true])
            ->assertUnprocessable()->assertJsonValidationErrors('revision');
        self::assertSame(0,DB::table('registrations')->count());
        DB::table('congress_editions')->where('id',$this->edition)->update(['status'=>'archived','is_current'=>false,'archived_at'=>now()]);
        self::assertNull($service->configuration());
    }

    public function test_malformed_ticket_does_not_cause_server_error_or_create_registration(): void
    {
        $c=app(IndividualRegistration::class)->configuration();
        $this->postJson('/register/individual/acknowledge',['revision'=>$c['revision'],'privacy'=>true,'terms'=>true,'refund'=>true])->assertRedirect();
        $session=$this->app['session']->driver();
        $this->withCookie($session->getName(),$session->getId())->withCredentials();
        $this->postJson('/register/individual',$this->details(['ticket_key'=>['invalid']]))->assertUnprocessable()->assertJsonValidationErrors('registration');
        $this->assertDatabaseCount('registrations',0);
        Queue::assertNothingPushed();
    }

    public function test_email_challenge_rechecks_public_deadline_inside_transaction(): void
    {
        $c=app(IndividualRegistration::class)->configuration();
        $ticket=app(IndividualRegistration::class)->ticket($c)+['edition'=>$this->edition];
        $edition=DB::table('congress_editions')->where('id',$this->edition)->first();
        $email=$this->details()['email'];
        config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY','mail.default'=>'smtp','mail.mailers'=>['smtp'=>['transport'=>'array','host'=>'smtp.example.invalid','username'=>'sender@example.invalid','password'=>'TEST ONLY']]]);
        $service=app(\App\Services\RegistrationEmailVerification::class);
        $service->request($ticket,$edition,'individual',$email);
        $job=Queue::pushed(\App\Jobs\SendRegistrationVerification::class)->last();
        self::assertNotNull($job);
        DB::table('edition_settings')->where('id',$this->setting)->update(['individual_closes_at'=>now()]);
        self::assertFalse($service->verify($ticket,$edition,'individual',$job->code));
        $this->assertDatabaseHas('registration_email_verifications',['ticket_key'=>$ticket['key'],'verified_at'=>null,'attempts'=>0]);
        $stale=app(IndividualRegistration::class)->ticket($c)+['edition'=>$this->edition];
        try { $service->request($stale,$edition,'individual','another@example.invalid'); self::fail('Closed registration accepted an OTP request.'); }
        catch (ValidationException $ex) { self::assertArrayHasKey('email',$ex->errors()); }
        Queue::assertPushed(\App\Jobs\SendRegistrationVerification::class,1);
        $this->assertDatabaseCount('registration_email_verifications',1);
        $this->assertDatabaseCount('registrations',0);
    }

    public function test_registration_email_code_expiry_attempt_limits_and_qa_scope(): void
    {
        $base='/register/individual/email';$email=$this->details()['email'];
        DB::table('congress_editions')->where('id',$this->edition)->update(['slug'=>'qa-registration-verification']);
        config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY','mail.default'=>'array','mail.mailers'=>['array'=>['transport'=>'array'],'brevo'=>['transport'=>'brevo','key'=>'TEST ONLY']], 'mail.qa'=>['enabled'=>true,'edition_slug'=>'qa-registration-verification','recipients'=>$email,'not_before'=>now()->utc()->subMinute()->format('Y-m-d\TH:i:s\Z')]]);
        $this->postJson($base.'/request',['email'=>$email,'email_confirmation'=>$email])->assertStatus(409);
        $c=app(IndividualRegistration::class)->configuration();
        $this->postJson('/register/individual/acknowledge',['revision'=>$c['revision'],'privacy'=>true,'terms'=>true,'refund'=>true])->assertRedirect();
        $session=$this->app['session']->driver();$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $this->postJson($base.'/request',['email'=>'outsider@example.invalid','email_confirmation'=>'outsider@example.invalid'])->assertUnprocessable();
        Queue::assertNothingPushed();
        $this->postJson($base.'/request',['email'=>$email,'email_confirmation'=>$email])->assertRedirect($base);
        $job=Queue::pushed(\App\Jobs\SendRegistrationVerification::class)->last();self::assertSame(\App\Services\QaMailPolicy::QUEUE,$job->queue);
        $this->postJson($base.'/request',['email'=>$email,'email_confirmation'=>$email])->assertUnprocessable();
        $wrong=$job->code==='000000'?'111111':'000000';
        for($i=0;$i<5;$i++)$this->postJson($base.'/verify',['code'=>$wrong])->assertUnprocessable();
        $this->postJson($base.'/verify',['code'=>$job->code])->assertUnprocessable();
        $this->assertDatabaseHas('registration_email_verifications',['ticket_key'=>$job->ticketKey,'attempts'=>5,'verified_at'=>null]);
        $this->travel(61)->seconds();
        $this->postJson($base.'/request',['email'=>$email,'email_confirmation'=>$email])->assertRedirect($base);
        $fresh=Queue::pushed(\App\Jobs\SendRegistrationVerification::class)->last();self::assertNotSame($job->requestId,$fresh->requestId);self::assertNotSame($job->code,$fresh->code);
        // A previous queued job cannot send after replacement; no provider is contacted.
        $job->handle();$this->assertDatabaseHas('registration_email_verifications',['ticket_key'=>$job->ticketKey,'request_id'=>$fresh->requestId,'send_claimed_at'=>null]);
        $this->travel(11)->minutes();
        $this->postJson($base.'/verify',['code'=>$fresh->code])->assertUnprocessable();
        $this->assertDatabaseCount('registrations',0);
    }

    public function test_internal_registration_after_public_closure_requires_authorized_committee_and_documented_evidence(): void
    {
        $url='/manage/registrations/internal-individual';
        $service=app(IndividualRegistration::class);
        $this->getJson($url)->assertUnauthorized();
        $this->adminBrowser();
        $this->getJson($url)->assertForbidden();
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY internal encoder','email'=>'internal-encoder@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->adminBrowser($committee);
        $actor=User::findOrFail($committee);
        self::assertNull($service->configuration(false,'individual',$actor));
        DB::table('edition_settings')->where('id',$this->setting)->update(['internal_participant_enabled'=>true,'walk_in_enabled'=>false]);
        $this->travel(4)->hours();
        self::assertNull($service->configuration());
        $c=$service->configuration(false,'individual',$actor);self::assertNotNull($c);
        $this->postJson($url,$this->details())->assertUnprocessable()->assertJsonValidationErrors('registration');
        $this->postJson($url.'/acknowledge',['revision'=>$c['revision'],'privacy'=>true,'terms'=>true,'refund'=>true])->assertRedirect($url);
        $session=$this->app['session']->driver();$ticket=$session->get(IndividualRegistration::TICKET.'.internal.'.$committee);self::assertIsArray($ticket);$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $data=$this->details(['ticket_key'=>$ticket['key'],'internal_category'=>'organizer_authorized_addition','internal_reason'=>'TEST ONLY documented organizer approval','evidence_confirmed'=>'1','acknowledged_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i')]);
        $evidence=fn()=>UploadedFile::fake()->createWithContent('signed.pdf',"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
        $this->post($url,$data+['receipt'=>$this->receipt()],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('evidence');
        $this->post($url,array_replace($data,['internal_category'=>'walk_in'])+['receipt'=>$this->receipt(),'evidence'=>$evidence()],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('internal_category');
        $this->assertDatabaseCount('registrations',0);
        $this->post($url,$data+['receipt'=>$this->receipt(),'evidence'=>$evidence()],['Accept'=>'application/json'])->assertRedirect($url);
        $r=DB::table('registrations')->sole();
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'source'=>'internal','encoded_by'=>$committee,'status'=>'pending','amount_due_centavos'=>50000]);
        $file=DB::table('registration_files')->where('kind','internal_evidence')->sole();
        Storage::disk('local')->assertExists($file->storage_path);
        $this->assertDatabaseHas('privacy_acknowledgments',['subject_reference'=>$r->public_id,'context'=>'internal_registration','method'=>'documented','recorded_by'=>$committee,'evidence_path'=>$file->storage_path]);
        self::assertSame(2,DB::table('registration_policy_acknowledgments')->where('registration_id',$r->id)->where('evidence_file_id',$file->id)->where('recorded_by',$committee)->count());
        $this->assertDatabaseHas('audit_logs',['actor_user_id'=>$committee,'action'=>'registration.submitted','subject_id'=>(string)$r->id]);
        $this->assertDatabaseCount('qr_credentials',0);
        $this->assertDatabaseCount('payment_transactions',0);
        Queue::assertNothingPushed();Mail::assertNothingSent();
        $claim=DB::table('payment_claims')->sole();
        $decision=['claim_id'=>$claim->id,'decision'=>'approved','internal_evidence_confirmed'=>true,'reason'=>'TEST ONLY verified prior authorization and payment','verified_reference'=>'TESTONLY001','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subHours(2)->format('Y-m-d\TH:i'),'confirmed'=>true];
        $original=Storage::disk('local')->get($file->storage_path);
        Storage::disk('local')->put($file->storage_path,'changed');
        $this->postJson('/manage/registrations/'.$r->id.'/review',$decision)->assertUnprocessable();
        Storage::disk('local')->put($file->storage_path,$original);
        $this->get('/manage/registrations/'.$r->id.'/receipt/'.$file->id)->assertOk();
        $this->postJson('/manage/registrations/'.$r->id.'/review',$decision)->assertRedirect();
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'status'=>'approved']);
        $this->assertDatabaseHas('qr_credentials',['registration_id'=>$r->id,'kind'=>'individual']);
    }

    public function test_legacy_walk_in_flag_cannot_enable_new_individual_walk_ins(): void
    {
        $url='/manage/registrations/internal-individual';$service=app(IndividualRegistration::class);
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY walk-in encoder','email'=>'walk-in@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_settings')->where('id',$this->setting)->update(['internal_participant_enabled'=>true,'walk_in_enabled'=>true]);
        $actor=User::findOrFail($committee);self::assertFalse($service->configuration(false,'individual',$actor)['walkIn']);
        $this->travel(1)->days();$this->adminBrowser($committee);
        $c=$service->configuration(false,'individual',$actor);self::assertFalse($c['walkIn']);self::assertNull($service->configuration());
        $this->postJson($url.'/acknowledge',['revision'=>$c['revision'],'privacy'=>true,'terms'=>true,'refund'=>true])->assertRedirect($url);
        $session=$this->app['session']->driver();$ticket=$session->get(IndividualRegistration::TICKET.'.internal.'.$committee);self::assertIsArray($ticket);$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $data=$this->details(['ticket_key'=>$ticket['key'],'internal_category'=>'walk_in','internal_reason'=>'TEST ONLY authorized onsite attendee','evidence_confirmed'=>'1','acknowledged_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i')]);
        $evidence=fn()=>UploadedFile::fake()->createWithContent('signed.pdf',"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
        $this->post($url,$data+['receipt'=>$this->receipt(),'evidence'=>$evidence()],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('internal_category');
        $this->assertDatabaseCount('registrations',0);
        $this->assertDatabaseCount('payment_transactions',0);$this->assertDatabaseCount('qr_credentials',0);Queue::assertNothingPushed();Mail::assertNothingSent();
    }

    public function test_custom_registration_questions_are_checked_and_saved_with_original_labels(): void
    {
        $service=app(IndividualRegistration::class);
        $base=['scope'=>'individual','required'=>true,'placeholder'=>'','options'=>[]];
        $questions=[['label'=>'TEST ONLY short','type'=>'short_text']+$base,['label'=>'TEST ONLY long','type'=>'long_text']+$base,['label'=>'TEST ONLY choice','type'=>'dropdown','options'=>['School','Online']]+$base,['label'=>'TEST ONLY radio','type'=>'radio','options'=>['Yes','No']]+$base,['label'=>'TEST ONLY multi','type'=>'checkboxes','options'=>['A','B']]+$base,['label'=>'TEST ONLY other scope','type'=>'short_text','scope'=>'competition']+$base];
        DB::table('edition_settings')->where('id',$this->setting)->update(['participant_fields'=>json_encode($questions,JSON_THROW_ON_ERROR)]);
        $c=$service->configuration();self::assertCount(5,$c['questions']);$ticket=$service->ticket($c);
        $answers=['q0'=>'Sample','q1'=>'Sample longer answer','q2'=>'School','q3'=>'Yes','q4'=>['A','B']];
        foreach([[],array_replace($answers,['q2'=>'Other']),array_replace($answers,['q4'=>['A','A']]),array_replace($answers,['q5'=>'Unexpected'])] as $invalid){
            try{$service->submit($this->details(['additional_answers'=>$invalid]),$ticket,$this->receipt());self::fail('Invalid custom answers accepted.');}catch(ValidationException $ex){self::assertArrayHasKey('additional_answers',$ex->errors());}
        }
        $this->assertDatabaseCount('registrations',0);
        $record=$service->submit($this->details(['additional_answers'=>$answers]),$ticket,$this->receipt());
        $saved=json_decode($record->additional_fields,true)['custom_answers'];self::assertCount(5,$saved);self::assertSame('TEST ONLY choice',$saved[2]['label']);self::assertSame(['A','B'],$saved[4]['answer']);
    }

    public function test_individual_submission_creates_one_slot_and_private_evidence_with_capacity_and_idempotency(): void
    {
        $service=app(IndividualRegistration::class);
        $config=$service->configuration();
        $ticket=$service->ticket($config);
        $r=$service->submit($this->details(),$ticket,$this->receipt());
        self::assertSame('ATT-IND-000001',$r->reference_code);
        self::assertSame('pending',$r->status);
        $same=$service->submit($this->details(),$ticket,$this->receipt());
        self::assertSame($r->id,$same->id);
        $this->assertDatabaseHas('participants',['registration_id'=>$r->id,'slot_number'=>1,'slot_fee_centavos'=>50000]);
        $this->assertDatabaseHas('payment_claims',['registration_id'=>$r->id,'status'=>'pending','submitted_amount_centavos'=>50000]);
        $this->assertDatabaseHas('privacy_acknowledgments',['subject_reference'=>$r->public_id,'context'=>'individual_registration']);
        self::assertSame(2,DB::table('registration_policy_acknowledgments')->where('registration_id',$r->id)->count());
        $file=DB::table('registration_files')->where('registration_id',$r->id)->sole();
        Storage::disk('local')->assertExists($file->storage_path);
        self::assertSame($file->sha256,hash('sha256',Storage::disk('local')->get($file->storage_path)));
        try {
            $service->submit($this->details(['email'=>'different@example.invalid']),$service->ticket($config),$this->receipt());
            self::fail('Capacity was exceeded.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('registration',$e->errors());
        }
        self::assertSame(1,DB::table('registrations')->count());
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_reporting_volume_preserves_all_filtered_references_without_page_duplication(): void
    {
        // Transaction-only synthetic read-model fixtures. No approvals, provider requests or production writes.
        $r=$this->submit();
        DB::table('congress_editions')->where('id',$this->edition)->update(['capacity'=>150]);
        $registration=(array)DB::table('registrations')->where('id',$r->id)->sole();
        $member=(array)DB::table('participants')->where('registration_id',$r->id)->sole();
        unset($registration['id'],$member['id']);
        $expected=[$r->reference_code];
        for($i=1;$i<125;$i++){
            $ref=sprintf('TEST-P15-%05d',$i);$expected[]=$ref;
            $email='phase15-'.$i.'@example.invalid';$name='TEST ONLY Report Person '.$i;
            $id=DB::table('registrations')->insertGetId(array_replace($registration,[
                'public_id'=>(string)\Illuminate\Support\Str::uuid(),'reference_code'=>$ref,'contact_name'=>$name,'contact_email'=>$email,
            ]));
            DB::table('participants')->insert(array_replace($member,[
                'public_id'=>(string)\Illuminate\Support\Str::uuid(),'registration_id'=>$id,'participant_code'=>'TEST-P15-SLOT-'.$i,
                'full_name'=>$name,'normalized_name'=>strtolower($name),'email'=>$email,
            ]));
        }
        $this->adminBrowser();
        $this->get('/dashboard')->assertOk()->assertInertia(fn($page)=>$page->where('registrationMetrics.registrations',125)->where('registrationMetrics.pending',125)->where('registrationMetrics.approvedAttendees',0));
        $query='view=submissions&kind=individual&status=pending&per_page=50';
        $this->get('/manage/reports?'.$query)->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',125)->has('rows.data',50));
        $this->get('/manage/reports?'.$query.'&page=3')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',125)->has('rows.data',25));
        $csv=$this->get('/manage/reports/csv?'.$query.'&columns[]=Reference')->assertOk()->streamedContent();
        $lines=preg_split('/\r?\n/',trim($csv));
        self::assertSame('Reference',array_shift($lines));
        self::assertCount(125,array_unique($lines));sort($expected);sort($lines);self::assertSame($expected,$lines);
        Mail::assertNothingSent();Queue::assertNothingPushed();
    }

    public function test_service_workload_reserves_exactly_300_places_and_reports_every_reference(): void
    {
        // Direct service calls: this is neither a browser/email verification test nor a parallel HTTP benchmark.
        $total=300;
        DB::table('congress_editions')->where('id',$this->edition)->update(['capacity'=>$total]);
        DB::table('edition_settings')->where('id',$this->setting)->update(['regular_fee_centavos'=>0]);
        DB::table('edition_payment_methods')->where('id',$this->method)->update(['is_active'=>false]);
        $service=app(IndividualRegistration::class);
        $c=$service->configuration();self::assertNotNull($c);
        $payload=function(int $i):array {
            $data=$this->details(['full_name'=>'TEST ONLY Workload Person '.$i,'email'=>'phase19-person-'.$i.'@example.invalid']);
            unset($data['payment_method_id'],$data['payment_amount'],$data['payment_reference']);
            return $data;
        };
        $expected=[];$durations=[];$start=hrtime(true);
        for($i=1;$i<=$total;$i++){
            $ticket=$service->ticket($c);$data=$payload($i);$t=hrtime(true);
            $registration=$service->submit($data,$ticket,null);
            $durations[]=(hrtime(true)-$t)/1000000;
            self::assertSame('pending',$registration->status);
            self::assertSame(0,(int)$registration->amount_due_centavos);
            $expected[]=$registration->reference_code;
            if($i===150){
                // Same ticket is idempotent, independent ticket with an already used email must fail.
                self::assertSame($registration->id,$service->submit($data,$ticket,null)->id);
                try {
                    $service->submit(array_replace($payload(999),['email'=>strtoupper($data['email'])]),$service->ticket($c),null);
                    self::fail('Duplicate normalized attendee email accepted.');
                } catch(ValidationException $ex){self::assertArrayHasKey('email',$ex->errors());}
                $this->assertDatabaseCount('registrations',150);$this->assertDatabaseCount('participants',150);
            }
        }
        $elapsed=(hrtime(true)-$start)/1000000;
        try{$service->submit($payload(301),$service->ticket($c),null);self::fail('Capacity exceeded.');}
        catch(ValidationException $ex){self::assertArrayHasKey('registration',$ex->errors());}
        $this->assertDatabaseCount('registrations',$total);$this->assertDatabaseCount('participants',$total);
        self::assertSame($total,(int)DB::table('registrations')->sum('participant_count'));
        self::assertSame($total,(int)DB::table('registrations')->sum('free_slots'));
        self::assertSame($total,DB::table('participants')->distinct()->count('email'));
        self::assertCount($total,array_unique($expected));
        $this->assertDatabaseCount('registration_files',0);$this->assertDatabaseCount('payment_claims',0);
        $this->assertDatabaseCount('payment_transactions',0);$this->assertDatabaseCount('qr_credentials',0);
        $this->adminBrowser();
        $this->get('/dashboard')->assertOk()->assertInertia(fn($page)=>$page->where('registrationMetrics.registrations',$total)->where('registrationMetrics.pending',$total)->where('registrationMetrics.approvedAttendees',0));
        $query='view=submissions&kind=individual&status=pending&per_page=50';
        $pageRefs=[];
        for($page=1;$page<=6;$page++){
            $response=$this->get('/manage/reports?'.$query.'&page='.$page,['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk();
            // Check the same list projection used by the CSV, without assuming a hidden field name.
            self::assertSame($total,$response->json('props.rows.total'));
            self::assertCount(50,$response->json('props.rows.data'));
            foreach($response->json('props.rows.data') as $row)$pageRefs[]=$row['reference_code'];
        }
        $csv=$this->get('/manage/reports/csv?'.$query.'&columns[]=Reference')->assertOk()->streamedContent();
        $lines=preg_split('/\r?\n/',trim($csv));
        self::assertSame('Reference',array_shift($lines));
        self::assertCount($total,$lines);self::assertCount($total,array_unique($lines));self::assertCount($total,array_unique($pageRefs));
        sort($expected);sort($lines);sort($pageRefs);self::assertSame($expected,$lines);self::assertSame($expected,$pageRefs);
        Mail::assertNothingSent();Queue::assertNothingPushed();
        sort($durations,SORT_NUMERIC);
        fwrite(STDOUT,sprintf("\nPhase 19 isolated sequential workload: %d registrations; elapsed %.1f ms; median service %.1f ms; p95 service %.1f ms; peak process memory %.1f MiB (not production capacity).\n",$total,$elapsed,$durations[149],$durations[284],memory_get_peak_usage(true)/1048576));
    }

    public function test_receipt_write_failure_rolls_back_registration_and_allows_safe_retry(): void
    {
        $service=app(IndividualRegistration::class);$c=$service->configuration();self::assertNotNull($c);
        $ticket=$service->ticket($c);
        $before=DB::table('registration_counters')->where('kind','individual')->value('last_number');
        $manager=Storage::getFacadeRoot();
        $disk=\Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->withArgs(fn($path,$bytes)=>str_starts_with($path,'registration-receipts/')&&is_string($bytes)&&strlen($bytes)>0)->andReturn(false);
        $disk->shouldReceive('delete')->once()->withArgs(fn($path)=>str_starts_with($path,'registration-receipts/'))->andReturn(true);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        try{
            try{$service->submit($this->details(),$ticket,$this->receipt());self::fail('Submission survived a failed receipt write.');}
            catch(ValidationException $ex){self::assertArrayHasKey('receipt',$ex->errors());}
            foreach(['registrations','participants','registration_files','registration_policy_acknowledgments','payment_claims','payment_transactions','qr_credentials','email_messages'] as $table)$this->assertDatabaseCount($table,0);
            self::assertSame($before,DB::table('registration_counters')->where('kind','individual')->value('last_number'));
        } finally {Storage::swap($manager);}
        $registration=$service->submit($this->details(),$ticket,$this->receipt());
        $this->assertDatabaseCount('registrations',1);$this->assertDatabaseCount('participants',1);$this->assertDatabaseCount('payment_claims',1);
        $file=DB::table('registration_files')->where('registration_id',$registration->id)->sole();
        Storage::disk('local')->assertExists($file->storage_path);
        self::assertSame($file->sha256,hash('sha256',Storage::disk('local')->get($file->storage_path)));
        self::assertSame($registration->id,$service->submit($this->details(),$ticket,$this->receipt())->id);
        $this->assertDatabaseCount('registration_files',1);Mail::assertNothingSent();Queue::assertNothingPushed();
    }

    public function test_review_requires_authorization_and_verified_transaction_and_prevents_repeat_approval(): void
    {
        $r=$this->submit();
        $claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $file=DB::table('registration_files')->where('registration_id',$r->id)->sole();
        $url='/manage/registrations/'.$r->id.'/review';
        $this->getJson('/manage/registrations/'.$r->id.'/receipt/'.$file->id)->assertUnauthorized();
        $this->adminBrowser();
        $this->get('/manage/registrations/'.$r->id.'/receipt/'.$file->id)->assertOk();
        $this->get('/manage/reports?view=attendees')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',0));
        $this->get('/manage/reports?view=registrants&status=pending&role=student&year=1st%20Year')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1));
        $data=['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY verified account record',
            'verified_reference'=>'TESTONLY001','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true];
        $this->postJson($url,array_replace($data,['verified_amount'=>'499.00']))->assertUnprocessable();
        $this->postJson($url,$data)->assertRedirect();
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'status'=>'approved','reviewed_by'=>$this->admin]);
        $this->assertDatabaseHas('payment_claims',['id'=>$claim->id,'status'=>'verified']);
        $this->assertDatabaseHas('participants',['registration_id'=>$r->id,'education_level'=>'undergraduate','program'=>'BS Information Technology','year_level'=>'1st Year']);
        $this->get('/manage/reports?view=attendees&role=student&year=1st%20Year&institution='.$this->institution)->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1));
        $this->get('/manage/reports?view=attendees&year=2nd%20Year')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',0));
        $this->assertDatabaseHas('payment_allocations',['registration_id'=>$r->id,'amount_centavos'=>50000]);
        $this->postJson($url,$data)->assertUnprocessable();
        self::assertSame(1,DB::table('payment_transactions')->count());
        $this->assertDatabaseHas('qr_credentials',['registration_id'=>$r->id,'kind'=>'individual']);
        $this->get('/manage/registrations/'.$r->id.'/ticket')->assertOk()->assertSee('<svg',false);
    }
    public function test_approved_attendee_identity_is_separate_from_submission_and_immutable(): void
    {
        $r=$this->submit();
        $p=DB::table('participants')->where('registration_id',$r->id)->sole();
        $this->assertDatabaseCount('attendee_identities',0);
        $this->adminBrowser();
        $claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $data=['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY identity approval',
            'verified_reference'=>'TESTONLY001','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true];
        $this->postJson('/manage/registrations/'.$r->id.'/review',$data)->assertRedirect();
        $identity=DB::table('attendee_identities')->where('participant_id',$p->id)->sole();
        self::assertMatchesRegularExpression('/^ATT-IND-[0-9]{4,}$/D',$identity->attendee_code);
        self::assertNotSame($r->reference_code,$identity->attendee_code);
        self::assertNotSame($p->participant_code,$identity->attendee_code);
        self::assertSame(1,(int)$identity->occupant_version);
        $this->get('/manage/attendees/'.$p->id.'/ticket')->assertOk()->assertSee($identity->attendee_code);
        $this->get('/manage/reports?view=attendees&search='.$identity->attendee_code)->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1)->where('rows.data.0.attendee_code',$identity->attendee_code));
        // The existing public tracking test covers OTP, purpose, privacy and session isolation.
        // Here exercise the same lookup after verification with the new ID and wrong address.
        $lookup=new \ReflectionMethod(\App\Http\Controllers\RegistrationTrackingController::class,'lookup');
        $tracking=app(\App\Http\Controllers\RegistrationTrackingController::class);
        self::assertSame($identity->attendee_code,$lookup->invoke($tracking,$this->edition,$identity->attendee_code,$p->email)['attendee_code']);
        self::assertNull($lookup->invoke($tracking,$this->edition,$identity->attendee_code,'different@example.invalid'));
        $this->postJson('/manage/registrations/'.$r->id.'/review',$data)->assertUnprocessable();
        $this->assertDatabaseCount('attendee_identities',1);
        $correction=['full_name'=>'TEST ONLY José Corrected','contact_number'=>'09170000001','education_level'=>'undergraduate','program'=>'BS Information Technology','year_level'=>'Second Year','role_detail'=>'TEST ONLY course','expected_occupant_version'=>1,'expected_revision'=>0,'reason'=>'TEST ONLY same-person evidence','confirmed'=>true];
        $correctionUrl='/manage/attendees/'.$p->id.'/correct-profile';
        $this->postJson($correctionUrl,$correction)->assertForbidden();
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY profile committee','email'=>'profile-committee@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->adminBrowser($committee);
        $qr=DB::table('qr_credentials')->where('participant_id',$p->id)->sole();
        $this->postJson($correctionUrl,array_replace($correction,['expected_occupant_version'=>99]))->assertStatus(409);
        $this->postJson($correctionUrl,array_replace($correction,['year_level'=>str_repeat('X',33)]))->assertUnprocessable();
        $this->postJson($correctionUrl,$correction)->assertRedirect();
        $this->assertDatabaseHas('participants',['id'=>$p->id,'occupant_version'=>1,'email'=>$p->email,'full_name'=>$correction['full_name'],'year_level'=>'Second Year']);
        $this->assertDatabaseHas('qr_credentials',['id'=>$qr->id,'token_hash'=>$qr->token_hash,'revoked_at'=>null]);
        $this->assertDatabaseCount('attendee_identities',1);
        $this->assertDatabaseHas('participant_revisions',['participant_id'=>$p->id,'kind'=>'correction','previous_occupant_version'=>1,'new_occupant_version'=>1]);
        $this->postJson($correctionUrl,$correction)->assertStatus(409);
        $this->getJson('/manage/registrations/'.$r->id.'/participants/'.$p->id.'/history')->assertOk()->assertJsonPath('items.0.kind','correction')->assertJsonPath('items.0.previous_attendee_id',$identity->attendee_code)->assertJsonPath('items.0.new_attendee_id',$identity->attendee_code);
        $headers=['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $filters=http_build_query(['schools'=>[(string)$r->institution_id],'kinds'=>['individual','bulk'],'roles'=>['student'],'levels'=>['undergraduate'],'years'=>['Second Year'],'programs'=>['BS Information Technology'],'attendance'=>'not_present']);
        $this->get('/dashboard?'.$filters,$headers)->assertOk()->assertJsonPath('props.attendeeAnalytics.totals.approved',1)->assertJsonPath('props.attendeeAnalytics.schools.0.individual',1)->assertJsonPath('props.attendeeAnalytics.schools.0.bulk',0)->assertJsonPath('props.attendeeAnalytics.totals.present',0);
        $this->get('/manage/reports?'.http_build_query(['view'=>'attendees','year'=>'Second Year']))->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1));
        $this->get('/dashboard?'.http_build_query(['kinds'=>['bulk']]),$headers)->assertOk()->assertJsonPath('props.attendeeAnalytics.totals.approved',0)->assertJsonPath('props.attendeeAnalytics.schools',[])->assertJsonPath('props.registrationMetrics.approvedAttendees',1);
        // Savepoints preserve the transaction after a PostgreSQL trigger rejects a write.
        try {
            DB::transaction(fn()=>DB::table('attendee_identities')->where('id',$identity->id)->update(['issued_at'=>now()->addDay()]));
            self::fail('Issued ID must be immutable.');
        } catch (\Illuminate\Database\QueryException $e) {
            self::assertStringContainsString('append-only',$e->getMessage());
        }
        $migration=require database_path('migrations/'.SchemaState::ATTENDEE_IDENTITIES.'.php');
        try { $migration->down(); self::fail('Rollback must preserve issued identifiers.'); }
        catch (\RuntimeException $e) { self::assertStringContainsString('Issued attendee identities exist',$e->getMessage()); }
        $this->assertDatabaseHas('attendee_identities',['id'=>$identity->id,'attendee_code'=>$identity->attendee_code]);
        // Six-digit legacy references remain distinct at the format boundary.
        self::assertSame('ATT-IND-99999',DB::selectOne("SELECT public.mritcong_attendee_code('ATT-IND-',99999) AS code")->code);
        self::assertSame('ATT-IND-0100000',DB::selectOne("SELECT public.mritcong_attendee_code('ATT-IND-',100000) AS code")->code);
    }

    public function test_same_person_email_correction_requires_fresh_attendee_bound_proof_and_rotates_only_personal_qr(): void
    {
        $r=$this->submit();$this->adminBrowser();
        $claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $this->postJson('/manage/registrations/'.$r->id.'/review',['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY approval','verified_reference'=>'TESTONLY001','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true])->assertRedirect();
        $p=DB::table('participants')->where('registration_id',$r->id)->sole();
        $identity=DB::table('attendee_identities')->where('participant_id',$p->id)->sole();
        $qr=DB::table('qr_credentials')->where('participant_id',$p->id)->sole();
        $email='correct-inbox@example.invalid';
        $url='/manage/attendees/'.$p->id.'/correct-email';
        $payload=['email'=>$email,'email_confirmation'=>$email,'expected_revision'=>0,'reason'=>'TEST ONLY verified same person in person','confirmed'=>true];
        $this->postJson($url,$payload)->assertUnprocessable()->assertJsonValidationErrors('email');
        $policy=app(\App\Services\RegistrationPrivacy::class)->resolve($this->edition,'participant');
        $revision=hash('sha256',implode('|',['tracking',$this->edition,$policy->id,$policy->content_hash]));
        $key=(string)\Illuminate\Support\Str::uuid();
        DB::table('registration_email_verifications')->insert(['ticket_key'=>$key,'congress_edition_id'=>$this->edition,'kind'=>'tracking','revision'=>hash('sha256',$revision.'|'.$r->reference_code.'|'.$email),'email'=>$email,'request_id'=>(string)\Illuminate\Support\Str::uuid(),'sender_name'=>'TEST ONLY','requests'=>1,'requested_at'=>now()->subMinute(),'expires_at'=>now()->addMinutes(9),'verified_at'=>now(),'tracking_policy_id'=>$policy->id,'tracking_acknowledged_at'=>now()->subMinutes(2),'created_at'=>now(),'updated_at'=>now()]);
        $this->postJson($url,$payload)->assertUnprocessable()->assertJsonValidationErrors('email');
        DB::table('registration_email_verifications')->where('ticket_key',$key)->update(['revision'=>hash('sha256',$revision.'|'.$identity->attendee_code.'|'.$email)]);
        $this->postJson($url,array_replace($payload,['email_confirmation'=>'incorrect@example.invalid']))->assertUnprocessable();
        $this->postJson($url,$payload)->assertRedirect();
        $this->assertDatabaseHas('participants',['id'=>$p->id,'occupant_version'=>1,'full_name'=>$p->full_name,'email'=>$email]);
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'contact_email'=>$email,'reference_code'=>$r->reference_code,'amount_due_centavos'=>$r->amount_due_centavos]);
        $this->assertDatabaseHas('attendee_identities',['id'=>$identity->id,'attendee_code'=>$identity->attendee_code,'occupant_version'=>1]);
        $this->assertDatabaseCount('attendee_identities',1);
        self::assertNotNull(DB::table('qr_credentials')->where('id',$qr->id)->value('revoked_at'));
        $new=DB::table('qr_credentials')->where('participant_id',$p->id)->whereNull('revoked_at')->sole();
        self::assertNotSame($qr->token_hash,$new->token_hash);
        self::assertSame(1,(int)$new->occupant_version);
        $this->assertDatabaseHas('participant_revisions',['participant_id'=>$p->id,'kind'=>'correction','previous_occupant_version'=>1,'new_occupant_version'=>1]);
        $this->postJson($url,$payload)->assertStatus(409);
        $lookup=new \ReflectionMethod(\App\Http\Controllers\RegistrationTrackingController::class,'lookup');$tracking=app(\App\Http\Controllers\RegistrationTrackingController::class);
        self::assertNull($lookup->invoke($tracking,$this->edition,$identity->attendee_code,$p->email));
        self::assertSame($identity->attendee_code,$lookup->invoke($tracking,$this->edition,$identity->attendee_code,$email)['attendee_code']);
    }

    public function test_individual_replacement_requires_fresh_reference_bound_email_proof_and_preserves_history(): void
    {
        $r=$this->submit();
        $this->adminBrowser();
        $claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $this->postJson('/manage/registrations/'.$r->id.'/review',['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY approval','verified_reference'=>'TESTONLY001','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true])->assertRedirect();
        $p=DB::table('participants')->where('registration_id',$r->id)->sole();
        $id=DB::table('attendee_identities')->where('participant_id',$p->id)->sole();
        $qr=DB::table('qr_credentials')->where('participant_id',$p->id)->sole();
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY replacement committee','email'=>'replace-committee@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_settings')->where('id',$this->setting)->update(['individual_substitution_enabled'=>true,'substitution_closes_at'=>now()->addHour(),'substitution_policy'=>'TEST ONLY replacement permitted']);
        $this->adminBrowser($committee);
        $context=$this->get('/manage/registrations',['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props.substitution');
        $email='new-holder@example.invalid';
        $payload=['policy_revision'=>$context['revision'],'reason'=>'TEST ONLY transfer','authority_evidence'=>'TEST ONLY written authorization','privacy_evidence'=>'TEST ONLY policy acknowledgment','confirmed'=>true,'replacements'=>[['id'=>$p->id,'version'=>1,'revision'=>0,'full_name'=>'TEST ONLY New Holder','email'=>$email,'contact_number'=>'09170000001','education_level'=>'undergraduate','program'=>'BS Information Technology','year_level'=>'2nd Year']]];
        $url='/manage/registrations/'.$r->id.'/substitute';
        $this->postJson($url,$payload)->assertUnprocessable();
        $policy=app(\App\Services\RegistrationPrivacy::class)->resolve($this->edition,'participant');
        $revision=hash('sha256',implode('|',['tracking',$this->edition,$policy->id,$policy->content_hash]));
        $key=(string)\Illuminate\Support\Str::uuid();
        // Isolated fixture for a completed tracking OTP. The tracking suite tests the real OTP exchange.
        DB::table('registration_email_verifications')->insert(['ticket_key'=>$key,'congress_edition_id'=>$this->edition,'kind'=>'tracking','revision'=>hash('sha256',$revision.'|WRONG-REFERENCE|'.$email),'email'=>$email,'request_id'=>(string)\Illuminate\Support\Str::uuid(),'sender_name'=>'TEST ONLY','requests'=>1,'requested_at'=>now()->subMinute(),'expires_at'=>now()->addMinutes(9),'verified_at'=>now(),'tracking_policy_id'=>$policy->id,'tracking_acknowledged_at'=>now()->subMinutes(2),'created_at'=>now(),'updated_at'=>now()]);
        $this->postJson($url,$payload)->assertUnprocessable();
        DB::table('registration_email_verifications')->where('ticket_key',$key)->update(['revision'=>hash('sha256',$revision.'|'.$r->reference_code.'|'.$email)]);
        $this->postJson($url,$payload)->assertRedirect();
        $this->postJson($url,$payload)->assertUnprocessable();
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'contact_email'=>$email,'reference_code'=>$r->reference_code,'amount_due_centavos'=>$r->amount_due_centavos,'status'=>'approved']);
        $this->assertDatabaseHas('participants',['id'=>$p->id,'email'=>$email,'occupant_version'=>2]);
        $this->assertDatabaseHas('attendee_identities',['id'=>$id->id,'occupant_version'=>1]);
        $new=DB::table('attendee_identities')->where('participant_id',$p->id)->where('occupant_version',2)->sole();
        self::assertNotSame($id->attendee_code,$new->attendee_code);
        self::assertNotNull(DB::table('qr_credentials')->where('id',$qr->id)->value('revoked_at'));
        $this->assertDatabaseHas('qr_credentials',['participant_id'=>$p->id,'occupant_version'=>2,'revoked_at'=>null]);
        $lookup=new \ReflectionMethod(\App\Http\Controllers\RegistrationTrackingController::class,'lookup');
        $tracking=app(\App\Http\Controllers\RegistrationTrackingController::class);
        self::assertNull($lookup->invoke($tracking,$this->edition,$r->reference_code,$p->email));
        self::assertSame($new->attendee_code,$lookup->invoke($tracking,$this->edition,$r->reference_code,$email)['attendee_code']);
    }

    public function test_other_institution_requests_are_reviewed_before_directory_listing(): void
    {
        $service=app(IndividualRegistration::class);
        $config=$service->configuration();
        $r=$service->submit($this->details(['institution_id'=>0,'other_institution'=>'TEST ONLY unlisted school']),$service->ticket($config),$this->receipt());
        $school=DB::table('institutions')->where('id',$r->institution_id)->sole();
        self::assertFalse((bool)$school->is_active);
        self::assertSame('TEST ONLY Calapan City',$school->directory_request_address);
        self::assertFalse($service->configuration()['institutions']->contains('id',$school->id));
        $url='/admin/congress-editions/'.$this->edition.'/program/institutions/'.$school->id.'/approve';
        $this->postJson($url,['confirmed'=>true])->assertUnauthorized();
        $this->adminBrowser();
        $this->postJson($url,['confirmed'=>true])->assertRedirect();
        $this->assertDatabaseHas('institutions',['id'=>$school->id,'is_active'=>true]);
        self::assertTrue($service->configuration()['institutions']->contains('id',$school->id));
    }
    public function test_in_person_receipt_without_entered_amount_requires_verified_payment(): void
    {
        DB::table('edition_payment_methods')->where('id',$this->method)->update([
            'method_type'=>'cash','provider_name'=>'TEST ONLY in-person receipt',
            'account_name'=>null,'account_number'=>null,'instructions'=>'TEST ONLY upload organizer receipt',
        ]);
        $service=app(IndividualRegistration::class);
        $config=$service->configuration();
        self::assertNotNull($config);
        self::assertSame('cash',$config['methods']->first()->method_type);
        $data=$this->details(); unset($data['payment_amount']);
        $r=$service->submit($data,$service->ticket($config),$this->receipt());
        $claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        self::assertSame('calculated_fee',json_decode($r->additional_fields,true)['payment_claim_amount_source']);
        self::assertSame('pending',$r->status);
        $this->assertDatabaseCount('payment_transactions',0);
        $this->adminBrowser();
        $url='/manage/registrations/'.$r->id.'/review';
        $decision=['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY receipt verified',
            'verified_reference'=>'TESTONLY001','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true];
        $this->postJson($url,$decision)->assertUnprocessable()->assertJsonValidationErrors('verified_amount');
        $this->postJson($url,$decision+['verified_amount'=>'499.00'])->assertUnprocessable();
        $this->postJson($url,$decision+['verified_amount'=>'500.00'])->assertRedirect();
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'status'=>'approved']);
        $this->assertDatabaseHas('payment_transactions',['verified_amount_centavos'=>50000,'status'=>'verified']);
    }

    public function test_free_individual_registration_has_no_payment_and_requires_committee_approval(): void
    {
        DB::table('edition_settings')->where('id',$this->setting)->update(['regular_fee_centavos'=>0]);
        DB::table('edition_payment_methods')->where('id',$this->method)->update(['is_active'=>false]);
        $service=app(IndividualRegistration::class);$c=$service->configuration();self::assertNotNull($c);
        $this->postJson('/register/individual/acknowledge',['revision'=>$c['revision'],'privacy'=>true,'terms'=>true,'refund'=>true])->assertRedirect();
        $session=$this->app['session']->driver();$ticket=$session->get(IndividualRegistration::TICKET);$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $data=$this->details(['ticket_key'=>$ticket['key']]);unset($data['payment_method_id'],$data['payment_reference'],$data['payment_amount'],$data['education_level'],$data['program'],$data['year_level']);
        $this->postJson('/register/individual',$data)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->verifyRegistrationEmail('individual',$data['email']);
        $this->postJson('/register/individual',array_replace($data,['email'=>'wrong@example.invalid']))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/register/individual',$data+['payment_reference'=>'TEST ONLY unexpected'])->assertUnprocessable()->assertJsonValidationErrors('payment_reference');
        $this->postJson('/register/individual',array_replace($data,['final_agreement'=>false]))->assertUnprocessable()->assertJsonValidationErrors('final_agreement');
        $this->assertDatabaseCount('registrations',0);
        $this->postJson('/register/individual',$data)->assertRedirect();
        $r=DB::table('registrations')->sole();$this->assertDatabaseHas('registrations',['id'=>$r->id,'status'=>'pending','paid_slots'=>0,'free_slots'=>1,'amount_due_centavos'=>0]);
        $this->assertDatabaseHas('participants',['registration_id'=>$r->id,'fee_class'=>'free','slot_fee_centavos'=>0,'education_level'=>null,'program'=>null,'year_level'=>null]);
        $this->assertDatabaseCount('registration_files',0);$this->assertDatabaseCount('payment_claims',0);$this->assertDatabaseCount('payment_transactions',0);
        $this->adminBrowser();$url='/manage/registrations/'.$r->id.'/review';$decision=['decision'=>'approved','confirmed'=>true,'reason'=>'TEST ONLY reviewed free registration'];
        $this->postJson($url,$decision)->assertForbidden();
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY reviewer','email'=>'free-reviewer@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->adminBrowser($committee);$this->get('/manage/registrations')->assertOk()->assertInertia(fn($page)=>$page->where('rows.data.0.claim_id',null));
        $this->get('/manage/registrations?kind=individual&sort=name_asc&search='.urlencode($r->institution_name_snapshot))->assertOk()->assertInertia(fn($page)=>$page->where('kind','individual')->where('sort','name_asc')->where('rows.total',1)->where('rows.data.0.id',$r->id));
        $this->get('/manage/registrations?kind=bulk&sort=oldest')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',0));
        $this->get('/manage/registrations?sort=invalid')->assertUnprocessable();
        $this->get('/manage/registrations?kind=invalid')->assertUnprocessable();
        $this->get('/manage/registrations?search%5B%5D=invalid')->assertUnprocessable();
        $this->postJson($url,$decision)->assertRedirect()->assertSessionHas('workspace_notice.message','Registration decision saved. Check the email status for delivery progress.');$this->postJson($url,$decision)->assertUnprocessable();
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'status'=>'approved']);$this->assertDatabaseHas('qr_credentials',['registration_id'=>$r->id,'kind'=>'individual']);
        $this->assertDatabaseCount('payment_claims',0);$this->assertDatabaseCount('payment_transactions',0);$this->assertDatabaseCount('payment_allocations',0);
    }

    public function test_attendance_is_restricted_to_one_philippine_congress_date(): void
    {
        $attendance = app(\App\Services\IndividualAttendance::class);
        $edition = $attendance->current();
        self::assertSame('2035-01-11', $edition->congress_date);
        foreach (['2035-01-10 23:59:59'=>false,'2035-01-11 00:00:00'=>true,'2035-01-11 12:00:00'=>true,'2035-01-11 23:59:59'=>true,'2035-01-12 00:00:00'=>false] as $time=>$open) {
            $this->travelTo(\Carbon\Carbon::parse($time,'Asia/Manila'));
            self::assertSame($open,$attendance->open($edition));
        }
        $this->travelTo(\Carbon\Carbon::parse('2035-01-11 12:00:00','Asia/Manila'));
        $inactive = clone $edition;
        $inactive->is_current = false;
        self::assertFalse($attendance->open($inactive));
        $inactive = clone $edition;
        $inactive->congress_date = null;
        self::assertFalse($attendance->open($inactive));
        $this->assertDatabaseCount('attendance_records',0);
    }

    public function test_individual_ticket_and_scan_are_scoped_idempotent_and_preserve_first_time(): void
    {
        $r=$this->submit();
        $claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $this->adminBrowser();
        $this->postJson('/manage/registrations/'.$r->id.'/review',['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY verified',
            'verified_reference'=>'TESTONLY001','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true])->assertRedirect();
        $q=DB::table('qr_credentials')->where('registration_id',$r->id)->sole();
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
        DB::table('edition_memberships')->where('user_id',$committee)->update(['is_active'=>false,'deactivated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->adminBrowser($committee);
        $this->postJson($url,$data)->assertOk()->assertJsonPath('result','blocked');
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
        // Only entry attendance remains in the personnel workflow.
        $snack=['token'=>$token,'source'=>'keyboard_scanner','request_id'=>(string)\Illuminate\Support\Str::uuid(),'checkpoint'=>'am_snack'];
        $this->postJson($url,$snack)->assertUnprocessable();
        $this->postJson($url,array_replace($snack,['checkpoint'=>'pm_snack']))->assertUnprocessable();
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('snack_claims'));$this->assertFalse(DB::getSchemaBuilder()->hasColumn('attendance_scan_requests','checkpoint'));
        $this->assertDatabaseCount('attendance_records',1);
        $p=DB::table('participants')->where('registration_id',$r->id)->sole();
        $search='/manage/attendance/manual-search';$manual='/manage/attendance/manual';
        $this->postJson($search,['query'=>$r->reference_code])->assertOk()->assertJsonPath('matches.0.id',$p->id);
        $this->postJson($search,['query'=>$r->reference_code,'checkpoint'=>'am_snack'])->assertUnprocessable();
        $active=DB::table('attendance_records')->sole();
        $payload=['participant_id'=>$p->id,'version'=>$p->occupant_version,'attendance_id'=>$active->id,'request_id'=>(string)\Illuminate\Support\Str::uuid(),'reason'=>'TEST ONLY verified erroneous scan','confirmed'=>true];
        $this->adminBrowser();$this->postJson($search,['query'=>$r->reference_code])->assertForbidden();$this->postJson($manual,$payload)->assertForbidden();
        $this->adminBrowser($committee);
        $this->postJson($manual,array_replace($payload,['version'=>$p->occupant_version+1]))->assertStatus(409);
        $this->postJson($manual,$payload)->assertOk()->assertJsonPath('result','success');
        $this->postJson($manual,$payload)->assertOk()->assertJsonPath('result','success');
        $this->assertNotNull(DB::table('attendance_records')->where('id',$active->id)->value('voided_at'));
        $this->assertDatabaseHas('audit_logs',['action'=>'attendance.void','subject_id'=>(string)$active->id]);
        $payload['request_id']=(string)\Illuminate\Support\Str::uuid();
        $this->postJson($manual,$payload)->assertStatus(409);
        $payload['attendance_id']=null;$payload['reason']='TEST ONLY verified physical presence';
        $this->postJson($manual,$payload)->assertOk()->assertJsonPath('result','success');
        $this->postJson($manual,$payload)->assertOk()->assertJsonPath('result','success');
        $this->assertDatabaseCount('attendance_records',2);
        $this->assertDatabaseHas('attendance_records',['participant_id'=>$p->id,'source'=>'manual','qr_credential_id'=>null,'voided_at'=>null]);
        $payload['request_id']=(string)\Illuminate\Support\Str::uuid();
        $this->postJson($manual,$payload)->assertOk()->assertJsonPath('result','already_scanned');
        $this->assertDatabaseCount('attendance_records',2);
        $this->assertDatabaseCount('qr_credentials',1);
        $this->travel(1)->days();
        $this->adminBrowser($committee);
        $payload['request_id']=(string)\Illuminate\Support\Str::uuid();$this->postJson($manual,$payload)->assertStatus(409);
        // Reschedule with recorded and corrected attendance; preserve every row and ticket.
        $this->adminBrowser();
        $before=DB::table('attendance_records')->where('congress_edition_id',$this->edition)->orderBy('id')->get()->toJson();
        $ticketBefore=DB::table('qr_credentials')->where('congress_edition_id',$this->edition)->orderBy('id')->get()->toJson();
        $props=$this->get('/admin/congress-editions',['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props.editions');
        $revision=collect($props)->firstWhere('id',$this->edition)['revision'];
        $this->patchJson('/admin/congress-editions/'.$this->edition.'/details',[
            'revision'=>$revision,'confirmed'=>true,'theme'=>'TEST ONLY theme','venue'=>'TEST ONLY venue','congress_date'=>'2035-01-13',
        ])->assertRedirect('/admin/congress-editions');
        $this->assertDatabaseHas('congress_editions',['id'=>$this->edition,'congress_date'=>'2035-01-13']);
        self::assertSame($before,DB::table('attendance_records')->where('congress_edition_id',$this->edition)->orderBy('id')->get()->toJson());
        self::assertSame($ticketBefore,DB::table('qr_credentials')->where('congress_edition_id',$this->edition)->orderBy('id')->get()->toJson());
        $service=app(\App\Services\IndividualAttendance::class);
        self::assertFalse($service->open($service->current()));
        $this->travelTo(\Carbon\Carbon::parse('2035-01-13 12:00:00','Asia/Manila'));
        self::assertTrue($service->open($service->current()));
        $this->assertDatabaseHas('audit_logs',['congress_edition_id'=>$this->edition,'action'=>'edition.rescheduled','result'=>'success']);
    }

}
