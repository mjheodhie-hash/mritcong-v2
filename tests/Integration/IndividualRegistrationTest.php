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
        return array_replace(['full_name'=>'TEST ONLY José Dela Cruz','email'=>'individual-test@example.invalid','contact_number'=>'09170000000',
            'institution_id'=>$this->institution,'role'=>'student','role_detail'=>'TEST ONLY course','payment_method_id'=>$this->method,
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
        $data=$this->details(['ticket_key'=>$ticket['key'],'internal_category'=>'prior_arrangement','internal_reason'=>'TEST ONLY documented prior arrangement','evidence_confirmed'=>'1','acknowledged_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i')]);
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

    public function test_enabled_individual_walk_in_uses_documented_pending_registration_on_event_day(): void
    {
        $url='/manage/registrations/internal-individual';$service=app(IndividualRegistration::class);
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY walk-in encoder','email'=>'walk-in@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_settings')->where('id',$this->setting)->update(['internal_participant_enabled'=>true,'walk_in_enabled'=>true]);
        $actor=User::findOrFail($committee);self::assertFalse($service->configuration(false,'individual',$actor)['walkIn']);
        $this->travel(1)->days();$this->adminBrowser($committee);
        $c=$service->configuration(false,'individual',$actor);self::assertTrue($c['walkIn']);self::assertNull($service->configuration());
        $this->postJson($url.'/acknowledge',['revision'=>$c['revision'],'privacy'=>true,'terms'=>true,'refund'=>true])->assertRedirect($url);
        $session=$this->app['session']->driver();$ticket=$session->get(IndividualRegistration::TICKET.'.internal.'.$committee);self::assertIsArray($ticket);$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $data=$this->details(['ticket_key'=>$ticket['key'],'internal_category'=>'walk_in','internal_reason'=>'TEST ONLY authorized onsite attendee','evidence_confirmed'=>'1','acknowledged_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i')]);
        $evidence=fn()=>UploadedFile::fake()->createWithContent('signed.pdf',"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
        $this->post($url,$data+['receipt'=>$this->receipt(),'evidence'=>$evidence()],['Accept'=>'application/json'])->assertRedirect($url);
        $r=DB::table('registrations')->sole();$this->assertDatabaseHas('registrations',['id'=>$r->id,'source'=>'walk_in','encoded_by'=>$committee,'status'=>'pending']);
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

    public function test_review_requires_authorization_and_verified_transaction_and_prevents_repeat_approval(): void
    {
        $r=$this->submit();
        $claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $file=DB::table('registration_files')->where('registration_id',$r->id)->sole();
        $url='/manage/registrations/'.$r->id.'/review';
        $this->getJson('/manage/registrations/'.$r->id.'/receipt/'.$file->id)->assertUnauthorized();
        $this->adminBrowser();
        $this->get('/manage/registrations/'.$r->id.'/receipt/'.$file->id)->assertOk();
        $data=['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY verified account record',
            'verified_reference'=>'TESTONLY001','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true];
        $this->postJson($url,array_replace($data,['verified_amount'=>'499.00']))->assertUnprocessable();
        $this->postJson($url,$data)->assertRedirect();
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'status'=>'approved','reviewed_by'=>$this->admin]);
        $this->assertDatabaseHas('payment_claims',['id'=>$claim->id,'status'=>'verified']);
        $this->assertDatabaseHas('payment_allocations',['registration_id'=>$r->id,'amount_centavos'=>50000]);
        $this->postJson($url,$data)->assertUnprocessable();
        self::assertSame(1,DB::table('payment_transactions')->count());
        $this->assertDatabaseHas('qr_credentials',['registration_id'=>$r->id,'kind'=>'individual']);
        $this->get('/manage/registrations/'.$r->id.'/ticket')->assertOk()->assertSee('<svg',false);
    }
    public function test_free_individual_registration_has_no_payment_and_requires_committee_approval(): void
    {
        DB::table('edition_settings')->where('id',$this->setting)->update(['regular_fee_centavos'=>0]);
        DB::table('edition_payment_methods')->where('id',$this->method)->update(['is_active'=>false]);
        $service=app(IndividualRegistration::class);$c=$service->configuration();self::assertNotNull($c);
        $this->postJson('/register/individual/acknowledge',['revision'=>$c['revision'],'privacy'=>true,'terms'=>true,'refund'=>true])->assertRedirect();
        $session=$this->app['session']->driver();$ticket=$session->get(IndividualRegistration::TICKET);$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $data=$this->details(['ticket_key'=>$ticket['key']]);unset($data['payment_method_id'],$data['payment_reference'],$data['payment_amount']);
        $this->postJson('/register/individual',$data)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->verifyRegistrationEmail('individual',$data['email']);
        $this->postJson('/register/individual',array_replace($data,['email'=>'wrong@example.invalid']))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/register/individual',$data+['payment_reference'=>'TEST ONLY unexpected'])->assertUnprocessable()->assertJsonValidationErrors('payment_reference');
        $this->postJson('/register/individual',$data)->assertRedirect();
        $r=DB::table('registrations')->sole();$this->assertDatabaseHas('registrations',['id'=>$r->id,'status'=>'pending','paid_slots'=>0,'free_slots'=>1,'amount_due_centavos'=>0]);
        $this->assertDatabaseHas('participants',['registration_id'=>$r->id,'fee_class'=>'free','slot_fee_centavos'=>0]);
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
        $p=DB::table('participants')->where('registration_id',$r->id)->sole();
        $search='/manage/attendance/manual-search';$manual='/manage/attendance/manual';
        $this->postJson($search,['query'=>$r->reference_code])->assertOk()->assertJsonPath('matches.0.id',$p->id);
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
    }

}
