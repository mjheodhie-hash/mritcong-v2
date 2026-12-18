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

final class BulkRegistrationTest extends IntegrationTestCase
{
    use DatabaseTransactions, RegistrationEmailTestSupport;
    private int $admin;
    private int $edition;
    private int $setting;
    private int $institution;
    private int $method;
    public function test_upload_formats_reject_disguised_active_content_and_formula_rosters(): void
    {
        try { \App\Services\RasterUploads::identify('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'); $this->fail('SVG must not be accepted as a raster.'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('receipt',$e->errors()); }
        $context=['s'=>(object)['roster_max_bytes'=>1048576,'roster_max_rows'=>500,'minimum_bulk_size'=>1,'maximum_bulk_size'=>500]];
        try { \App\Services\BulkRoster::parseBytes("FULL NAME\tACTIVE EMAIL ADDRESS\tROLE\tACTIVE MOBILE NUMBER\n=1+1\tattendee@example.invalid\tfaculty\t09123456789",$context,null,'tsv'); $this->fail('Formula-like cells must be rejected.'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('roster',$e->errors()); }
    }
    private function verifyBulkMember(object $member,bool $approved): void
    {
        $message=DB::table('email_messages')->where('kind','bulk_member_verification')->where('participant_id',$member->id)
            ->where('occupant_version',$member->occupant_version)->where('recipient_email',$member->email)->orderByDesc('id')->first();
        self::assertNotNull($message);
        $token=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($message->payload_ciphertext),true,512,JSON_THROW_ON_ERROR)['token'];
        $this->assertDatabaseMissing('qr_credentials',['participant_id'=>$member->id,'occupant_version'=>$member->occupant_version]);
        $this->assertDatabaseMissing('attendee_identities',['participant_id'=>$member->id,'occupant_version'=>$member->occupant_version]);
        $service=app(\App\Services\BulkMemberVerification::class);
        self::assertNull($service->verify(str_repeat('0',64)));
        self::assertSame($approved?'confirmed':'awaiting_review',$service->verify($token));
        self::assertNull($service->verify($token));
        self::assertNotNull(DB::table('participants')->where('id',$member->id)->value('bulk_email_verified_at'));
        self::assertNull(DB::table('participants')->where('id',$member->id)->value('bulk_email_token_hash'));
    }

    private function resolveTestConfirmation(int $participant): void
    {
        // Fake a terminal delivery; no provider or real inbox is involved.
        DB::table('email_messages')->where('participant_id',$participant)->where('kind','registration_approved')->where('status','pending')
            ->update(['status'=>'accepted','accepted_at'=>now(),'payload_ciphertext'=>null,'payload_purged_at'=>now(),'updated_at'=>now()]);
    }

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

    public function test_synthetic_roster_samples_are_validated_without_sending_mail(): void
    {
        $dir=__DIR__.'/fixtures/synthetic-rosters/';
        $c=['s'=>(object)['roster_max_bytes'=>1048576,'roster_max_rows'=>500,'maximum_bulk_size'=>500,'minimum_bulk_size'=>2]];
        $seen=[];
        for($i=1;$i<=5;$i++){
            $bytes=file_get_contents($dir.sprintf('valid_bulk_school_%02d.csv',$i));
            $members=\App\Services\BulkRoster::parseBytes($bytes,$c,null,'csv',null,true,true,true);
            self::assertCount(30,$members);
            $rows=array_map(fn($line)=>str_getcsv($line,',','"',''),explode("\n",trim($bytes)));
            $book=\App\Services\ReportWorkbook::render($rows,[],true);
            self::assertSame($members,\App\Services\BulkRoster::parseBytes($book,$c,null,'xlsx',null,true,true,true));
            foreach($members as $m){self::assertStringEndsWith('@example.invalid',$m['email']);self::assertArrayNotHasKey($m['email'],$seen);$seen[$m['email']]=true;}
        }
        self::assertCount(150,$seen);
        foreach(['missing_email'=>'email must be filled','missing_mobile'=>'contact number must be filled','duplicate_email'=>'already used','wrong_student_year'=>'year level'] as $file=>$message){
            try{\App\Services\BulkRoster::parseBytes(file_get_contents($dir.'invalid_'.$file.'.csv'),$c);self::fail('Invalid synthetic roster was accepted.');}
            catch(ValidationException $ex){self::assertStringContainsString($message,$ex->errors()['roster'][0]);}
        }
        $this->assertDatabaseCount('registrations',0);
        $this->assertDatabaseCount('email_messages',0);
    }

    public function test_excel_email_autolinks_from_filled_roster_are_safe_but_other_links_are_rejected(): void
    {
        $c=['s'=>(object)['roster_max_bytes'=>1048576,'roster_max_rows'=>500,'maximum_bulk_size'=>500,'minimum_bulk_size'=>2]];
        $bytes=file_get_contents(__DIR__.'/fixtures/synthetic-rosters/valid_bulk_school_01.csv');
        $expected=\App\Services\BulkRoster::parseBytes($bytes,$c,null,'csv',null,true,true,true);
        $rows=array_map(fn($line)=>str_getcsv($line,',','"',''),explode("\n",trim($bytes)));
        $book=\App\Services\ReportWorkbook::render($rows,[],true);
        $mutate=function(string $target,string $ref,bool $formula=false)use($book):string{
            $tmp=tempnam(sys_get_temp_dir(),'mrit-link-test-');
            try {
                file_put_contents($tmp,$book);
                $zip=new \ZipArchive;
                self::assertTrue($zip->open($tmp)===true);
                $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
                $sheet=str_replace('</worksheet>','<hyperlinks><hyperlink ref="'.$ref.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:id="rId17"/></hyperlinks></worksheet>',$sheet);
                if($formula)$sheet=str_replace('</row>','<c r="I1"><f>1+1</f></c></row>',$sheet);
                self::assertTrue($zip->addFromString('xl/worksheets/sheet1.xml',$sheet));
                self::assertTrue($zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId17" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" TargetMode="External" Target="'.htmlspecialchars($target,ENT_XML1|ENT_QUOTES,'UTF-8').'"/></Relationships>'));
                self::assertTrue($zip->close());
                return file_get_contents($tmp);
            } finally { if(is_file($tmp))unlink($tmp); }
        };
        $email=$expected[0]['email'];
        self::assertSame($expected,\App\Services\BulkRoster::parseBytes($mutate('mailto:'.$email,'B2'),$c,null,'xlsx',null,true,true,true));
        foreach([['https://example.invalid','B2',false],['mailto:wrong@example.invalid','B2',false],['mailto:'.$email,'A2',false],['mailto:'.$email.'?subject=x','B2',false],['mailto:'.$email,'B2',true]] as [$target,$ref,$formula]){
            try{\App\Services\BulkRoster::parseBytes($mutate($target,$ref,$formula),$c,null,'xlsx',null,true,true,true);self::fail('Unsafe or mismatched hyperlink accepted.');}
            catch(ValidationException $e){self::assertArrayHasKey('roster',$e->errors());}
        }
        $this->assertDatabaseCount('registrations',0);
        $this->assertDatabaseCount('email_messages',0);
    }

    public function test_current_bulk_template_and_row_limits_for_csv_and_xlsx(): void
    {
        $c=['s'=>(object)['roster_max_bytes'=>1048576,'roster_max_rows'=>500,'maximum_bulk_size'=>500,'minimum_bulk_size'=>2]];
        $header=[...\App\Services\BulkRoster::TEMPLATE_COLUMNS,...\App\Services\BulkRoster::DETAIL_COLUMNS];
        $blank=$this->get('/register/bulk/template/xlsx')->assertOk()->getContent();
        $csv=$this->get('/register/bulk/template/csv')->assertOk()->getContent();
        foreach([[$blank,'xlsx'],[$csv,'csv']] as [$bytes,$format]){
            try{\App\Services\BulkRoster::parseBytes($bytes,$c,null,$format,null,true,true,true);self::fail('Blank template must require participants.');}
            catch(ValidationException $e){self::assertArrayHasKey('roster',$e->errors());}
        }
        foreach([1,2,500,501] as $count){
            $rows=[$header];
            for($i=1;$i<=$count;$i++)$rows[]=['Test Attendee '.$i,'bulk-boundary-'.$i.'@example.invalid','Faculty','09'.str_pad((string)(123400000+$i),9,'0',STR_PAD_LEFT),'','','',''];
            $csv=implode("\n",array_map(fn($row)=>implode(',',$row),$rows));
            $book=\App\Services\ReportWorkbook::render($rows,[],true);
            foreach([[$csv,'csv'],[$book,'xlsx']] as [$bytes,$format]){
                if(in_array($count,[2,500],true)){
                    self::assertCount($count,\App\Services\BulkRoster::parseBytes($bytes,$c,null,$format,null,true,true,true));
                }else{
                    try{\App\Services\BulkRoster::parseBytes($bytes,$c,null,$format,null,true,true,true);self::fail('Out-of-range roster accepted.');}
                    catch(ValidationException $e){self::assertArrayHasKey('roster',$e->errors());}
                }
            }
        }
        $this->assertDatabaseCount('registrations',0);
        $this->assertDatabaseCount('email_messages',0);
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
            $session->put(\App\Services\PersonnelManagement::SESSION_GENERATION,(int)$user->session_generation);
        }
        $session->save();
        $this->withCookie($session->getName(),$session->getId())->withCredentials();
    }

    /** Isolated fixtures contain only the three approved congress registrations.
     * Competition records and personnel consent/audit rows are intentionally separate.
     */
    private function congressRegistrationSnapshot(): array
    {
        $snapshot=[];
        foreach (['registrations','participants','participant_revisions','attendee_identities',
            'qr_credentials','participant_access_credentials','registration_files','registration_policy_acknowledgments',
            'payment_claims','payment_allocations','attendance_records','evaluation_submissions',
            'evaluation_answers','certificates'] as $table) {
            $snapshot[$table]=DB::table($table)->orderBy('id')->get()->all();
        }
        $snapshot['payment_transactions']=DB::table('payment_transactions')
            ->whereIn('id',DB::table('payment_allocations')->select('payment_transaction_id'))->orderBy('id')->get()->all();
        $snapshot['privacy_acknowledgments']=DB::table('privacy_acknowledgments')
            ->whereIn('subject_reference',DB::table('registrations')->select('public_id'))->orderBy('id')->get()->all();
        // Check actual synthetic receipt bytes as well as metadata.
        $snapshot['receipt_hashes']=[];
        foreach ($snapshot['registration_files'] as $file) {
            $disk=Storage::disk($file->disk);
            self::assertTrue($disk->exists($file->storage_path));
            $snapshot['receipt_hashes'][$file->id]=hash('sha256',$disk->get($file->storage_path));
        }
        return $snapshot;
    }

    /** Compare all synthetic decision rows and private file names across failed writes.
     * The test transaction and fake storage never contain production data.
     */
    private function competitionDecisionSnapshot(): array
    {
        $snapshot=[];
        foreach (['competition_registrations','competition_members',
            'competition_amendments','competition_submissions','competition_payment_claims',
            'competition_payment_allocations','payment_transactions','competition_policy_acknowledgments',
            'privacy_acknowledgments','audit_logs','email_messages','jobs'] as $table) {
            $snapshot[$table]=DB::table($table)->orderBy('id')->get()->all();
        }
        $snapshot['counters']=DB::table('registration_counters')->orderBy('kind')->get()->all();
        $files=Storage::disk('local')->allFiles();sort($files,SORT_STRING);
        $snapshot['private_hashes']=[];
        foreach($files as $file)$snapshot['private_hashes'][$file]=hash('sha256',Storage::disk('local')->get($file));
        return $snapshot;
    }

    private function assertCongressFacts(int $present): void
    {
        $facts=\App\Services\ReportingFacts::counts(\App\Services\ReportingFacts::approved($this->edition))->first();
        self::assertSame([3,$present,0,0],[(int)$facts->approved,(int)$facts->present,(int)$facts->evaluated,(int)$facts->issued]);
    }

    /** Compare the effective list/export and exercise the real entry-scanner HTTP route.
     * Even an attendee removed from a competition remains a congress attendee.
     */
    private function assertAmendmentWorkflow(array $snapshot, array $attendees, array $effective, int $due, int $competitionActor, int $registrationActor, array $entry): void
    {
        self::assertEquals($snapshot,$this->congressRegistrationSnapshot());
        $this->assertCongressFacts(0);
        self::assertSame('approved',$entry['status']);
        self::assertSame($due,(int)$entry['amount_due_centavos']);
        self::assertSame($due,(int)$entry['verified_centavos']);
        $expectedNames=DB::table('participants')->whereIn('id',$effective)->pluck('full_name')->all();
        self::assertCount(count($effective),$expectedNames);
        self::assertEqualsCanonicalizing($expectedNames,array_column($entry['roster_members'],'name'));
        // Current roster exposes congress attendee identity, not the separate
        // competition identity or a mutable submission reference.
        $expectedCongressIds=DB::table('competition_members as cm')
            ->join('attendee_identities as ai',fn($j)=>$j->on('ai.participant_id','=','cm.participant_id')->on('ai.occupant_version','=','cm.occupant_version'))
            ->where('cm.competition_registration_id',$entry['id'])->whereNull('cm.removed_at')->pluck('ai.attendee_code','cm.id');
        self::assertCount(count($effective),$expectedCongressIds);
        foreach($entry['roster_members'] as $member){
            self::assertSame($expectedCongressIds[$member['id']],$member['congress_attendee_id']);
        }
        $members=DB::table('competition_members as m')->join('attendee_identities as ai','ai.id','=','m.attendee_identity_id')
            ->where('m.competition_registration_id',$entry['id'])->whereNull('m.removed_at')->get(['m.participant_id','ai.attendee_code']);
        self::assertEqualsCanonicalizing(array_map('intval',$effective),$members->pluck('participant_id')->map(fn($id)=>(int)$id)->all());
        self::assertCount(count($effective),$entry['members']);
        foreach ($members as $member) {
            self::assertMatchesRegularExpression('/^ATT-(IND|BLK)-[0-9]{4,}$/D',$member->attendee_code);
            self::assertStringContainsString($member->attendee_code,implode('; ',$entry['members']));
        }
        $csv=$this->get('/manage/competitions/export')->assertOk()->streamedContent();
        $lines=preg_split('/\r\n|\n|\r/',trim($csv));
        self::assertCount(2,$lines);
        $row=array_combine(str_getcsv($lines[0],',','"',''),str_getcsv($lines[1],',','"',''));
        self::assertSame($entry['reference_code'],$row['Reference']);
        self::assertSame(implode('; ',$entry['members']),$row['Members']);
        self::assertSame('approved',$row['Status']);
        self::assertSame(number_format($due/100,2,'.',''),$row['Due PHP']);
        self::assertSame($row['Due PHP'],$row['Verified PHP']);

        $edition=DB::table('congress_editions')->where('id',$this->edition)->sole();
        $this->travelTo(\Carbon\Carbon::parse($edition->congress_date.' 12:00:00','Asia/Manila'));
        $this->adminBrowser($competitionActor);
        $url='/manage/attendance/scan';
        foreach ($attendees as $participant) {
            $qr=DB::table('qr_credentials')->where('participant_id',$participant)->whereNull('revoked_at')->sole();
            $data=['token'=>\Illuminate\Support\Facades\Crypt::decryptString($qr->token_ciphertext),'source'=>'keyboard_scanner','request_id'=>(string)\Illuminate\Support\Str::uuid()];
            $this->postJson($url,$data)->assertForbidden();
        }
        $this->assertDatabaseCount('attendance_records',0);
        $this->adminBrowser($registrationActor);
        foreach ($attendees as $participant) {
            $qr=DB::table('qr_credentials')->where('participant_id',$participant)->whereNull('revoked_at')->sole();
            $data=['token'=>\Illuminate\Support\Facades\Crypt::decryptString($qr->token_ciphertext),'source'=>'keyboard_scanner','request_id'=>(string)\Illuminate\Support\Str::uuid()];
            $first=$this->postJson($url,$data)->assertOk()->assertJsonPath('result','success')->json();
            $this->postJson($url,$data)->assertOk()->assertJsonPath('result','success')->assertJsonPath('time',$first['time']);
            $data['request_id']=(string)\Illuminate\Support\Str::uuid();
            $this->postJson($url,$data)->assertOk()->assertJsonPath('result','already_scanned')->assertJsonPath('time',$first['time']);
            $this->assertDatabaseHas('attendance_records',['participant_id'=>$participant,'congress_edition_id'=>$this->edition,'voided_at'=>null]);
        }
        $this->assertDatabaseCount('attendance_records',3);
        $this->assertCongressFacts(3);
        $after=$this->congressRegistrationSnapshot();
        unset($snapshot['attendance_records'],$after['attendance_records']);
        self::assertEquals($snapshot,$after);
    }

    private function mutateWorkbook(string $bytes,string $entry,callable $change): string
    {
        $path=tempnam(sys_get_temp_dir(),'test-roster-');
        try{
            file_put_contents($path,$bytes);$zip=new \ZipArchive();self::assertTrue($zip->open($path)===true);
            $old=$zip->getFromName($entry);self::assertTrue($zip->addFromString($entry,$change($old===false?'':$old)));self::assertTrue($zip->close());
            return file_get_contents($path);
        }finally{@unlink($path);}
    }

    private function rosterWithEmails(string $fixture): string
    {
        $rows=[[...\App\Services\BulkRoster::TEMPLATE_COLUMNS,...\App\Services\BulkRoster::DETAIL_COLUMNS],['TEST ONLY Alpha','member1@example.invalid','Faculty','09123456789','','','',''],['TEST ONLY Beta','member2@example.invalid','Student','09123456780','undergraduate','BSIT','1st Year','']];
        if($fixture==='shared'){$rows[]=['TEST ONLY Gamma','member3@example.invalid','Professional','09123456781','','','',''];$rows[]=['TEST ONLY Delta','member4@example.invalid','Other','09123456782','','','','Research assistant'];}
        $rows[]=['','','','','','','','','Ordinary note outside roster columns'];
        return \App\Services\ReportWorkbook::render($rows,[],true);
    }

    private function unifiedPolicyFixture(): int
    {
        $now=now();
        DB::table('privacy_policies')->whereNull('congress_edition_id')->whereIn('audience',['participant','representative'])->where('status','published')->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);
        $content=\App\Services\PolicyContent::PREFIX.json_encode([['tag'=>'p','children'=>[str_repeat('TEST ONLY unified registration privacy policy. ',4)]]]);
        return DB::table('privacy_policies')->insertGetId(['audience'=>'participant','version'=>2,'title'=>\App\Services\RegistrationPrivacy::TITLE,'content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$this->admin,'published_by'=>$this->admin,'published_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
    }

    public static function rosterFormats(): array
    {
        return ['CSV'=>[false], 'XLSX'=>[true]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rosterFormats')]
    public function test_bulk_roster_policy_price_review_and_partial_attendance(bool $excel): void
    {
        if ($excel) DB::table('edition_payment_methods')->where('id',$this->method)->update(['method_type'=>'cash','provider_name'=>'TEST ONLY in-person receipt','account_name'=>null,'account_number'=>null]);
        DB::table('congress_editions')->where('id',$this->edition)->update(['capacity'=>70]);
        DB::table('edition_settings')->where('id',$this->setting)->update(['public_bulk_enabled'=>true,'bulk_opens_at'=>now()->subHour(),'bulk_closes_at'=>now()->addHours(3),'bulk_promo_enabled'=>true,'participant_fields'=>json_encode([['scope'=>'bulk','label'=>'TEST ONLY group question','type'=>'short_text','required'=>true,'placeholder'=>'','options'=>[]]])]);
        $service=app(IndividualRegistration::class);
        self::assertNull($service->configuration(false,'bulk'));
        $content='TEST ONLY representative privacy notice';
        DB::table('privacy_policies')->insert(['audience'=>'representative','version'=>1,'title'=>'TEST ONLY representative','content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$this->admin,'published_by'=>$this->admin,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $unifiedId=$excel?$this->unifiedPolicyFixture():null;
        $c=$service->configuration(false,'bulk');self::assertNotNull($c);
        if($unifiedId){self::assertSame($unifiedId,(int)$c['privacy']->id);self::assertSame($unifiedId,(int)$c['representative']->id);}
        foreach([4=>0,30=>0,31=>1,62=>2] as $total=>$free)self::assertSame($free,\App\Services\BulkRoster::quote($c,$total)['free']);
        $extended=implode(',', [...\App\Services\BulkRoster::TEMPLATE_COLUMNS,...\App\Services\BulkRoster::DETAIL_COLUMNS])."\nTEST ONLY One,one@example.invalid,Student,09123456789,undergraduate,BSIT,1st Year,\nTEST ONLY Two,two@example.invalid,Faculty,09123456780,,,,Instructor\n";
        $parsed=\App\Services\BulkRoster::parseBytes($extended,$c);
        self::assertSame('1st Year',$parsed[0]['year_level']);self::assertSame('Instructor',$parsed[1]['role_detail']);
        if($excel){$extendedBook=\App\Services\ReportWorkbook::render(array_map(fn($line)=>str_getcsv($line,',','"',''),explode("\n",trim($extended))),[],true);self::assertSame($parsed,\App\Services\BulkRoster::parseBytes($extendedBook,$c,null,'xlsx'));}
        self::assertSame('Grade 7',\App\Services\BulkRoster::parseBytes(str_replace('1st Year','Grade 7',$extended),$c)[0]['year_level']);
        $optional=\App\Services\BulkRoster::parseBytes(str_replace('undergraduate,BSIT,1st Year',',,',$extended),$c);
        self::assertNull($optional[0]['education_level']);self::assertNull($optional[0]['program']);self::assertNull($optional[0]['year_level']);
        $header="full_name,email,participant_role,contact_number\n";
        $good=$header."TEST ONLY One,one@example.invalid,Student,09123456789,Note\n,,,,Outside table\nTEST ONLY Two,two@example.invalid,Faculty,09123456780\n";
        self::assertCount(2,\App\Services\BulkRoster::parseBytes($good,$c));
        foreach([
            ["full_name,email,contact_number\nTEST ONLY One,one@example.invalid,09123456789\n",'ROLE is required'],
            [$header."TEST ONLY One,,Student,09123456789\n","TEST ONLY One's email must be filled"],
            [$header."TEST ONLY One,one@example.invalid,Student,09123456789\n",'Please use Individual Registration instead.'],
            [$header."TEST ONLY One,one@example.invalid,,09123456789\n","TEST ONLY One's role must be filled"],
            [$header."TEST ONLY One,one@example.invalid,Student,\n","TEST ONLY One's contact number must be filled"],
            [$header."TEST ONLY One,one@example.invalid,Student,0912+345678\n","TEST ONLY One's contact number is invalid"],
            [$header.",one@example.invalid,Student,09123456789\n",'Full name is required'],
            [$header."TEST ONLY One,one@example.invalid,Unknown,09123456789\n",'role must be Student'],
            [$header."TEST ONLY One,one@example.invalid,Student,09123456789\nTEST ONLY Two,ONE@example.invalid,Faculty,09123456780\n",'already used on row 2'],
        ] as [$badRoster,$message]){try{\App\Services\BulkRoster::parseBytes($badRoster,$c);self::fail('Invalid roster accepted.');}catch(ValidationException $ex){self::assertStringContainsString($message,$ex->errors()['roster'][0]);}}
        // Historical evidence remains readable, without allowing a new submission to omit details.
        self::assertCount(2,\App\Services\BulkRoster::parseBytes("full_name\nTEST ONLY One\nTEST ONLY Two\n",$c,null,'csv',null,false));
        $this->get('/register/bulk/template/csv')->assertOk()->assertSee('FULL NAME,ACTIVE EMAIL ADDRESS,ROLE,ACTIVE MOBILE NUMBER');
        $this->get('/register/bulk/template/xlsx')->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get('/register/bulk/template/names')->assertOk()->assertSee('FULL NAME,ACTIVE EMAIL ADDRESS,ROLE,ACTIVE MOBILE NUMBER');
        try {\App\Services\BulkRoster::parseBytes($header."=BAD(),bad@example.invalid,Student,09123456789\n",$c);self::fail('Formula-like row accepted.');}catch(ValidationException $ex){self::assertArrayHasKey('roster',$ex->errors());}
        $this->postJson('/register/bulk/preview',[])->assertUnprocessable();
        $this->postJson('/register/bulk/acknowledge',['revision'=>$c['revision'],'privacy'=>true,'participant_notice'=>true,'terms'=>true,'refund'=>true,'authority'=>true])->assertRedirect('/register/bulk');
        $session=$this->app['session']->driver();$ticket=$session->get('mritcong.bulk.agreement');self::assertIsArray($ticket);$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $this->postJson('/register/bulk/preview',[])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->verifyRegistrationEmail('bulk',$this->details()['email']);
        $csv=implode(',',[...\App\Services\BulkRoster::TEMPLATE_COLUMNS,...\App\Services\BulkRoster::DETAIL_COLUMNS])."\nTEST ONLY Alpha,member1@example.invalid,Faculty,09123456789,,,,\nTEST ONLY Alpha,member2@example.invalid,Student,09123456780,undergraduate,BSIT,1st Year,\nTEST ONLY Gamma,member3@example.invalid,Professional,09123456781,,,,\nTEST ONLY Delta,member4@example.invalid,Other,09123456782,,,,Research assistant\n,,,,,,,,Outside table\n";
        $legacy=\App\Services\BulkRoster::parseBytes("first_name,middle_initial,last_name,suffix,year_level_or_role,email\nTEST,A,One,Jr.,Faculty,one@example.invalid\nTEST,,Two,,Fourth Year,two@example.invalid\n",$c,null,'csv',null,false);self::assertSame('TEST A One Jr.',$legacy[0]['full_name']);self::assertSame('Fourth Year',$legacy[1]['role_detail']);self::assertSame('unknown',$legacy[1]['role']);
        $format=$excel?'xlsx':'csv';
        $bytes=$excel?$this->rosterWithEmails('shared'):$csv;
        $file=fn()=>UploadedFile::fake()->createWithContent('roster.'.$format,$bytes);
        if($excel){
            $inline=$this->rosterWithEmails('inline');
            $parsed=\App\Services\BulkRoster::parseBytes($inline,$c,null,'xlsx');
            self::assertCount(2,$parsed);self::assertSame('09123456789',$parsed[0]['contact_number']);self::assertSame('09123456780',$parsed[1]['contact_number']);
            $missingPhone=$this->mutateWorkbook($inline,'xl/worksheets/sheet1.xml',fn($xml)=>str_replace('09123456789','',$xml));
            try{\App\Services\BulkRoster::parseBytes($missingPhone,$c,null,'xlsx');self::fail('Missing XLSX contact accepted.');}catch(ValidationException $ex){self::assertStringContainsString("TEST ONLY Alpha's contact number must be filled",$ex->errors()['roster'][0]);}
            $external=$this->mutateWorkbook($bytes,'xl/_rels/workbook.xml.rels',fn($xml)=>str_replace('</Relationships>','<Relationship Id="rId99" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/externalLink" Target="https://example.invalid/private" TargetMode="External"/></Relationships>',$xml));
            $oversized=$this->mutateWorkbook($bytes,'docProps/custom.xml',fn($xml)=>str_repeat('A',4*1024*1024+1));
            foreach([[file_get_contents(__DIR__.'/fixtures/r9b/formula.xlsx'),null],['not a zip',null],[$bytes,19],[$external,null],[$oversized,null]] as [$bad,$selected]){
                try{\App\Services\BulkRoster::parseBytes($bad,$c,null,'xlsx',$selected);self::fail('Unsafe workbook accepted.');}catch(ValidationException $ex){self::assertArrayHasKey('roster',$ex->errors());}
            }
            // Old headerless workbook still imports for historical review with explicit mapping.
            $legacyBook=file_get_contents(__DIR__.'/fixtures/r9b/shared.xlsx');
            $legacyFile=UploadedFile::fake()->createWithContent('old.xlsx',$legacyBook);
            $inspection=\App\Services\BulkRoster::inspect($legacyFile,$c,0);self::assertSame('Choose the Participants sheet',$inspection['sample'][0][0]);
        }
        foreach([['header'=>false,'columns'=>['full_name'=>0,'email'=>0]],['header'=>false,'columns'=>['full_name'=>8]]] as $invalid){try{\App\Services\BulkRoster::parseBytes($csv,$c,$invalid);self::fail('Nonstandard mapping accepted.');}catch(ValidationException $ex){self::assertArrayHasKey('roster',$ex->errors());}}
        $legacyUpload=UploadedFile::fake()->createWithContent('old.csv',$good);
        $this->post('/register/bulk/preview',['ticket_key'=>$ticket['key'],'roster'=>$legacyUpload],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('roster');
        $preview=$this->post('/register/bulk/preview',['ticket_key'=>$ticket['key'],'roster'=>$file()],['Accept'=>'application/json'])->assertOk()->assertJsonCount(4,'members')->assertJsonPath('quote.due',200000)->assertJsonCount($excel?0:1,'duplicate_names')->json();
        $data=$this->details(['full_name'=>'TEST ONLY Representative','additional_answers'=>['q0'=>'Sample group answer'],'payment_reference'=>'BULKTEST001','payment_amount'=>'2000.00','ticket_key'=>$ticket['key'],'roster_hash'=>$preview['hash'],'roster_preview_key'=>$preview['preview_key'],'roster'=>$file(),'receipt'=>$this->receipt(),'authority'=>true,'faculty_count'=>1]);
        $this->withCookie($session->getName(),$session->getId());$this->postJson('/register/bulk',array_replace($data,['roster_preview_key'=>(string)\Illuminate\Support\Str::uuid()]))->assertUnprocessable();
        $data['roster']=$file();$data['receipt']=$this->receipt();unset($data['payment_amount']);
        $this->withCookie($session->getName(),$session->getId());$this->post('/register/bulk',$data)->assertRedirect('/register/bulk');
        $r=DB::table('registrations')->where('kind','bulk')->sole();self::assertSame(4,(int)$r->participant_count);self::assertSame(1,(int)$r->declared_faculty_count);
        $this->assertDatabaseCount('participants',4);$this->assertDatabaseCount('qr_credentials',0);$this->assertDatabaseHas('participants',['registration_id'=>$r->id,'full_name'=>'TEST ONLY Gamma','role'=>'professional','email'=>'member3@example.invalid','contact_number'=>'09123456781']);
        $this->assertDatabaseHas('privacy_acknowledgments',['context'=>'bulk_registration','subject_reference'=>$r->public_id]);
        if($unifiedId)$this->assertDatabaseHas('privacy_acknowledgments',['context'=>'bulk_registration','subject_reference'=>$r->public_id,'privacy_policy_id'=>$unifiedId]);
        $claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $this->adminBrowser();$this->getJson('/manage/registrations/'.$r->id.'/roster')->assertOk()->assertJsonCount(4);
        $original=DB::table('registration_files')->where('registration_id',$r->id)->where('kind','roster')->sole();
        self::assertSame($format,pathinfo($original->storage_path,PATHINFO_EXTENSION));
        self::assertSame(hash('sha256',$bytes),$original->sha256);
        self::assertSame($bytes,Storage::disk('local')->get($original->storage_path));
        $metadata=json_decode($r->additional_fields,true,512,JSON_THROW_ON_ERROR);
        self::assertSame('Sample group answer',$metadata['custom_answers'][0]['answer']);self::assertSame($format,$metadata['roster_format']);self::assertNull($metadata['roster_worksheet']);self::assertSame(3,$metadata['roster_schema']);
        $this->get('/manage/registrations/'.$r->id.'/roster-file')->assertOk()->assertDownload('original-roster.'.$format);

        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY committee','email'=>'bulk-scan@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $member=DB::table('participants')->where('registration_id',$r->id)->where('full_name','TEST ONLY Gamma')->sole();
        $correct='/manage/registrations/'.$r->id.'/participants/'.$member->id.'/correct';
        $correction=['full_name'=>'TEST ONLY Gamma Corrected','email'=>'corrected@example.invalid','contact_number'=>'09123456789','expected_revision'=>0,'reason'=>'TEST ONLY representative confirmed spelling and contacts','confirmed'=>true];
        $this->postJson($correct,$correction)->assertForbidden(); // Finance/admin is not the registration committee.
        $this->adminBrowser($committee);
        // The dashboard counts a four-person pending bulk roster as exactly one registration.
        $pendingQuery='view=submissions&kind=bulk&status=pending';
        $this->get('/dashboard')->assertOk()->assertInertia(fn($page)=>$page->where('registrationMetrics.registrations',1)->where('registrationCharts.statuses.0.total',1));
        $this->get('/manage/reports?'.$pendingQuery)->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',1)->where('rows.data.0.reference_code',$r->reference_code)->where('rows.data.0.participant_count',4));
        $this->get('/manage/reports?view=registrants&kind=bulk&status=pending')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',4));
        $referenceQuery=$pendingQuery.'&columns[]=Reference';
        $csv=$this->get('/manage/reports/csv?'.$referenceQuery)->assertOk()->streamedContent();
        self::assertSame(['Reference',$r->reference_code],preg_split('/\r?\n/',trim($csv)));
        $this->get('/manage/reports/print?'.$referenceQuery)->assertOk()->assertSee($r->reference_code)->assertDontSee('<th scope="col">Institution</th>',false);
        $this->get('/manage/reports/xlsx?'.$referenceQuery)->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get('/manage/reports/csv?'.$referenceQuery.'&scope=selected&selected[]=registration:'.$r->id)->assertOk();
        $this->get('/manage/reports/csv?'.$referenceQuery.'&scope=selected&selected[]=registration:9999999999999999999')->assertStatus(409);
        $this->get('/manage/reports/csv?'.$referenceQuery.'&columns[]=Reference')->assertStatus(422);
        $this->get('/manage/reports/csv?'.$pendingQuery.'&columns[]=contact_email')->assertStatus(422);
        $this->get('/manage/reports?'.$pendingQuery.'&role=faculty')->assertStatus(422);
        $this->get('/manage/reports?view=submissions&kind=individual&status=pending')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',0));
        $this->postJson($correct,array_replace($correction,['confirmed'=>false]))->assertUnprocessable();
        $this->postJson($correct,array_replace($correction,['full_name'=>'=BAD()']))->assertUnprocessable();
        $this->postJson($correct,$correction)->assertRedirect();
        $this->postJson($correct,$correction)->assertUnprocessable(); // stale revision
        $updated=DB::table('participants')->where('id',$member->id)->sole();
        self::assertSame('TEST ONLY Gamma Corrected',$updated->full_name);self::assertSame('corrected@example.invalid',$updated->email);self::assertSame('09123456789',$updated->contact_number);self::assertSame($member->occupant_version,$updated->occupant_version);self::assertSame($member->slot_number,$updated->slot_number);self::assertSame($member->slot_fee_centavos,$updated->slot_fee_centavos);
        $history=DB::table('participant_revisions')->where('participant_id',$member->id)->sole();self::assertSame('correction',$history->kind);self::assertSame('TEST ONLY Gamma',json_decode($history->before_values,true)['full_name']);self::assertSame('TEST ONLY Gamma Corrected',json_decode($history->after_values,true)['full_name']);self::assertSame((int)$committee,(int)$history->changed_by);
        self::assertSame($bytes,Storage::disk('local')->get($original->storage_path));$this->assertDatabaseCount('participants',4);$this->assertDatabaseCount('qr_credentials',0);
        $this->getJson('/manage/registrations/'.$r->id.'/participants/'.$member->id.'/history')->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.before_values.full_name','TEST ONLY Gamma')->assertJsonPath('items.0.after_values.full_name','TEST ONLY Gamma Corrected');
        $this->getJson('/manage/registrations/'.$r->id.'/participants/'.($member->id+100000).'/history')->assertNotFound();
        $approval=['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY verified','verified_reference'=>'BULKTEST001','verified_amount'=>'2000.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true];
        // Unrecorded changes must block approval even when the receipt is valid.
        DB::table('participants')->where('id',$member->id)->update(['full_name'=>'TEST ONLY altered']);
        $this->postJson('/manage/registrations/'.$r->id.'/review',$approval)->assertUnprocessable();
        DB::table('participants')->where('id',$member->id)->update(['full_name'=>$updated->full_name]);
        if(!$excel){
            $this->postJson('/manage/registrations/'.$r->id.'/review',$approval)->assertUnprocessable()->assertJsonValidationErrors('distinct_people_confirmed');
            $approval+=['distinct_people_confirmed'=>true,'duplicate_evidence'=>'TEST ONLY verified distinct attendees','roster_review_version'=>str_repeat('0',64)];
            $this->postJson('/manage/registrations/'.$r->id.'/review',$approval)->assertUnprocessable()->assertJsonValidationErrors('roster');
            $approval['roster_review_version']=$this->getJson('/manage/registrations/'.$r->id.'/roster')->assertOk()->headers->get('X-Roster-Review-Version');
        }
        $membersBefore=DB::table('participants')->where('registration_id',$r->id)->orderBy('slot_number')->get();
        foreach($membersBefore->take(3) as $person)$this->verifyBulkMember($person,false);
        $this->postJson('/manage/registrations/'.$r->id.'/review',$approval)->assertRedirect();
        self::assertSame(3,DB::table('attendee_identities')->whereIn('participant_id',$membersBefore->pluck('id'))->count());
        self::assertSame(3,DB::table('qr_credentials')->where('registration_id',$r->id)->where('kind','individual')->count());
        $this->verifyBulkMember($membersBefore[3],true);
        foreach($membersBefore as $person)$this->resolveTestConfirmation((int)$person->id);

        $this->postJson($correct,array_replace($correction,['expected_revision'=>1,'full_name'=>'TEST ONLY blocked']))->assertUnprocessable();
        $q=DB::table('qr_credentials')->where('registration_id',$r->id)->where('kind','bulk')->sole();self::assertSame('bulk',$q->kind);self::assertNull($q->participant_id);
        $token=\Illuminate\Support\Facades\Crypt::decryptString($q->token_ciphertext);
        $this->get('/manage/registrations/'.$r->id.'/ticket')->assertOk()->assertSee('Approved Bulk Registration');
        $subUrl='/manage/registrations/'.$r->id.'/substitute';
        DB::table('edition_settings')->where('id',$this->setting)->update(['bulk_substitution_enabled'=>true,'substitution_closes_at'=>now()->addDays(2),'substitution_policy'=>'TEST ONLY verified replacements']);
        $context=$this->get('/manage/registrations',['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props.substitution');
        self::assertNotNull($context);
        $before=DB::table('participants')->where('registration_id',$r->id)->orderBy('slot_number')->get();
        $originalIdentities=DB::table('attendee_identities')->whereIn('participant_id',$before->pluck('id'))->get()->keyBy('participant_id');
        self::assertCount(4,$originalIdentities);
        // Already-confirmed current members cannot be issued duplicate personal tickets.
        $currentMember=$before[3];
        $issueUrl='/manage/attendees/'.$currentMember->id.'/issue-personal-ticket';
        $issueData=['expected_occupant_version'=>$currentMember->occupant_version,'reason'=>'TEST ONLY duplicate ticket','confirmed'=>true];
        $this->adminBrowser();$this->postJson($issueUrl,$issueData)->assertForbidden();$this->adminBrowser($committee);
        $this->postJson($issueUrl,$issueData)->assertStatus(409);
        $headers=['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $this->get('/dashboard',$headers)->assertOk()->assertJsonPath('props.attendeeAnalytics.totals.approved',4)->assertJsonPath('props.attendeeAnalytics.schools.0.bulk',4)->assertJsonPath('props.attendeeAnalytics.schools.0.individual',0);
        $oldPersonal=DB::table('qr_credentials')->where('participant_id',$before[0]->id)->whereNull('revoked_at')->sole();
        $changes=[];foreach($before->take(2) as $i=>$p){$changes[]=['id'=>$p->id,'version'=>$p->occupant_version,'revision'=>(int)DB::table('participant_revisions')->where('participant_id',$p->id)->max('revision_number'),'full_name'=>'TEST ONLY Replacement '.($i+1),'email'=>'replacement'.($i+1).'@example.invalid','contact_number'=>'0917000000'.($i+1),'role_detail'=>$p->role==='other'?'TEST ONLY role':null,'education_level'=>$p->role==='student'?'undergraduate':null,'program'=>$p->role==='student'?'BS Information Technology':null,'year_level'=>$p->role==='student'?'2nd Year':null];}
        $payload=['policy_revision'=>$context['revision'],'reason'=>'TEST ONLY substitute','authority_evidence'=>'TEST ONLY verified representative reference','privacy_evidence'=>'TEST ONLY verified acknowledgment reference','confirmed'=>true,'replacements'=>$changes];
        $this->adminBrowser();$this->postJson($subUrl,$payload)->assertForbidden();$this->adminBrowser($committee);
        $this->postJson($subUrl,array_replace($payload,['policy_revision'=>str_repeat('0',64)]))->assertUnprocessable();
        $invalid=$changes;$invalid[1]['version']=99;
        $this->postJson($subUrl,array_replace($payload,['replacements'=>$invalid]))->assertUnprocessable();
        self::assertSame($before[0]->full_name,DB::table('participants')->where('id',$before[0]->id)->value('full_name'));
        $oldToken=bin2hex(random_bytes(32));$access=DB::table('participant_access_credentials')->insertGetId(['public_id'=>(string)\Illuminate\Support\Str::uuid(),'registration_id'=>$r->id,'participant_id'=>$before[0]->id,'occupant_version'=>$before[0]->occupant_version,'purpose'=>'evaluation','token_hash'=>hash('sha256',$oldToken),'token_ciphertext'=>\Illuminate\Support\Facades\Crypt::encryptString($oldToken),'issued_at'=>now(),'expires_at'=>now()->addDays(7),'issued_by'=>$committee]);
        $this->postJson($subUrl,$payload)->assertRedirect();
        $this->postJson($subUrl,$payload)->assertUnprocessable(); // replay must not replace a newer occupant
        $after=DB::table('participants')->where('registration_id',$r->id)->orderBy('slot_number')->get();
        foreach($before as $i=>$p){self::assertSame($p->id,$after[$i]->id);self::assertSame($p->participant_code,$after[$i]->participant_code);self::assertSame($p->slot_fee_centavos,$after[$i]->slot_fee_centavos);self::assertSame($p->fee_class,$after[$i]->fee_class);self::assertSame($p->role,$after[$i]->role);self::assertSame((int)$p->occupant_version+($i<2?1:0),(int)$after[$i]->occupant_version);}
        foreach($after->take(2) as $person)$this->verifyBulkMember($person,true);
        foreach($after as $i=>$p){
            $current=DB::table('attendee_identities')->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version)->sole();
            if($i<2)self::assertNotSame($originalIdentities[$p->id]->attendee_code,$current->attendee_code);
            else self::assertSame($originalIdentities[$p->id]->attendee_code,$current->attendee_code);
        }
        self::assertSame(6,DB::table('attendee_identities')->whereIn('participant_id',$after->pluck('id'))->count());
        $this->assertDatabaseHas('attendee_identities',['id'=>$originalIdentities[$before[0]->id]->id,'occupant_version'=>$before[0]->occupant_version]);
        self::assertNotNull(DB::table('qr_credentials')->where('id',$oldPersonal->id)->value('revoked_at'));
        $newPersonal=DB::table('qr_credentials')->where('participant_id',$after[0]->id)->whereNull('revoked_at')->sole();
        self::assertNotSame($oldPersonal->token_hash,$newPersonal->token_hash);
        $lookup=new \ReflectionMethod(\App\Http\Controllers\RegistrationTrackingController::class,'lookup');
        $tracking=app(\App\Http\Controllers\RegistrationTrackingController::class);
        self::assertNull($lookup->invoke($tracking,$this->edition,$originalIdentities[$before[0]->id]->attendee_code,$after[0]->email));
        self::assertNull($lookup->invoke($tracking,$this->edition,$originalIdentities[$before[0]->id]->attendee_code,$before[0]->email));
        self::assertSame('TEST ONLY Replacement 1',$after[0]->full_name);self::assertSame('TEST ONLY Replacement 2',$after[1]->full_name);
        foreach($after->take(2) as $i=>$member){self::assertSame($changes[$i]['contact_number'],$member->contact_number);self::assertSame($changes[$i]['education_level'],$member->education_level);self::assertSame($changes[$i]['program'],$member->program);self::assertSame($changes[$i]['year_level'],$member->year_level);}
        self::assertNotNull(DB::table('participant_access_credentials')->where('id',$access)->value('revoked_at'));
        $revisions=DB::table('participant_revisions')->where('registration_id',$r->id)->where('kind','replacement')->get();self::assertCount(2,$revisions);self::assertNotNull($revisions[0]->batch_id);self::assertSame($revisions[0]->batch_id,$revisions[1]->batch_id);
        $this->assertDatabaseCount('participants',4);$this->assertDatabaseCount('payment_transactions',1);$this->assertDatabaseCount('payment_allocations',1);self::assertSame($q->token_hash,DB::table('qr_credentials')->where('id',$q->id)->value('token_hash'));self::assertSame($bytes,Storage::disk('local')->get($original->storage_path));
        $this->travel(1)->days();$this->adminBrowser($committee);
        $scan=['token'=>$token,'source'=>'keyboard_scanner','request_id'=>(string)\Illuminate\Support\Str::uuid()];
        $this->postJson('/manage/attendance/scan',$scan)->assertOk()->assertJsonPath('result','selection_required');$this->assertDatabaseCount('attendance_records',0);
        $roster=$this->postJson('/manage/attendance/group-roster',['token'=>$token])->assertOk()->assertJsonCount(4,'members')->json('members');
        $scan['request_id']=(string)\Illuminate\Support\Str::uuid();$scan['selected']=[['id'=>$roster[0]['id'],'version'=>$before[0]->occupant_version]];$this->postJson('/manage/attendance/scan',$scan)->assertOk()->assertJsonPath('result','blocked');$this->assertDatabaseCount('attendance_records',0);
        $scan['request_id']=(string)\Illuminate\Support\Str::uuid();$scan['selected']=[['id'=>$roster[0]['id'],'version'=>$roster[0]['occupant_version']],['id'=>$roster[1]['id'],'version'=>$roster[1]['occupant_version']]];
        $this->postJson('/manage/attendance/scan',$scan)->assertOk()->assertJsonPath('added',2);$this->assertDatabaseCount('attendance_records',2);
        $this->postJson('/manage/attendance/scan',$scan)->assertOk()->assertJsonPath('added',2);$this->assertDatabaseCount('attendance_records',2);
        $scan['request_id']=(string)\Illuminate\Support\Str::uuid();$this->postJson('/manage/attendance/scan',$scan)->assertOk()->assertJsonPath('result','already_scanned');
        $scan['request_id']=(string)\Illuminate\Support\Str::uuid();$scan['selected']=[['id'=>$roster[2]['id'],'version'=>99]];$this->postJson('/manage/attendance/scan',$scan)->assertOk()->assertJsonPath('result','blocked');$this->assertDatabaseCount('attendance_records',2);
        // Former snack endpoints must refuse non-entry operations.
        $this->postJson('/manage/attendance/group-roster',['token'=>$token,'checkpoint'=>'am_snack'])->assertUnprocessable();
        $this->postJson('/manage/attendance/scan',array_replace($scan,['checkpoint'=>'pm_snack']))->assertUnprocessable();
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('snack_claims'));$this->assertFalse(DB::getSchemaBuilder()->hasColumn('attendance_scan_requests','checkpoint'));$this->assertDatabaseCount('attendance_records',2);
        $this->get('/manage/attendee-status?kind=bulk')->assertOk()->assertInertia(fn($page)=>$page->where('summary.present',2)->missing('summary.am_snack')->missing('summary.pm_snack'));
        $blocked=$payload;$blocked['replacements']=[array_replace($changes[0],['version'=>$after[0]->occupant_version,'revision'=>(int)DB::table('participant_revisions')->where('participant_id',$after[0]->id)->max('revision_number'),'full_name'=>'TEST ONLY blocked replacement','email'=>null])];$this->postJson($subUrl,$blocked)->assertUnprocessable();
        $this->get('/manage/attendee-status?kind=bulk&list_search='.urlencode($r->reference_code))->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',4)->where('summary.present',2));
        $this->get('/manage/attendee-status?kind=bulk&list_status=evaluation_pending')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',2));
        $this->get('/manage/attendee-status?kind=bulk&list_status=attendance_pending')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',2));
        $this->get('/dashboard')->assertOk()->assertInertia(fn($page)=>$page->where('registrationCharts.statuses.0.kind','bulk')->where('registrationCharts.statuses.0.status','approved')->where('registrationCharts.statuses.0.total',1)->where('registrationCharts.stages.1.approved',4)->where('registrationCharts.stages.1.present',2)->where('competitionCharts',null));
        $query='/manage/reports?view=schools&kind=bulk&status=approved';
        $this->get($query)->assertOk()->assertInertia(fn ($page) => $page
            ->where('rows.total',1)
            ->where('rows.data.0.approved',4)->where('rows.data.0.present',2)
            ->where('rows.data.0.not_checked_in',2)->where('rows.data.0.bulk',4)
            ->where('rows.data.0.identified_faculty',1)->where('rows.data.0.unknown_role',0));
        $csv=$this->get('/manage/reports/csv?view=schools&kind=bulk&status=approved')->assertOk()->streamedContent();
        $records=array_map(fn($line)=>str_getcsv($line,',','"',''),explode("\n",trim($csv)));
        self::assertCount(2,$records);
        self::assertSame(['TEST ONLY congress','TEST ONLY institution','4','2','2','50.00','0','4','1','0'],$records[1]);
        $selectedQuery=http_build_query(['scope'=>'selected','kind'=>'bulk','selected'=>[$after[0]->id.':'.$after[0]->occupant_version,$after[2]->id.':'.$after[2]->occupant_version]]);
        $chosenCsv=$this->get('/manage/reports/csv?'.$selectedQuery)->assertOk()->streamedContent();
        self::assertCount(3,preg_split('/\r\n|\n|\r/',trim($chosenCsv)));
        self::assertStringContainsString($after[0]->full_name,$chosenCsv);self::assertStringContainsString($after[2]->full_name,$chosenCsv);
        self::assertStringNotContainsString($after[1]->full_name,$chosenCsv);
        $this->get('/manage/reports/print?'.$selectedQuery)->assertOk()->assertSee($after[0]->full_name)->assertDontSee($after[1]->full_name)->assertSee('Selected records');
        $this->get('/manage/reports/xlsx?'.$selectedQuery)->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get('/manage/reports/csv?'.$selectedQuery.'&attendance=present')->assertStatus(409);
        $this->get('/manage/reports/csv?scope=selected')->assertStatus(422);
        $this->get('/manage/reports/csv?scope=selected&selected[]='.$after[0]->id.':'.$before[0]->occupant_version)->assertStatus(409);
        $this->get('/manage/reports/csv?scope=selected&selected[]=9999999999999999999:1')->assertStatus(409);
        $this->get('/manage/reports/csv?scope=selected&selected[]='.$after[0]->id.':'.$after[0]->occupant_version.'&selected[]='.$after[0]->id.':'.$after[0]->occupant_version)->assertStatus(422);
        $schoolResponse=$this->get('/manage/reports?view=schools&kind=bulk',$headers)->assertOk();
        $schoolKey=$schoolResponse->json('props.rows.data.0.selection_key');
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/',$schoolKey);
        $pageQuery=http_build_query(['view'=>'schools','kind'=>'bulk','scope'=>'page','selected'=>[$schoolKey]]);
        self::assertSame($csv,$this->get('/manage/reports/csv?'.$pageQuery)->assertOk()->streamedContent());
        $this->get('/manage/reports?attendance=present&kind=bulk')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',2));
        $this->get('/manage/reports?attendance=not_checked_in&kind=bulk')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',2));
        // The exact multi-value dashboard slice must reach the report and its export.
        $slice=['kinds'=>['bulk'],'schools'=>[(string)$this->institution],'attendance'=>'present'];
        $dashboardQuery=http_build_query($slice);
        $this->get('/dashboard?'.$dashboardQuery)->assertOk()->assertInertia(fn($page)=>$page->where('attendeeAnalytics.totals.approved',2)->where('attendeeAnalytics.totals.present',2));
        $analytics=http_build_query(['view'=>'attendees','analytics'=>json_encode($slice,JSON_THROW_ON_ERROR)]);
        $this->get('/manage/reports?'.$analytics)->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',2));
        $slicedCsv=$this->get('/manage/reports/csv?'.$analytics.'&columns[]=Participant')->assertOk()->streamedContent();
        self::assertCount(3,preg_split('/\r?\n/',trim($slicedCsv)));
        $this->get('/manage/reports?analytics='.rawurlencode('{"roles":["invalid"]}'))->assertStatus(422);
        $this->get('/manage/reports?view=submissions&analytics='.rawurlencode(json_encode($slice)))->assertStatus(422);
        $this->get('/manage/reports?view=submissions&kind=bulk&status=pending')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',0));

        $this->get('/manage/reports?kind=individual')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',0));
        $this->get('/manage/reports?sort=invalid')->assertStatus(422);
        // Manual check-in for a different group member must update reports without changing the group ticket.
        $manual=['participant_id'=>$roster[2]['id'],'version'=>$roster[2]['occupant_version'],'request_id'=>(string)\Illuminate\Support\Str::uuid(),'reason'=>'TEST ONLY verified physical presence','confirmed'=>true];
        $this->postJson('/manage/attendance/manual',$manual)->assertOk()->assertJsonPath('result','success');
        $this->get('/manage/reports?attendance=present&kind=bulk')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',3));
        $record=DB::table('attendance_records')->where('participant_id',$roster[2]['id'])->whereNull('voided_at')->sole();
        $manual['attendance_id']=$record->id;$manual['request_id']=(string)\Illuminate\Support\Str::uuid();$manual['reason']='TEST ONLY verified erroneous check-in';
        $this->postJson('/manage/attendance/manual',$manual)->assertOk()->assertJsonPath('result','success');
        $this->get('/manage/reports?attendance=present&kind=bulk')->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',2));
        $this->assertDatabaseCount('attendance_records',3);self::assertSame($q->token_hash,DB::table('qr_credentials')->where('id',$q->id)->value('token_hash'));

        // Bulk members own their mailbox proof; the representative and an absent member cannot enter.
        $this->adminBrowser();
        $this->postJson('/manage/evaluation/publish',['title'=>'TEST ONLY evaluation','instructions'=>'TEST ONLY instructions','questions'=>[['prompt'=>'TEST ONLY rating','type'=>'scale']],'expected_version'=>0,'confirmed'=>true])->assertRedirect();
        DB::table('edition_settings')->where('id',$this->setting)->update(['evaluation_enabled'=>true,'evaluation_opens_at'=>now()->subHour(),'evaluation_closes_at'=>now()->addHour()]);
        config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY','mail.default'=>'smtp','mail.mailers'=>['smtp'=>['transport'=>'array','host'=>'smtp.example.invalid','username'=>'sender@example.invalid','password'=>'TEST ONLY']]]);
        $present=DB::table('participants')->where('id',$roster[0]['id'])->sole();$absent=DB::table('participants')->where('id',$roster[2]['id'])->sole();
        $this->postJson('/evaluation/email/request',['email'=>$absent->email,'privacy'=>true,'privacy_policy_id'=>\App\Services\EvaluationEmailAccess::policy(app(\App\Services\IndividualAttendance::class)->current())->id])->assertRedirect('/evaluation');
        $this->assertDatabaseMissing('registration_email_verifications',['kind'=>'evaluation','participant_id'=>$absent->id]);
        $this->postJson('/evaluation/email/request',['email'=>$present->email,'privacy'=>true,'privacy_policy_id'=>\App\Services\EvaluationEmailAccess::policy(app(\App\Services\IndividualAttendance::class)->current())->id])->assertRedirect('/evaluation');
        $job=Queue::pushed(\App\Jobs\SendRegistrationVerification::class)->last();self::assertNotNull($job);
        $this->assertDatabaseHas('registration_email_verifications',['ticket_key'=>$job->ticketKey,'kind'=>'evaluation','participant_id'=>$present->id,'verified_at'=>null]);
        $this->get('/evaluation')->assertOk()->assertDontSee('TEST ONLY rating');
        $this->postJson('/evaluation/email/verify',['code'=>$job->code])->assertRedirect('/evaluation');
        $session=$this->app['session']->driver();$this->withCookie($session->getName(),$session->getId());
        $this->get('/evaluation')->assertOk()->assertSee('TEST ONLY rating')->assertSee($present->full_name)->assertDontSee($absent->full_name);
        self::assertTrue(\App\Services\CertificateDeliveryAddress::registeredEmailVerified($present));
        // Both members independently proved their registered mailbox during the
        // new bulk workflow. This does not make an absent member eligible for
        // evaluation or certificates (see the denied challenge above).
        self::assertNotNull($absent->bulk_email_verified_at);
        self::assertTrue(\App\Services\CertificateDeliveryAddress::registeredEmailVerified($absent));
        $this->assertDatabaseMissing('registration_email_verifications',['kind'=>'evaluation','participant_id'=>$absent->id]);
        self::assertNull(\App\Services\CertificateDeliveryAddress::submission($absent));
        self::assertNull(\App\Services\CertificateDeliveryAddress::destination($absent,null));
        self::assertNull(app(\App\Services\CertificateIssuance::class)->eligible($this->edition,(int)$absent->id));
        $this->postJson('/evaluation/exit')->assertRedirect('/evaluation');$this->withCookie($session->getName(),$session->getId());
        $this->get('/evaluation')->assertOk()->assertDontSee('TEST ONLY rating');
        $this->adminBrowser($committee);
        $archived=DB::table('congress_editions')->insertGetId(['edition_number'=>500,'year'=>2034,'title'=>'TEST ONLY archive','slug'=>'test-only-archive','status'=>'archived','is_current'=>false,'created_at'=>now(),'updated_at'=>now()]);
        $this->get('/manage/reports?edition='.$archived)->assertForbidden();
        $this->get('/manage/reports/csv?edition='.$archived)->assertForbidden();
        $this->adminBrowser();
        $this->get('/manage/reports?edition='.$archived)->assertOk()->assertInertia(fn($page)=>$page->where('rows.total',0));
        DB::table('congress_editions')->where('id',$this->edition)->update(['status'=>'archived','is_current'=>false,'archived_at'=>now()]);
        $this->get('/manage/reports?edition='.$this->edition.'&view=schools')->assertOk()->assertInertia(fn($page)=>$page->where('rows.data.0.approved',4)->where('rows.data.0.present',2));
    }

    public function test_same_representative_can_submit_distinct_rosters_but_attendee_emails_cannot_repeat(): void
    {
        DB::table('congress_editions')->where('id',$this->edition)->update(['capacity'=>7]);
        DB::table('edition_settings')->where('id',$this->setting)->update(['public_bulk_enabled'=>true,'bulk_opens_at'=>now()->subHour(),'bulk_closes_at'=>now()->addHours(3),'regular_fee_centavos'=>0]);
        $this->unifiedPolicyFixture();
        $service=app(IndividualRegistration::class);$c=$service->configuration(false,'bulk');self::assertNotNull($c);
        $prepare=function(string $first,string $second) use ($service,$c) {
            $header=implode(',',[...\App\Services\BulkRoster::TEMPLATE_COLUMNS,...\App\Services\BulkRoster::DETAIL_COLUMNS]);
            $file=UploadedFile::fake()->createWithContent('roster.csv',$header."\nTEST ONLY Shared Name,$first,Student,09123456789,undergraduate,BSIT,1st Year,\nTEST ONLY Faculty,$second,Faculty,09123456780,,,,\n");
            $members=\App\Services\BulkRoster::parse($file,$c);
            \App\Services\BulkRoster::assertAvailableEmails($members,$this->edition);
            $hash=hash_file('sha256',$file->getRealPath());
            $data=$this->details(['roster_hash'=>$hash,'authority'=>true]);
            // The shared details fixture defaults to paid registration. This scenario is free.
            unset($data['payment_method_id'],$data['payment_reference'],$data['payment_amount']);
            return [$file,$service->ticket($c)+['roster_hash'=>$hash,'roster_format'=>'csv'],$data];
        };
        [$one,$ticketOne,$dataOne]=$prepare('one@example.invalid','two@example.invalid');
        [$next,$ticketNext,$dataNext]=$prepare('three@example.invalid','four@example.invalid');
        // A separate session previews the same email before the first roster commits.
        [$race,$ticketRace,$dataRace]=$prepare('ONE@example.invalid','five@example.invalid');
        [$more,$ticketMore,$dataMore]=$prepare('seven@example.invalid','eight@example.invalid');
        [$last,$ticketLast,$dataLast]=$prepare('nine@example.invalid','ten@example.invalid');
        // Free registration must still reject stale payment fields, without creating any rows.
        try{$service->submit(array_replace($dataOne,['payment_reference'=>'TESTONLY001']),$ticketOne,null,$one);self::fail('Free roster with payment details accepted.');}
        catch(ValidationException $ex){self::assertStringContainsString('Free registration does not require payment details',$ex->errors()['receipt'][0]);}
        $this->assertDatabaseCount('registrations',0);
        $this->assertDatabaseCount('participants',0);
        $a=$service->submit($dataOne,$ticketOne,null,$one);
        $b=$service->submit($dataNext,$ticketNext,null,$next);
        self::assertSame($a->contact_email,$b->contact_email);
        self::assertNotSame($a->reference_code,$b->reference_code);
        self::assertSame($a->institution_address_snapshot,$b->institution_address_snapshot);
        self::assertSame(4,DB::table('participants')->count());
        try{$service->submit($dataRace,$ticketRace,null,$race);self::fail('Stale duplicate roster accepted.');}catch(ValidationException $ex){self::assertArrayHasKey('roster',$ex->errors());}
        try{$prepare('three@example.invalid','six@example.invalid');self::fail('Duplicate preview accepted.');}catch(ValidationException $ex){self::assertArrayHasKey('roster',$ex->errors());}
        $this->assertDatabaseCount('registrations',2);
        $this->assertDatabaseCount('participants',4);
        // Both fresh rosters were prepared before the first two committed.
        // A whole roster must fit; the last remaining slot cannot be partially filled.
        $third=$service->submit($dataMore,$ticketMore,null,$more);
        self::assertSame(2,(int)$third->participant_count);
        $before=$this->congressRegistrationSnapshot();
        $counters=DB::table('registration_counters')->orderBy('kind')->get()->all();
        $audit=DB::table('audit_logs')->orderBy('id')->get()->all();
        $files=Storage::disk('local')->allFiles();sort($files,SORT_STRING);
        try{$service->submit($dataLast,$ticketLast,null,$last);self::fail('Oversized stale roster accepted.');}
        catch(ValidationException $ex){self::assertArrayHasKey('registration',$ex->errors());}
        self::assertEquals($before,$this->congressRegistrationSnapshot());
        self::assertEquals($counters,DB::table('registration_counters')->orderBy('kind')->get()->all());
        self::assertEquals($audit,DB::table('audit_logs')->orderBy('id')->get()->all());
        $afterFiles=Storage::disk('local')->allFiles();sort($afterFiles,SORT_STRING);self::assertSame($files,$afterFiles);
        $this->assertDatabaseCount('registrations',3);
        $this->assertDatabaseCount('participants',6);
        self::assertSame(6,(int)DB::table('registrations')->sum('participant_count'));
        // The single remaining place can still be used by an independent individual.
        $individual=$service->configuration();self::assertNotNull($individual);
        $individualData=$this->details(['full_name'=>'TEST ONLY last individual','email'=>'last-individual@example.invalid']);
        unset($individualData['payment_method_id'],$individualData['payment_reference'],$individualData['payment_amount']);
        $oneTicket=$service->ticket($individual);$extraTicket=$service->ticket($individual);
        $service->submit($individualData,$oneTicket,null);
        try{$service->submit(array_replace($individualData,['full_name'=>'TEST ONLY extra individual','email'=>'extra-individual@example.invalid']),$extraTicket,null);self::fail('Capacity exceeded.');}
        catch(ValidationException $ex){self::assertArrayHasKey('registration',$ex->errors());}
        $this->assertDatabaseCount('registrations',4);
        $this->assertDatabaseCount('participants',7);
        $this->assertDatabaseCount('registration_files',3);
        $this->assertDatabaseCount('payment_claims',0);
        self::assertSame(6,DB::table('email_messages')->where('kind','bulk_member_verification')->count());
        Mail::assertNothingSent();
    }

    public function test_free_bulk_roster_has_no_payment_records(): void
    {
        DB::table('congress_editions')->where('id',$this->edition)->update(['capacity'=>3]);
        DB::table('edition_settings')->where('id',$this->setting)->update(['public_bulk_enabled'=>true,'bulk_opens_at'=>now()->subHour(),'bulk_closes_at'=>now()->addHours(3),'regular_fee_centavos'=>0,'bulk_promo_enabled'=>true]);
        DB::table('edition_payment_methods')->where('id',$this->method)->update(['is_active'=>false]);
        $this->unifiedPolicyFixture();$service=app(IndividualRegistration::class);$c=$service->configuration(false,'bulk');self::assertNotNull($c);
        $this->postJson('/register/bulk/acknowledge',['revision'=>$c['revision'],'privacy'=>true,'participant_notice'=>true,'terms'=>true,'refund'=>true,'authority'=>true])->assertRedirect('/register/bulk');
        $session=$this->app['session']->driver();$ticket=$session->get('mritcong.bulk.agreement');$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $this->verifyRegistrationEmail('bulk',$this->details()['email']);
        $file=fn()=>UploadedFile::fake()->createWithContent('roster.csv',"FULL NAME,ACTIVE EMAIL ADDRESS,ROLE,ACTIVE MOBILE NUMBER,EDUCATION LEVEL,PROGRAM / STRAND,YEAR LEVEL,OTHER ROLE DETAILS\nTEST ONLY Free One,free-one@example.invalid,Student,09123456789,undergraduate,BSIT,1st Year,\nTEST ONLY Free Two,free-two@example.invalid,Faculty,09123456780,,,,\n");
        $preview=$this->post('/register/bulk/preview',['ticket_key'=>$ticket['key'],'roster'=>$file()],['Accept'=>'application/json'])->assertOk()->assertJsonPath('quote.due',0)->assertJsonPath('quote.free',2)->json();
        $data=$this->details(['ticket_key'=>$ticket['key'],'roster_hash'=>$preview['hash'],'roster_preview_key'=>$preview['preview_key'],'roster'=>$file(),'authority'=>true]);unset($data['payment_method_id'],$data['payment_reference'],$data['payment_amount']);
        $this->post('/register/bulk',array_replace($data,['final_agreement'=>false]),['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('final_agreement');
        $this->assertDatabaseCount('registrations',0);
        config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY','mail.default'=>'smtp','mail.mailers'=>['smtp'=>['transport'=>'array','host'=>'smtp.example.invalid','username'=>'sender@example.invalid','password'=>'TEST ONLY']]]);
        $data['roster']=$file();
        $this->post('/register/bulk',$data)->assertRedirect('/register/bulk');$r=DB::table('registrations')->sole();
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'status'=>'pending','paid_slots'=>0,'free_slots'=>2,'amount_due_centavos'=>0]);
        self::assertSame(2,DB::table('participants')->where('fee_class','free')->count());$this->assertDatabaseCount('payment_claims',0);
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY reviewer','email'=>'free-bulk-reviewer@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_settings')->where('id',$this->setting)->update(['approval_email_enabled'=>true]);
        $members=DB::table('participants')->where('registration_id',$r->id)->orderBy('slot_number')->get();
        self::assertSame(2,DB::table('email_messages')->where('kind','bulk_member_verification')->count());
        $firstMail=DB::table('email_messages')->where('kind','bulk_member_verification')->where('participant_id',$members[0]->id)->sole();
        $invitation=app(\App\Services\CongressDelivery::class)->content($firstMail);
        self::assertNotNull($invitation);
        self::assertStringContainsString('/register/bulk/member-verification#token=',$invitation['body']);
        self::assertEmpty($invitation['bytes']??null);
        $this->get('/register/bulk/member-verification')->assertOk();
        self::assertNull(DB::table('participants')->where('id',$members[0]->id)->value('bulk_email_verified_at'));
        $this->post('/register/bulk/member-verification',['token'=>str_repeat('a',64),'confirm'=>false])->assertStatus(422);
        $this->verifyBulkMember($members[0],false);
        $this->adminBrowser($committee);$this->postJson('/manage/registrations/'.$r->id.'/review',['decision'=>'approved','confirmed'=>true,'reason'=>'TEST ONLY reviewed free bulk'])->assertRedirect();
        self::assertSame(1,DB::table('qr_credentials')->where('registration_id',$r->id)->where('kind','individual')->count());
        $this->verifyBulkMember($members[1],true);

        $group=DB::table('representative_access_credentials')->where('registration_id',$r->id)->sole();
        $code=\Illuminate\Support\Facades\Crypt::decryptString($group->token_ciphertext);
        $this->assertDatabaseCount('participant_access_credentials',2);
        $this->assertDatabaseHas('email_messages',['registration_id'=>$r->id,'representative_access_credential_id'=>$group->id,'recipient_email'=>$r->contact_email]);
        $mail=DB::table('email_messages')->where('registration_id',$r->id)->where('recipient_type','representative')->sole();
        self::assertSame(2,DB::table('email_messages')->where('registration_id',$r->id)->where('recipient_type','member')->where('kind','registration_approved')->count());
        self::assertSame(2,DB::table('qr_credentials')->where('registration_id',$r->id)->where('kind','individual')->count());
        self::assertSame(2,DB::table('qr_credentials')->where('registration_id',$r->id)->where('kind','individual')->distinct()->count('token_hash'));
        $migration = require database_path('migrations/'.SchemaState::PERSONAL_BULK_QR.'.php');
        try {
            $migration->down();
            self::fail('Rollback must not discard multiple active tickets.');
        } catch (\RuntimeException $ex) {
            self::assertStringContainsString('Personal tickets exist.', $ex->getMessage());
        }
        self::assertSame(2, DB::table('qr_credentials')->where('registration_id',$r->id)->where('kind','individual')->count());
        foreach(DB::table('email_messages')->where('registration_id',$r->id)->where('recipient_type','member')->where('kind','registration_approved')->get() as $memberMail){
            $this->assertDatabaseHas('participants',['id'=>$memberMail->participant_id,'registration_id'=>$r->id,'email'=>$memberMail->recipient_email,'status'=>'active','occupant_version'=>$memberMail->occupant_version]);
            $memberContent=app(\App\Services\CongressDelivery::class)->content($memberMail);
            self::assertNotNull($memberContent);
            self::assertSame('image/png',$memberContent['mime']);
            self::assertStringContainsString('Attendee ID:', $memberContent['body']);
        }
        $personal=DB::table('email_messages')->where('registration_id',$r->id)->where('recipient_type','member')->where('kind','registration_approved')->orderBy('id')->first();
        $retryUrl='/manage/attendees/'.$personal->participant_id.'/ticket-email';
        $retryData=['reason'=>'TEST ONLY failed personal email','confirmed'=>true];
        $this->postJson($retryUrl,$retryData)->assertStatus(409);
        DB::table('edition_settings')->where('id',$this->setting)->update(['approval_email_enabled'=>false]);
        // Member confirmation remains enabled despite the optional representative toggle.
        self::assertNotNull(app(\App\Services\CongressDelivery::class)->content($personal));
        DB::table('email_messages')->where('id',$personal->id)->update(['status'=>'cancelled','cancelled_at'=>now(),'payload_ciphertext'=>null,'payload_purged_at'=>now(),'updated_at'=>now()]);
        $this->assertDatabaseHas('email_messages',['id'=>$personal->id,'status'=>'cancelled']);
        DB::table('edition_settings')->where('id',$this->setting)->update(['approval_email_enabled'=>true]);
        $this->travel(2)->minutes();
        $this->postJson($retryUrl,$retryData)->assertRedirect();
        $retry=DB::table('email_messages')->where('resend_of_id',$personal->id)->sole();
        self::assertSame($personal->recipient_email,$retry->recipient_email);
        self::assertSame($personal->participant_id,$retry->participant_id);
        self::assertSame($personal->qr_credential_id,$retry->qr_credential_id);
        self::assertNotNull(app(\App\Services\CongressDelivery::class)->content($retry));
        $content=app(\App\Services\CongressDelivery::class)->content($mail);
        self::assertStringContainsString('https://mritcong.example.com/evaluation',$content['body']);
        self::assertStringNotContainsString($code,$content['body']);
        $first=DB::table('participant_access_credentials')->where('registration_id',$r->id)->orderBy('id')->first();
        $memberCode=\Illuminate\Support\Facades\Crypt::decryptString($first->token_ciphertext);
        $this->get('/evaluation/group')->assertRedirect('/evaluation');
        $this->postJson('/evaluation/group',['code'=>$code])->assertForbidden();
        $this->get('/evaluation/group/open')->assertRedirect('/evaluation');
        $this->postJson('/evaluation/access',['code'=>$memberCode])->assertForbidden();
        $this->get('/evaluation')->assertOk()->assertSee('Verify your email address')->assertDontSee($memberCode)->assertDontSee('TEST ONLY Free One');
        // A verified representative is not a verified attendee and cannot open a member's form.
        $this->postJson('/evaluation/email/request',['email'=>$r->contact_email,'privacy'=>true,'privacy_policy_id'=>\App\Services\EvaluationEmailAccess::policy(app(\App\Services\IndividualAttendance::class)->current())->id])->assertRedirect('/evaluation');
        $this->assertDatabaseMissing('registration_email_verifications',['kind'=>'evaluation','email'=>$r->contact_email]);

        $this->assertDatabaseHas('qr_credentials',['registration_id'=>$r->id,'kind'=>'bulk']);$this->assertDatabaseCount('payment_transactions',0);$this->assertDatabaseCount('payment_allocations',0);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rosterFormats')]
    public function test_internal_bulk_encoding_requires_evidence_and_rejects_walk_ins(bool $excel): void
    {
        $url='/manage/registrations/internal-bulk';
        $service=app(IndividualRegistration::class);
        $this->getJson($url)->assertUnauthorized();
        $this->adminBrowser();$this->getJson($url)->assertForbidden();
        DB::table('congress_editions')->where('id',$this->edition)->update(['capacity'=>31]);
        $content='TEST ONLY representative privacy notice';
        DB::table('privacy_policies')->insert(['audience'=>'representative','version'=>1,'title'=>'TEST ONLY representative','content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$this->admin,'published_by'=>$this->admin,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY internal bulk encoder','email'=>'internal-bulk@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $actor=User::findOrFail($committee);
        self::assertNull($service->configuration(false,'bulk',$actor));
        DB::table('edition_settings')->where('id',$this->setting)->update(['internal_participant_enabled'=>true,'public_bulk_enabled'=>false,'walk_in_enabled'=>$excel,'bulk_promo_enabled'=>true]);
        self::assertFalse($service->configuration(false,'bulk',$actor)['walkIn']); // even when enabled, before event day
        if($excel)$this->travel(1)->days();
        else $this->travel(4)->hours();
        $this->adminBrowser($committee);
        $c=$service->configuration(false,'bulk',$actor);self::assertNotNull($c);self::assertFalse($c['walkIn']);
        self::assertNull($service->configuration(false,'bulk'));
        $agreements=['revision'=>$c['revision'],'privacy'=>true,'participant_notice'=>true,'terms'=>true,'refund'=>true,'authority'=>true];
        $this->postJson('/register/bulk/acknowledge',$agreements)->assertUnprocessable();
        $this->postJson($url.'/acknowledge',$agreements)->assertRedirect($url);
        $session=$this->app['session']->driver();$ticket=$session->get('mritcong.bulk.agreement.internal.'.$committee);self::assertIsArray($ticket);$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $bytes=$excel?$this->rosterWithEmails('inline'):"FULL NAME,ACTIVE EMAIL ADDRESS,ROLE,ACTIVE MOBILE NUMBER,EDUCATION LEVEL,PROGRAM / STRAND,YEAR LEVEL,OTHER ROLE DETAILS\n".implode("\n",array_map(fn($i)=>'TEST ONLY Member '.$i.',member'.$i.'@example.invalid,Student,09123456789,undergraduate,BSIT,1st Year,',range(1,31)))."\n";
        $file=fn()=>UploadedFile::fake()->createWithContent('roster.'.($excel?'xlsx':'csv'),$bytes);
        $evidence=fn()=>UploadedFile::fake()->createWithContent('signed.pdf',"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
        $preview=$this->post($url.'/preview',['ticket_key'=>$ticket['key'],'roster'=>$file()],['Accept'=>'application/json'])->assertOk()->assertJsonCount($excel?2:31,'members')->assertJsonPath('quote.free',$excel?0:1)->json();
        $amount=$excel?'1000.00':'15000.00';
        $data=$this->details(['full_name'=>'TEST ONLY Representative','ticket_key'=>$ticket['key'],'payment_reference'=>'INTERNALBULK001','payment_amount'=>$amount,'roster_hash'=>$preview['hash'],'roster_preview_key'=>$preview['preview_key'],'authority'=>true,'internal_category'=>$excel?'prior_arrangement':'organizer_authorized_addition','internal_reason'=>'TEST ONLY verified authorization and agreements','evidence_confirmed'=>'1','acknowledged_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i')]);
        $uploads=fn()=>['roster'=>$file(),'receipt'=>$this->receipt(),'evidence'=>$evidence()];
        $this->post($url,array_replace($data,['internal_category'=>'walk_in'])+$uploads(),['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('internal_category');
        $this->post($url,$data+['roster'=>$file(),'receipt'=>$this->receipt()],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('evidence');
        $this->assertDatabaseCount('registrations',0);
        $this->post($url,$data+$uploads(),['Accept'=>'application/json'])->assertRedirect($url);
        $r=DB::table('registrations')->sole();
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'kind'=>'bulk','source'=>'internal','encoded_by'=>$committee,'status'=>'pending','participant_count'=>$excel?2:31,'free_slots'=>$excel?0:1]);
        $original=DB::table('registration_files')->where('kind','roster')->sole();self::assertSame($bytes,Storage::disk('local')->get($original->storage_path));
        $signed=DB::table('registration_files')->where('kind','internal_evidence')->sole();
        $this->assertDatabaseHas('privacy_acknowledgments',['subject_reference'=>$r->public_id,'privacy_policy_id'=>$c['representative']->id,'context'=>'internal_registration','method'=>'documented','recorded_by'=>$committee,'evidence_path'=>$signed->storage_path]);
        self::assertSame(2,DB::table('registration_policy_acknowledgments')->where('registration_id',$r->id)->where('signer_capacity','authorized_representative')->where('evidence_file_id',$signed->id)->count());
        $this->assertDatabaseCount('qr_credentials',0);$this->assertDatabaseCount('payment_transactions',0);
        $claim=DB::table('payment_claims')->sole();
        $decision=['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY verified evidence and payment','verified_reference'=>'INTERNALBULK001','verified_amount'=>$amount,'verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true];
        $this->postJson('/manage/registrations/'.$r->id.'/review',$decision)->assertUnprocessable()->assertJsonValidationErrors('internal_evidence_confirmed');
        $this->postJson('/manage/registrations/'.$r->id.'/review',$decision+['internal_evidence_confirmed'=>true])->assertRedirect();
        $this->assertDatabaseHas('registrations',['id'=>$r->id,'status'=>'approved']);$this->assertDatabaseHas('qr_credentials',['registration_id'=>$r->id,'kind'=>'bulk']);
        $count=$excel?2:31;
        $this->assertDatabaseCount('participants',$count);
        // Staff-assisted registrants are not exempt from their own mailbox
        // verification. Approval alone must not issue personal credentials.
        $members=DB::table('participants')->where('registration_id',$r->id)->orderBy('id')->get();
        $messages=DB::table('email_messages')->where('registration_id',$r->id)->orderBy('participant_id')->get();
        self::assertCount($count,$messages);
        self::assertSame($count,DB::table('email_messages')->count());
        foreach($members as $index=>$member){
            self::assertTrue((bool)$member->bulk_verification_required);
            self::assertNull($member->bulk_email_verified_at);
            self::assertNotNull($member->bulk_email_token_hash);
            self::assertFalse(\App\Services\CertificateDeliveryAddress::registeredEmailVerified($member));
            $message=$messages[$index];
            self::assertSame('bulk_member_verification',$message->kind);
            self::assertSame('pending',$message->status);
            self::assertSame((int)$member->id,(int)$message->participant_id);
            self::assertSame($member->email,$message->recipient_email);
            self::assertSame((int)$member->occupant_version,(int)$message->occupant_version);
            self::assertNull($message->qr_credential_id);
            $this->assertDatabaseMissing('qr_credentials',['participant_id'=>$member->id,'occupant_version'=>$member->occupant_version]);
            $this->assertDatabaseMissing('attendee_identities',['participant_id'=>$member->id,'occupant_version'=>$member->occupant_version]);
        }
        $this->assertDatabaseCount('qr_credentials',1); // representative group ticket only
        $this->assertDatabaseCount('attendee_identities',0);
        Queue::assertPushed(\App\Jobs\SendCongressDelivery::class,$count);
        foreach($messages as $message){
            Queue::assertPushed(\App\Jobs\SendCongressDelivery::class,fn($job)=>(int)$job->messageId===(int)$message->id);
        }
        Queue::assertNotPushed(\App\Jobs\SendRegistrationVerification::class);
        Mail::assertNothingSent();
    }

    public static function coachModes(): array
    {
        return ['no coach'=>['none'], 'verified self entry'=>['none',null,'self'], 'separate coach'=>['separate'], 'counted coach'=>['counted'], 'paid individual'=>['none','per_entry'], 'paid counted coach'=>['counted','per_contestant'], 'required documents and Drive'=>['none',null,'documents'], 'internal documented competition'=>['none',null,'internal'], 'rejected competition notice'=>['none',null,'reject'], 'authorized roster correction'=>['none',null,'correction'], 'paid roster fee guard'=>['none','per_contestant','paid-correction'], 'approved free amendment'=>['none',null,'approved-amendment'], 'approved paid amendment'=>['none','per_contestant','paid-approved-amendment'], 'supplemental claim reconciliation hold'=>['none','per_contestant','paid-declined-amendment'], 'pending amendment reserves attendee across entry paths'=>['none',null,'amendment-reservation']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('coachModes')]
    public function test_competition_links_only_approved_attendees_and_enforces_version_and_roles(string $mode, ?string $feeBasis=null, ?string $scenario=null): void
    {
        $hasCoach=$mode!=='none';$counted=$mode==='counted';$paid=$feeBasis!==null;$internal=$scenario==='internal';$documents=$scenario==='documents';$base=$internal?'/manage/competitions/internal':'/register/competition';$sessionKey='mritcong.competition.agreement'.($internal?'.internal':'');
        $correctionScenario=in_array($scenario,['correction','paid-correction','approved-amendment','paid-approved-amendment','paid-declined-amendment','amendment-reservation'],true);
        if($hasCoach||$correctionScenario)DB::table('congress_editions')->where('id',$this->edition)->update(['capacity'=>$correctionScenario?3:2]);
        if ($paid && $counted) DB::table('edition_payment_methods')->where('id',$this->method)->update(['method_type'=>'cash','provider_name'=>'TEST ONLY in-person receipt','account_name'=>null,'account_number'=>null]);
        $r=$this->submit();$p=DB::table('participants')->where('registration_id',$r->id)->sole();$claim=DB::table('payment_claims')->where('registration_id',$r->id)->sole();
        $content='TEST ONLY representative privacy notice';DB::table('privacy_policies')->insert(['audience'=>'representative','version'=>1,'title'=>'TEST ONLY representative','content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$this->admin,'published_by'=>$this->admin,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $unifiedId=($paid||$documents)?$this->unifiedPolicyFixture():null;
        $this->adminBrowser();$this->postJson('/manage/registrations/'.$r->id.'/review',['claim_id'=>$claim->id,'decision'=>'approved','reason'=>'TEST ONLY verified','verified_reference'=>'TESTONLY001','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true])->assertRedirect();
        $coach=null;
        if($hasCoach){
            $service=app(IndividualRegistration::class);$config=$service->configuration();self::assertNotNull($config);
            $cr=$service->submit($this->details(['full_name'=>'TEST ONLY coach','email'=>'coach-test@example.invalid','payment_reference'=>'TESTONLY002','education_level'=>null,'program'=>null,'year_level'=>null,'role'=>'faculty','role_detail'=>'TEST ONLY adviser']),$service->ticket($config),$this->receipt());
            $coach=DB::table('participants')->where('registration_id',$cr->id)->sole();$cc=DB::table('payment_claims')->where('registration_id',$cr->id)->sole();
            $this->postJson('/manage/registrations/'.$cr->id.'/review',['claim_id'=>$cc->id,'decision'=>'approved','reason'=>'TEST ONLY verified','verified_reference'=>'TESTONLY002','verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true])->assertRedirect();
        }
        $data=['title'=>'TEST ONLY competition','format'=>($counted||$correctionScenario)?'team':'individual','min_members'=>$counted?2:1,'max_members'=>($counted||$correctionScenario)?2:1,'coach_mode'=>$mode,'coach_required'=>$hasCoach,'opens'=>now()->setTimezone('Asia/Manila')->subHour()->format('Y-m-d\TH:i'),'closes'=>now()->setTimezone('Asia/Manila')->addHours(2)->format('Y-m-d\TH:i'),'mechanics'=>'TEST ONLY approved mechanics','terms'=>'TEST ONLY terms','refund'=>'TEST ONLY no additional fee','expected_version'=>0,'free_confirmed'=>true,'confirmed'=>true];
        if($paid){$data['fee_amount']='125.50';$data['fee_basis']=$feeBasis;}if($documents){$data['requirements']=['document','image','image_1','spreadsheet','drive_video','drive_video_1'];$data['requirement_labels']=['document'=>'TEST ONLY endorsement','image'=>'TEST ONLY team photo','image_1'=>'TEST ONLY group photo','drive_video_1'=>'TEST ONLY demo link','spreadsheet'=>'TEST ONLY roster','drive_video'=>'TEST ONLY pitch deck'];}
        $this->postJson('/manage/competitions/publish',array_replace($data,['format'=>'individual','min_members'=>1,'max_members'=>2]))->assertUnprocessable();$this->postJson('/manage/competitions/publish',$data)->assertRedirect('/manage/competitions');
        $cv=DB::table('competition_versions')->sole();if($documents)self::assertSame('TEST ONLY pitch deck',json_decode($cv->submission_requirements,true)['drive_video']);self::assertSame($paid?12550:0,(int)$cv->fee_centavos);self::assertSame($feeBasis??'per_entry',$cv->fee_basis);self::assertSame($mode,$cv->coach_mode);self::assertSame($hasCoach,(bool)$cv->coach_required);DB::table('edition_settings')->where('id',$this->setting)->update(['participant_fields'=>json_encode([['scope'=>'competition','label'=>'TEST ONLY entry question','type'=>'short_text','required'=>true,'placeholder'=>'','options'=>[]]]),'public_competition_enabled'=>!$internal,'internal_competition_enabled'=>$internal,'competition_opens_at'=>now()->subHour(),'competition_closes_at'=>now()->addHours(2)]);
        $attendeeId=DB::table('attendee_identities')->where('participant_id',$p->id)->sole()->attendee_code;
        $this->get('/manage/registrations?search='.urlencode($attendeeId),['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->assertJsonPath('props.rows.data.0.attendee_code',$attendeeId);
        $coachId=$hasCoach?DB::table('attendee_identities')->where('participant_id',$coach->id)->sole()->attendee_code:null;
        $this->postJson('/manage/competitions/'.$p->id.'/access',[])->assertStatus(404);
        $committee=DB::table('users')->insertGetId(['name'=>'TEST ONLY competition committee','email'=>'competition-test@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);$this->adminBrowser($committee);$this->get('/manage/competitions?search='.urlencode($attendeeId))->assertForbidden();
        DB::table('edition_memberships')->where('user_id',$committee)->update(['is_active'=>false,'deactivated_at'=>now()]);DB::table('edition_memberships')->insert(['user_id'=>$committee,'congress_edition_id'=>$this->edition,'committee_role'=>'competition_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);$this->adminBrowser($committee);
        $this->get('/manage/competitions?search='.urlencode($attendeeId),['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->assertJsonPath('props.people.0.attendee_code',$attendeeId);
        $this->postJson('/manage/competitions/'.$p->id.'/access',[])->assertStatus(404);
        // Public route does not expose attendee identities. Agreement version comes from the rendered form.
        if($internal)$this->get('/register/competition')->assertOk()->assertSee('closed or unavailable');$page=$this->get($base)->assertOk()->assertSee('TEST ONLY competition')->assertDontSee($p->full_name)->getContent();preg_match('/name="revision" value="([a-f0-9]{64})"/',$page,$m);self::assertArrayHasKey(1,$m);
        if(!$internal){self::assertStringContainsString('aria-label="I agree to the Terms and Privacy Notice"',$page);self::assertStringNotContainsString('name="final_agreement"',$page);}
        $agreement=['version_id'=>$cv->id,'revision'=>$m[1],'privacy'=>true,'representative'=>true,'terms'=>true,'refund'=>true,'authority'=>true];
        if ($internal) {
            $this->postJson($base.'/acknowledge',array_replace($agreement,['authority'=>false,'public_agreement'=>true]))->assertUnprocessable();
            $this->postJson($base.'/acknowledge',$agreement)->assertRedirect($base);
        } else {
            self::assertStringContainsString('name="public_agreement"',$page);
            $publicAgreement=['version_id'=>$cv->id,'revision'=>$m[1],'public_agreement'=>false];
            $this->postJson($base.'/acknowledge',$publicAgreement)->assertUnprocessable();
            $this->postJson($base.'/acknowledge',array_replace($publicAgreement,['public_agreement'=>true]))->assertRedirect($base);
        }
        $session=$this->app['session']->driver();$ticket=$session->get($sessionKey);self::assertIsArray($ticket);$this->withCookie($session->getName(),$session->getId())->withCredentials();
        $entry=['final_agreement'=>true,'additional_answers'=>['q0'=>'Sample entry answer'],'ticket_key'=>$ticket['key'],'contact_name'=>'TEST ONLY representative','contact_email'=>'contestant@example.invalid','contact_number'=>'09000000000','attendee_ids'=>[$attendeeId],'coach_attendee_id'=>$coachId,'team_name'=>($counted||$correctionScenario)?'TEST ONLY team':null];
        if (!$internal && !$hasCoach && !$paid && !$documents && $scenario===null) {
            $this->postJson($base,array_replace($entry,['contact_number'=>'not a number']))->assertUnprocessable()->assertJsonValidationErrors('contact_number');
            $this->assertDatabaseCount('competition_registrations',0);
        }
        if(!$internal){
            if($scenario==='self') $entry['contact_email']=$p->email;
            $this->postJson($base,$entry)->assertUnprocessable()->assertJsonValidationErrors('email');
            $this->verifyRegistrationEmail('competition',$entry['contact_email']);
            $this->get($base)->assertOk()->assertSee('aria-label="I confirm that the competition entry details are accurate and acknowledge the Terms and Privacy Notice"',false)->assertDontSee('aria-label="I agree to the Terms and Privacy Notice"',false);
            if(!$hasCoach&&!$paid&&!$documents&&$scenario===null){$this->postJson($base,array_replace($entry,['final_agreement'=>false]))->assertUnprocessable()->assertJsonValidationErrors('final_agreement');$this->travel(61)->seconds();}
            if($scenario==='self'){
                $html=$this->get($base)->assertOk()->assertSee('Approved attendee confirmed:')->assertSee($p->full_name)->getContent();
                preg_match('/name="attendee_ids\[\]"[^>]*value="([^"]+)"/',$html,$selfMatch);
                self::assertArrayHasKey(1,$selfMatch);
                self::assertSame($attendeeId,html_entity_decode($selfMatch[1],ENT_QUOTES,'UTF-8'));
                $this->postJson($base,array_replace($entry,['attendee_ids'=>['ATT-IND-9999999']]))->assertUnprocessable()->assertJsonValidationErrors('attendee_ids');
            } else $this->get($base)->assertOk()->assertDontSee('Approved attendee confirmed:');
        }
        if (!$internal && !$hasCoach && !$paid && !$documents && $scenario===null) {
            // Old registration references, competition IDs and encrypted private codes are not congress IDs.
            $this->postJson($base,array_replace($entry,['attendee_ids'=>['ATT-COM-0001']]))->assertUnprocessable()->assertJsonValidationErrors('attendee_ids.0');
            $this->postJson($base,array_replace($entry,['attendee_ids'=>[$r->reference_code]]))->assertUnprocessable();
            $this->assertDatabaseCount('competition_registrations',0);
            $this->travel(61)->seconds();
        }
        $entry['attendee_ids']=[strtolower($attendeeId)];
        if($hasCoach){$this->postJson($base,array_replace($entry,['coach_attendee_id'=>null]))->assertUnprocessable();$this->postJson($base,array_replace($entry,['coach_attendee_id'=>$attendeeId]))->assertUnprocessable();$this->postJson($base,array_replace($entry,['attendee_ids'=>[$attendeeId],'coach_attendee_id'=>'ATT-COM-0001']))->assertUnprocessable();} else {$this->postJson($base,array_replace($entry,['coach_attendee_id'=>$attendeeId]))->assertUnprocessable();}
        if(!$paid||!$hasCoach)$this->postJson($base,array_replace($entry,['attendee_ids'=>[$attendeeId,'invalid']]))->assertUnprocessable();$this->postJson($base,array_replace($entry,['attendee_ids'=>['ATT-IND-9999999']]))->assertUnprocessable();if($paid){
            $payment=['payment_method_id'=>$this->method,'payment_reference'=>'COMPPAY001','payment_amount'=>'125.50'];
            $this->postJson($base,$entry)->assertUnprocessable()->assertJsonValidationErrors('payment_amount');
            $this->post($base,array_replace($entry,$payment,['payment_amount'=>'125.00','receipt'=>UploadedFile::fake()->image('competition.png',140,140)]),['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('payment_amount');
            unset($payment['payment_amount']);
            $this->post($base,$entry+$payment+['receipt'=>UploadedFile::fake()->image('competition.png',140,140)],['Accept'=>'application/json'])->assertRedirect($base);
        }elseif($documents||$internal){
            $this->postJson($base,$entry)->assertUnprocessable();
            $pdf=fn()=>UploadedFile::fake()->createWithContent('support.pdf',"%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n");
            $extra=$internal?['internal_reason'=>'TEST ONLY verified prior arrangement','acknowledged_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'evidence'=>$pdf()]:['document'=>$pdf(),'image'=>UploadedFile::fake()->image('support.png',80,80),'spreadsheet'=>UploadedFile::fake()->createWithContent('support.csv',"Name,Category\nTest,Student\n"),'drive_video'=>'https://drive.google.com/file/d/TEST_ONLY_FILE_12345/view?usp=sharing','sharing_confirmed'=>true,'permissions_confirmed'=>true];
            if($documents)$this->post($base,$entry+array_replace($extra,['image_1'=>UploadedFile::fake()->image('group.png',80,80),'drive_video_1'=>'https://drive.google.com/file/d/TEST_ONLY_FILE_67890/view','drive_video'=>'https://drive.google.com.evil.invalid/file/d/TEST_ONLY_FILE_12345/view']),['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('drive_video');
            if($documents){$extra['document']=$pdf();$extra['image']=UploadedFile::fake()->image('support.png',80,80);$extra['image_1']=UploadedFile::fake()->image('group.png',80,80);$extra['drive_video_1']='https://drive.google.com/file/d/TEST_ONLY_FILE_67890/view';$extra['spreadsheet']=UploadedFile::fake()->createWithContent('support.csv',"Name,Category\nTest,Student\n");}
            $this->post($base,$entry+$extra,['Accept'=>'application/json'])->assertRedirect($base);
        }else{$this->postJson($base,$entry)->assertRedirect($base);}
        $x=DB::table('competition_registrations')->sole();self::assertSame('Sample entry answer',json_decode($x->additional_fields,true)['custom_answers'][0]['answer']);self::assertStringStartsWith('ATT-COM-',$x->reference_code);self::assertSame($paid?12550:0,(int)$x->amount_due_centavos);$this->assertDatabaseHas('competition_members',['competition_registration_id'=>$x->id,'participant_id'=>$p->id,'registration_id'=>$r->id,'occupant_version'=>$p->occupant_version]);if($hasCoach)$this->assertDatabaseHas('competition_members',['competition_registration_id'=>$x->id,'participant_id'=>$coach->id,'member_role'=>'coach','occupant_version'=>$coach->occupant_version]);$this->assertDatabaseCount('competition_members',$hasCoach?2:1);$this->assertDatabaseCount('participants',$hasCoach?2:1);$this->assertDatabaseCount('registrations',$hasCoach?2:1);$this->assertDatabaseCount('qr_credentials',$hasCoach?2:1);$this->assertDatabaseCount('competition_policy_acknowledgments',2);
        if($internal){self::assertSame('internal',$x->source);self::assertSame($committee,(int)$x->encoded_by);$this->assertDatabaseHas('competition_policy_acknowledgments',['competition_registration_id'=>$x->id,'method'=>'documented','recorded_by'=>$committee]);$this->assertDatabaseHas('privacy_acknowledgments',['subject_reference'=>$x->public_id,'method'=>'documented','recorded_by'=>$committee]);}
        if($unifiedId)$this->assertDatabaseHas('privacy_acknowledgments',['subject_reference'=>$x->public_id,'privacy_policy_id'=>$unifiedId]);
        if($documents){$this->assertDatabaseCount('competition_submissions',6);$this->assertDatabaseHas('competition_submissions',['competition_registration_id'=>$x->id,'field_key'=>'image_1','kind'=>'image']);$this->assertDatabaseHas('competition_submissions',['competition_registration_id'=>$x->id,'field_key'=>'drive_video_1','kind'=>'drive_video']);$this->assertDatabaseHas('competition_submissions',['competition_registration_id'=>$x->id,'kind'=>'drive_video','review_status'=>'pending']);}

        $this->postJson($base.'/acknowledge',$agreement)->assertRedirect();
        $session=$this->app['session']->driver();$ticket=$session->get($sessionKey);$this->withCookie($session->getName(),$session->getId());
        $retry=array_replace($entry,['ticket_key'=>$ticket['key']]);
        if(!$internal&&$paid&&$counted){
            // Eight submission attempts have used the real one-minute rate limit.
            $this->postJson($base,$retry)->assertStatus(429);
            $this->assertDatabaseCount('competition_registrations',1);
            $this->travel(61)->seconds();
            $this->postJson($base,$retry)->assertUnprocessable()->assertJsonValidationErrors('email');
            // A fresh agreement needs fresh proof; then test duplicate member protection itself.
            $this->verifyRegistrationEmail('competition',$entry['contact_email']);
            $this->postJson($base,$retry)->assertUnprocessable()->assertJsonValidationErrors('attendee_ids');
        }else{
            $this->postJson($base,$retry)->assertUnprocessable();
        }
        $this->assertDatabaseCount('competition_registrations',1);
        if($correctionScenario){
            // Use the same real registration, payment, role and identity paths as the other scenarios.
            $newCodes=[];$newParticipants=[];
            $this->adminBrowser();
            for($n=2;$n<=3;$n++){
                $service=app(IndividualRegistration::class);$config=$service->configuration();self::assertNotNull($config);
                $new=$service->submit($this->details(['full_name'=>'TEST ONLY correction member '.$n,'email'=>'correction'.$n.'@example.invalid','payment_reference'=>'CORRECT00'.$n]),$service->ticket($config),UploadedFile::fake()->image('correction'.$n.'.png',128+$n,128));
                $newClaim=DB::table('payment_claims')->where('registration_id',$new->id)->sole();
                $this->postJson('/manage/registrations/'.$new->id.'/review',['claim_id'=>$newClaim->id,'decision'=>'approved','reason'=>'TEST ONLY payment verified','verified_reference'=>'CORRECT00'.$n,'verified_amount'=>'500.00','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i'),'confirmed'=>true])->assertRedirect();
                $np=DB::table('participants')->where('registration_id',$new->id)->sole();$newParticipants[]=$np->id;
                $newCodes[]=DB::table('attendee_identities')->where('participant_id',$np->id)->sole()->attendee_code;
            }
            $url='/manage/competitions/'.$x->id.'/roster-correction';$reviewUrl='/manage/competitions/'.$x->id.'/review';
            $this->postJson($url,[])->assertForbidden();
            $registrationActor=DB::table('users')->insertGetId(['name'=>'TEST ONLY registration committee','email'=>'correction-registration@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('edition_memberships')->insert(['user_id'=>$registrationActor,'congress_edition_id'=>$this->edition,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            $this->adminBrowser($registrationActor);$this->postJson($url,[])->assertForbidden();
            $this->adminBrowser($committee);
            $headers=['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
            $current=fn()=>$this->get('/manage/competitions',$headers)->assertOk()->json('props.entries.data.0');
            $before=$current();self::assertCount(1,$before['roster_members']);
            $pdf=fn()=>UploadedFile::fake()->createWithContent('amendment.pdf',"%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n");
            $data=['revision'=>$before['roster_revision'],'operation'=>'add','role'=>'contestant','attendee_code'=>$newCodes[0],'reason'=>'TEST ONLY authorized roster addition','confirmed'=>true];
            $submitCorrection=fn($body,$file=null)=>$this->post($url,$body+['evidence'=>$file??$pdf()],['Accept'=>'application/json']);
            if(in_array($scenario,['approved-amendment','paid-approved-amendment','paid-declined-amendment','amendment-reservation'],true)){
                $approval=['decision'=>'approved','confirmed'=>true,'documents_confirmed'=>true,'reason'=>'TEST ONLY original approved'];
                if($paid)$approval+=['payment_confirmed'=>true,'verified_reference'=>'COMPPAY001','verified_amount'=>'125.50','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i')];
                $this->postJson($reviewUrl,$approval)->assertRedirect('/manage/competitions');
                $original=DB::table('competition_registrations')->where('id',$x->id)->sole();
                $congressBefore=$this->congressRegistrationSnapshot();
                $this->assertCongressFacts(0);
                $before=$current();$old=$before['roster_members'][0]['id'];
                $amendUrl='/manage/competitions/'.$x->id.'/amendments';
                $data=array_replace($data,['revision'=>$before['roster_revision'],'operation'=>$paid?'add':'replace','old_member'=>$paid?null:$old]);
                $receipt=fn()=>UploadedFile::fake()->image('supplement.png',177,177);
                $payment=$paid?['payment_method_id'=>$this->method,'payment_reference'=>'TOPUP001','payment_amount'=>'125.50']:[];
                $submit=fn($body)=>$this->post($amendUrl,$body+$payment+['evidence'=>$pdf()]+($paid?['receipt'=>$receipt()]:[]),['Accept'=>'application/json']);
                $this->adminBrowser();$submit($data)->assertForbidden();
                $this->adminBrowser($registrationActor);$submit($data)->assertForbidden();
                $this->adminBrowser($committee);
                $submit(array_replace($data,['revision'=>str_repeat('0',64)]))->assertUnprocessable()->assertJsonValidationErrors('revision');
                $submit(array_replace($data,['attendee_code'=>'NOT-AN-ATTENDEE']))->assertUnprocessable()->assertJsonValidationErrors('attendee_code');
                $submit(array_replace($data,['confirmed'=>false]))->assertUnprocessable()->assertJsonValidationErrors('confirmed');
                if($scenario==='amendment-reservation'){
                    // The new IDs are stable identifiers; a pending reservation must still be rejected.
                    $reservedId=$newCodes[0];$availableId=$newCodes[1];
                }
                $submit($data)->assertRedirect('/manage/competitions');
                $a=DB::table('competition_amendments')->sole();
                $this->assertDatabaseHas('competition_amendments',['id'=>$a->id,'status'=>'pending','previous_due'=>$paid?12550:0,'proposed_due'=>$paid?25100:0]);
                self::assertEquals($original,DB::table('competition_registrations')->where('id',$x->id)->sole());
                $this->assertDatabaseCount('competition_members',1);self::assertSame(1,DB::table('competition_members')->whereNotNull('attendee_identity_id')->count());
                $this->assertDatabaseCount('competition_payment_allocations',$paid?1:0);
                self::assertEquals($congressBefore,$this->congressRegistrationSnapshot());
                $this->assertCongressFacts(0);
                $submit($data)->assertUnprocessable()->assertJsonValidationErrors('operation');
                $this->postJson($reviewUrl,$approval)->assertStatus(409);
                $decide=$amendUrl.'/'.$a->id.'/decision';
                if($scenario==='amendment-reservation'){
                    $this->travel(61)->seconds();
                    $this->postJson($base.'/acknowledge',$agreement)->assertRedirect($base);
                    $session=$this->app['session']->driver();$secondTicket=$session->get($sessionKey);self::assertIsArray($secondTicket);
                    $this->withCookie($session->getName(),$session->getId())->withCredentials();
                    $secondEntry=array_replace($entry,['ticket_key'=>$secondTicket['key'],'contact_email'=>'second-team@example.invalid','team_name'=>'TEST ONLY second team','attendee_ids'=>[$reservedId]]);
                    $this->verifyRegistrationEmail('competition',$secondEntry['contact_email']);
                    $beforeConflict=$this->competitionDecisionSnapshot();
                    $response=$this->postJson($base,$secondEntry)->assertUnprocessable()->assertJsonValidationErrors('attendee_ids');
                    self::assertStringContainsString('pending roster change',$response->json('errors.attendee_ids.0'));
                    self::assertEquals($beforeConflict,$this->competitionDecisionSnapshot());
                    // A different, unreserved attendee may register for the same event.
                    $this->postJson($base,array_replace($secondEntry,['attendee_ids'=>[$availableId]]))->assertRedirect($base);
                    $other=DB::table('competition_registrations')->where('public_id',$secondTicket['key'])->sole();
                    $this->assertDatabaseHas('competition_members',['competition_registration_id'=>$other->id,'participant_id'=>$newParticipants[1],'removed_at'=>null]);
                    $this->adminBrowser($committee);
                    $otherRow=collect($this->get('/manage/competitions',$headers)->assertOk()->json('props.entries.data'))->firstWhere('id',$other->id);
                    self::assertNotNull($otherRow);
                    $correction=['revision'=>$otherRow['roster_revision'],'operation'=>'add','role'=>'contestant','attendee_code'=>$newCodes[0],
                        'reason'=>'TEST ONLY authorized addition to second team','confirmed'=>true];
                    $otherUrl='/manage/competitions/'.$other->id.'/roster-correction';
                    $beforeConflict=$this->competitionDecisionSnapshot();
                    $response=$this->post($otherUrl,$correction+['evidence'=>$pdf()],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('attendee_code');
                    self::assertStringContainsString('pending roster change',$response->json('errors.attendee_code.0'));
                    self::assertEquals($beforeConflict,$this->competitionDecisionSnapshot());
                    // Once the original free proposal is declined, only the active roster remains reserved.
                    $this->postJson($decide,['decision'=>'rejected','reason'=>'TEST ONLY authorized decline','confirmed'=>true])->assertRedirect('/manage/competitions');
                    $this->assertDatabaseHas('competition_amendments',['id'=>$a->id,'status'=>'rejected','settlement_status'=>'none']);
                    self::assertEquals($original,DB::table('competition_registrations')->where('id',$x->id)->sole());
                    $this->post($otherUrl,$correction+['evidence'=>$pdf()],['Accept'=>'application/json'])->assertRedirect('/manage/competitions');
                    $this->assertDatabaseHas('competition_registrations',['id'=>$other->id,'status'=>'on_hold','amount_due_centavos'=>0]);
                    $this->assertDatabaseHas('competition_members',['competition_registration_id'=>$other->id,'participant_id'=>$newParticipants[0],'removed_at'=>null]);
                    $this->assertDatabaseCount('competition_members',3);
                    self::assertSame(1,DB::table('competition_members')->whereNotNull('attendee_identity_id')->count());
                    $this->assertDatabaseCount('competition_payment_allocations',0);
                    self::assertEquals($congressBefore,$this->congressRegistrationSnapshot());
                    $this->assertCongressFacts(0);
                    Mail::assertNothingSent();
                    return;
                }
                $decision=['decision'=>'approved','confirmed'=>true,'documents_confirmed'=>true,'reason'=>'TEST ONLY independently reviewed'];
                if($paid)$decision+=['payment_confirmed'=>true,'verified_reference'=>'TOPUP001','verified_amount'=>'125.50','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i')];
                $this->adminBrowser($registrationActor);$this->postJson($decide,$decision)->assertForbidden();
                $this->adminBrowser($committee);
                if($paid){
                    $this->postJson($decide,$decision)->assertUnprocessable()->assertJsonValidationErrors('decision');
                    $this->get($amendUrl.'/'.$a->id.'/receipt')->assertOk();
                    $second=DB::table('users')->insertGetId(['name'=>'TEST ONLY second reviewer','email'=>'amendment-reviewer@example.invalid','password'=>Hash::make('Integration-only!42'),'email_verified_at'=>now(),'account_type'=>'committee','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
                    DB::table('edition_memberships')->insert(['user_id'=>$second,'congress_edition_id'=>$this->edition,'committee_role'=>'competition_committee','is_active'=>true,'assigned_by'=>$this->admin,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
                    $this->adminBrowser($second);
                    $this->postJson($decide,array_replace($decision,['verified_amount'=>'125.00']))->assertUnprocessable()->assertJsonValidationErrors('verified_amount');
                    $this->postJson($decide,array_replace($decision,['verified_reference'=>'COMPPAY001']))->assertUnprocessable()->assertJsonValidationErrors('verified_amount');
                }
                // Exercise operational outbox with synthetic recipients, no QA allowlist and no worker.
                DB::table('edition_settings')->where('id',$this->setting)->update(['approval_email_enabled'=>true]);
                config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY',
                    'mail.default'=>'array','mail.mailers'=>['array'=>['transport'=>'array'],'brevo'=>['transport'=>'brevo','key'=>'TEST ONLY']],
                    'mail.operational.not_before'=>now()->utc()->subMinute()->format('Y-m-d\TH:i:s\Z'),'mail.qa'=>[]]);
                $failureDecision=$scenario==='paid-declined-amendment'
                    ? ['decision'=>'rejected','reason'=>'TEST ONLY declined supplemental request','confirmed'=>true]
                    : $decision;
                $beforeFailure=$this->competitionDecisionSnapshot();
                config(['mritcong-delivery.enabled'=>false]);
                try{
                    $this->postJson($decide,$failureDecision)->assertUnprocessable()->assertJsonValidationErrors('decision');
                    self::assertEquals($beforeFailure,$this->competitionDecisionSnapshot());
                    self::assertEquals($congressBefore,$this->congressRegistrationSnapshot());
                    $this->assertDatabaseHas('competition_amendments',['id'=>$a->id,'status'=>'pending']);
                }finally{config(['mritcong-delivery.enabled'=>true]);}
                if($scenario==='paid-declined-amendment'){
                    $reject=['decision'=>'rejected','reason'=>'TEST ONLY declined supplemental request','confirmed'=>true];
                    $this->postJson($decide,$reject)->assertRedirect('/manage/competitions');
                    $this->assertDatabaseHas('competition_amendments',['id'=>$a->id,'status'=>'rejected','settlement_status'=>'required']);
                    $this->assertDatabaseHas('competition_payment_claims',['id'=>$a->supplement_claim_id,'status'=>'on_hold']);
                    self::assertEquals($original,DB::table('competition_registrations')->where('id',$x->id)->sole());
                    $this->assertDatabaseCount('competition_payment_allocations',1);
                    $this->assertDatabaseCount('competition_members',1);
                    self::assertSame(1,DB::table('competition_members')->whereNotNull('attendee_identity_id')->count());
                    $mail=DB::table('email_messages')->sole();
                    $content=app(\App\Services\CongressDelivery::class)->content($mail);
                    self::assertStringContainsString('previous approved roster remains effective',$content['body']);
                    self::assertStringContainsString('authorized reconciliation',$content['body']);
                    self::assertStringNotContainsString($reject['reason'],$content['body']);
                    $submit($data)->assertUnprocessable()->assertJsonValidationErrors('operation');
                    $this->assertAmendmentWorkflow($congressBefore,[$p->id,...$newParticipants],[$p->id],12550,$committee,$registrationActor,$current());
                    Mail::assertNothingSent();return;
                }
                $file=DB::table('competition_submissions')->where('id',$a->evidence_submission_id)->sole();
                $valid=Storage::disk('local')->get($file->storage_path);
                Storage::disk('local')->put($file->storage_path,'tampered');
                $this->postJson($decide,$decision)->assertUnprocessable()->assertJsonValidationErrors('documents_confirmed');
                Storage::disk('local')->put($file->storage_path,$valid);
                $this->postJson($decide,$decision)->assertRedirect('/manage/competitions');
                $this->assertDatabaseHas('competition_amendments',['id'=>$a->id,'status'=>'approved']);
                $this->assertDatabaseHas('competition_registrations',['id'=>$x->id,'status'=>'approved','amount_due_centavos'=>$paid?25100:0,'approved_at'=>$original->approved_at]);
                self::assertSame($original->pricing_snapshot,DB::table('competition_registrations')->where('id',$x->id)->value('pricing_snapshot'));
                self::assertSame(2,DB::table('competition_members')->whereNotNull('attendee_identity_id')->count());
                $this->assertDatabaseCount('competition_payment_allocations',$paid?2:0);
                $this->assertDatabaseCount('participants',3);$this->assertDatabaseCount('attendee_identities',3);
                self::assertSame($paid?2:1,DB::table('competition_members')->whereNull('removed_at')->count());
                self::assertSame($paid?25100:0,(int)DB::table('competition_payment_allocations')->sum('amount_centavos'));
                self::assertEquals($congressBefore,$this->congressRegistrationSnapshot());
                $this->assertCongressFacts(0);
                $this->postJson($decide,$decision)->assertStatus(409);
                // Same-fee decline leaves the latest effective entry exactly unchanged.
                $next=$current();$new=DB::table('competition_registrations')->where('id',$x->id)->sole();
                $nextBody=['revision'=>$next['roster_revision'],'operation'=>'replace','old_member'=>$next['roster_members'][0]['id'],'attendee_code'=>$newCodes[1],'reason'=>'TEST ONLY second authorized change','confirmed'=>true,'evidence'=>$pdf()];
                $this->post($amendUrl,$nextBody,['Accept'=>'application/json'])->assertRedirect('/manage/competitions');
                $nextId=DB::table('competition_amendments')->max('id');
                $this->postJson($amendUrl.'/'.$nextId.'/decision',['decision'=>'rejected','reason'=>'TEST ONLY declined proposal','confirmed'=>true])->assertRedirect('/manage/competitions');
                self::assertEquals($new,DB::table('competition_registrations')->where('id',$x->id)->sole());
                self::assertSame(2,DB::table('competition_members')->whereNotNull('attendee_identity_id')->count());
                $this->assertDatabaseCount('email_messages',2);
                $notices=DB::table('email_messages')->orderBy('id')->get();
                self::assertNotSame($notices[0]->idempotency_key,$notices[1]->idempotency_key);
                $content=app(\App\Services\CongressDelivery::class)->content($notices[0]);
                self::assertStringContainsString('roster change was approved',$content['body']);
                self::assertStringNotContainsString($decision['reason'],$content['body']);
                $declined=app(\App\Services\CongressDelivery::class)->content($notices[1]);
                self::assertStringContainsString('previous approved roster remains effective',$declined['body']);
                $this->assertAmendmentWorkflow($congressBefore,[$p->id,...$newParticipants],$paid?[$p->id,$newParticipants[0]]:[$newParticipants[0]],$paid?25100:0,$committee,$registrationActor,$current());
                Mail::assertNothingSent();
                return;
            }
            if($paid){
                $claim=DB::table('competition_payment_claims')->where('competition_registration_id',$x->id)->sole();
                $submitCorrection($data)->assertUnprocessable()->assertJsonValidationErrors('operation');
                $this->assertDatabaseCount('competition_members',1);$this->assertDatabaseCount('competition_submissions',1);
                $this->assertDatabaseHas('competition_registrations',['id'=>$x->id,'status'=>'pending','amount_due_centavos'=>12550]);
                $this->assertDatabaseHas('competition_payment_claims',['id'=>$claim->id,'status'=>'pending','submitted_amount_centavos'=>12550]);
                $submitCorrection(array_replace($data,['operation'=>'replace','old_member'=>$before['roster_members'][0]['id'],'reason'=>'TEST ONLY same-fee replacement']))->assertRedirect('/manage/competitions');
                $this->assertDatabaseHas('competition_registrations',['id'=>$x->id,'status'=>'on_hold','amount_due_centavos'=>12550]);
                $this->assertDatabaseHas('competition_payment_claims',['id'=>$claim->id,'status'=>'pending','submitted_amount_centavos'=>12550]);
                $this->assertDatabaseCount('competition_payment_allocations',0);
                $this->assertDatabaseCount('competition_submissions',2);
                $this->assertDatabaseCount('competition_members',2);
                self::assertSame(0,DB::table('competition_members')->whereNotNull('attendee_identity_id')->count());
                $this->assertDatabaseCount('email_messages',0);Mail::assertNothingSent();
                return;
            }
            $submitCorrection(array_replace($data,['confirmed'=>false]))->assertUnprocessable()->assertJsonValidationErrors('confirmed');
            $submitCorrection(array_replace($data,['reason'=>'short']))->assertUnprocessable()->assertJsonValidationErrors('reason');
            $submitCorrection(array_replace($data,['revision'=>str_repeat('0',64)]))->assertUnprocessable()->assertJsonValidationErrors('revision');
            $submitCorrection(array_replace($data,['attendee_code'=>'ATT-NOT-FOUND']))->assertUnprocessable()->assertJsonValidationErrors('attendee_code');
            $submitCorrection(array_replace($data,['attendee_code'=>DB::table('attendee_identities')->where('participant_id',$p->id)->sole()->attendee_code]))->assertUnprocessable()->assertJsonValidationErrors('attendee_code');
            $submitCorrection($data,UploadedFile::fake()->image('not-pdf.png'))->assertUnprocessable()->assertJsonValidationErrors('evidence');
            $this->assertDatabaseCount('competition_members',1);$this->assertDatabaseCount('competition_submissions',0);
            $submitCorrection($data)->assertRedirect('/manage/competitions');
            $this->assertDatabaseHas('competition_registrations',['id'=>$x->id,'status'=>'on_hold','amount_due_centavos'=>0]);
            $afterAdd=$current();self::assertCount(2,$afterAdd['roster_members']);self::assertNotSame($before['roster_revision'],$afterAdd['roster_revision']);
            $submitCorrection($data)->assertUnprocessable()->assertJsonValidationErrors('revision');
            $submitCorrection(array_replace($data,['revision'=>$afterAdd['roster_revision'],'attendee_code'=>$newCodes[1]]))->assertUnprocessable()->assertJsonValidationErrors('operation');
            $old=$before['roster_members'][0]['id'];
            $replacement=array_replace($data,['revision'=>$afterAdd['roster_revision'],'operation'=>'replace','old_member'=>$old,'attendee_code'=>$newCodes[1],'reason'=>'TEST ONLY authorized roster replacement']);
            $submitCorrection(array_replace($replacement,['old_member'=>$old+10000]))->assertUnprocessable()->assertJsonValidationErrors('old_member');
            $submitCorrection($replacement)->assertRedirect('/manage/competitions');
            $this->assertDatabaseHas('competition_members',['id'=>$old,'removed_by'=>$committee,'removal_reason'=>$replacement['reason']]);
            self::assertNotNull(DB::table('competition_members')->where('id',$old)->value('removed_at'));
            $after=$current();self::assertCount(2,$after['roster_members']);self::assertCount(2,$after['roster_history']);
            self::assertSame(2,DB::table('audit_logs')->where('action','competition.roster_corrected')->where('actor_user_id',$committee)->count());
            $this->assertDatabaseCount('competition_members',3);$this->assertDatabaseCount('competition_policy_acknowledgments',2);
            $this->assertDatabaseCount('competition_payment_allocations',0);self::assertSame(0,DB::table('competition_members')->whereNotNull('attendee_identity_id')->count());
            $approval=['decision'=>'approved','confirmed'=>true,'documents_confirmed'=>true,'roster_revision'=>$afterAdd['roster_revision']];
            $this->postJson($reviewUrl,$approval)->assertUnprocessable()->assertJsonValidationErrors('decision');
            $approval['roster_revision']=$after['roster_revision'];
            $this->postJson($reviewUrl,array_replace($approval,['documents_confirmed'=>false]))->assertUnprocessable()->assertJsonValidationErrors('documents_confirmed');
            $evidence=DB::table('competition_submissions')->where('competition_registration_id',$x->id)->first();$bytes=Storage::disk('local')->get($evidence->storage_path);
            $this->get('/manage/competitions/'.$x->id.'/submission/'.$evidence->id)->assertOk();
            Storage::disk('local')->put($evidence->storage_path,'tampered');
            $this->postJson($reviewUrl,$approval)->assertUnprocessable()->assertJsonValidationErrors('documents_confirmed');
            Storage::disk('local')->put($evidence->storage_path,$bytes);
            $this->postJson($reviewUrl,$approval)->assertRedirect('/manage/competitions');
            $this->assertDatabaseHas('competition_registrations',['id'=>$x->id,'status'=>'approved']);
            self::assertEqualsCanonicalizing($newParticipants,DB::table('competition_members')->where('competition_registration_id',$x->id)->whereNull('removed_at')->pluck('participant_id')->all());
            self::assertSame(2,DB::table('competition_members')->whereNotNull('attendee_identity_id')->count());
            $this->assertDatabaseCount('participants',3);$this->assertDatabaseCount('attendee_identities',3);
            $submitCorrection($replacement)->assertStatus(409);$this->assertDatabaseCount('competition_members',3);
            self::assertSame(2,DB::table('competition_submissions')->where('review_status','verified')->count());
            $this->assertDatabaseCount('email_messages',0);Mail::assertNothingSent();
            return;
        }
        $this->adminBrowser();$decision=['decision'=>'approved','confirmed'=>true,'reason'=>'TEST ONLY mechanics verified'];$this->postJson('/manage/competitions/'.$x->id.'/review',$decision)->assertForbidden();$this->adminBrowser($committee);
        if($paid){
            $claim=DB::table('competition_payment_claims')->sole();$file=DB::table('competition_submissions')->sole();self::assertSame('pending',$claim->status);self::assertSame(12550,(int)$claim->submitted_amount_centavos);Storage::disk('local')->assertExists($file->storage_path);
            $this->get('/manage/competitions/'.$x->id.'/receipt')->assertOk()->assertHeader('Content-Type','application/octet-stream');
            $this->postJson('/manage/competitions/'.$x->id.'/review',$decision)->assertUnprocessable()->assertJsonValidationErrors('payment_confirmed');
            $paymentDecision=['payment_confirmed'=>true,'verified_reference'=>'COMPPAY001','verified_amount'=>'125.50','verified_paid_at'=>now()->setTimezone('Asia/Manila')->subMinute()->format('Y-m-d\TH:i')];
            $this->postJson('/manage/competitions/'.$x->id.'/review',$decision+array_replace($paymentDecision,['verified_amount'=>'125.00']))->assertUnprocessable()->assertJsonValidationErrors('verified_amount');
            $this->postJson('/manage/competitions/'.$x->id.'/review',$decision+array_replace($paymentDecision,['verified_reference'=>'TESTONLY001']))->assertUnprocessable()->assertJsonValidationErrors('verified_reference');
            $original=Storage::disk('local')->get($file->storage_path);Storage::disk('local')->put($file->storage_path,'tampered');
            $this->postJson('/manage/competitions/'.$x->id.'/review',$decision+$paymentDecision)->assertUnprocessable()->assertJsonValidationErrors('payment_confirmed');
            Storage::disk('local')->put($file->storage_path,$original);
            $this->assertDatabaseCount('competition_payment_allocations',0);
            $decision+=$paymentDecision;
        }
        if($documents||$internal){$doc=DB::table('competition_submissions')->where('competition_registration_id',$x->id)->where('kind',$internal?'evidence':'document')->sole();$this->get('/manage/competitions/'.$x->id.'/submission/'.$doc->id)->assertOk()->assertHeader('Content-Type','application/octet-stream');$this->get('/manage/competitions/'.($x->id+10000).'/submission/'.$doc->id)->assertNotFound();$this->postJson('/manage/competitions/'.$x->id.'/review',$decision)->assertUnprocessable()->assertJsonValidationErrors('documents_confirmed');$original=Storage::disk('local')->get($doc->storage_path);Storage::disk('local')->put($doc->storage_path,'tampered');$decision['documents_confirmed']=true;$this->postJson('/manage/competitions/'.$x->id.'/review',$decision)->assertUnprocessable()->assertJsonValidationErrors('documents_confirmed');Storage::disk('local')->put($doc->storage_path,$original);}
        if($documents){$image=DB::table('competition_submissions')->where('competition_registration_id',$x->id)->where('field_key','image_1')->sole();$this->get('/manage/competitions/'.$x->id.'/submission/'.$image->id.'?preview=1')->assertOk()->assertHeader('Content-Type','image/png')->assertHeader('X-Content-Type-Options','nosniff');}
        $notice=$mode==='none'&&!$paid&&!$documents&&!$internal;
        if($notice){
            DB::table('congress_editions')->where('id',$this->edition)->update(['slug'=>'qa-competition-notice']);
            DB::table('edition_settings')->where('id',$this->setting)->update(['approval_email_enabled'=>true]);
            config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY',
                'mail.default'=>'array','mail.mailers'=>['array'=>['transport'=>'array'],'brevo'=>['transport'=>'brevo','key'=>'TEST ONLY']],
                'mail.qa'=>['enabled'=>true,'edition_slug'=>'qa-competition-notice','recipients'=>$x->contact_email,'not_before'=>now()->utc()->subMinute()->format('Y-m-d\TH:i:s\Z')]]);
        }
        if($scenario==='reject'){$decision['decision']='rejected';$decision['reason']='TEST ONLY roster member not yet confirmed; wait for congress confirmation.';}
        $this->postJson('/manage/competitions/'.$x->id.'/review',$decision)->assertRedirect();
        $dashHeaders=['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $compQuery=http_build_query(['comp_contests'=>[(string)$x->competition_id],'comp_schools'=>[(string)$x->institution_id],'comp_statuses'=>[$decision['decision']]]);
        $this->get('/dashboard?'.$compQuery,$dashHeaders)->assertOk()->assertJsonPath('props.competitionCharts.matching',1)->assertJsonPath('props.competitionCharts.statuses.0.status',$decision['decision'])->assertJsonPath('props.competitionCharts.statuses.0.total',1)->assertJsonPath('props.competitionMetrics.entries',1)->assertJsonPath('props.competitionMetrics.approvedParticipants',$decision['decision']==='approved'?1:0)->assertJsonPath('props.competitionCharts.contestStatuses.0.status',$decision['decision'])->assertJsonPath('props.workspace.competitions.0.id',(int)$x->competition_id)->assertJsonPath('props.attendeeAnalytics',null);
        $this->get('/dashboard?comp_statuses[]=pending',$dashHeaders)->assertOk()->assertJsonPath('props.competitionCharts.matching',0)->assertJsonPath('props.competitionCharts.members',[])->assertJsonPath('props.competitionMetrics.entries',1);
        $this->getJson('/dashboard?comp_formats[]=invalid')->assertUnprocessable();

        if($notice){
            $mail=DB::table('email_messages')->sole();self::assertSame('competition_'.$decision['decision'],$mail->kind);self::assertSame($x->contact_email,$mail->recipient_email);
            $content=app(\App\Services\CongressDelivery::class)->content($mail);self::assertStringContainsString($x->reference_code,$content['body']);self::assertArrayNotHasKey('bytes',$content);if($scenario==='reject')self::assertStringContainsString($decision['reason'],$content['body']);
            $this->assertDatabaseHas('email_messages',['id'=>$mail->id,'status'=>'pending']);
        }
        if($documents||$internal)$this->assertDatabaseHas('competition_submissions',['id'=>$doc->id,'review_status'=>'verified']);
        $csv=$this->get('/manage/competitions/export')->assertOk()->streamedContent();self::assertStringContainsString($x->reference_code,$csv);
        $filteredCsv=$this->get('/manage/competitions/export?competition='.$x->competition_id.'&institution='.$x->institution_id)->assertOk()->streamedContent();
        self::assertStringContainsString($x->reference_code,$filteredCsv);
        $dashboardResponse=$this->get('/manage/competitions/export?'.$compQuery.'&columns[]=Reference')->assertOk();
        DB::flushQueryLog();DB::enableQueryLog();
        try {$dashboardCsv=$dashboardResponse->streamedContent();self::assertCount(1,DB::getQueryLog());}
        finally {DB::disableQueryLog();DB::flushQueryLog();}
        self::assertSame(['Reference',$x->reference_code],preg_split('/\r?\n/',trim($dashboardCsv)));
        $this->get('/manage/competitions/export?'.$compQuery.'&format=print&columns[]=Reference')->assertOk()->assertSee($x->reference_code)->assertDontSee('<th scope="col">Members</th>',false);
        $this->get('/manage/competitions/export?'.$compQuery.'&format=xlsx')->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get('/manage/competitions/export?comp_formats[]=invalid')->assertStatus(422);
        $this->get('/manage/competitions/export?columns[]=contact_email')->assertStatus(422);
        $this->get('/manage/competitions/export?edition='.($this->edition+1))->assertForbidden();
        $excludedCsv=$this->get('/manage/competitions/export?competition='.($x->competition_id+1))->assertOk()->streamedContent();
        self::assertStringNotContainsString($x->reference_code,$excludedCsv);

        $identities=DB::table('competition_members as m')->join('attendee_identities as ai','ai.id','=','m.attendee_identity_id')->where('m.competition_registration_id',$x->id)->get(['ai.attendee_code','ai.participant_id','ai.occupant_version','m.participant_id as member_participant','m.occupant_version as member_version']);
        self::assertCount($decision['decision']==='approved'?($hasCoach?2:1):0,$identities);
        foreach($identities as $identity){self::assertMatchesRegularExpression('/^ATT-(IND|BLK)-[0-9]{4,}$/D',$identity->attendee_code);self::assertSame((int)$identity->participant_id,(int)$identity->member_participant);self::assertSame((int)$identity->occupant_version,(int)$identity->member_version);self::assertStringContainsString($identity->attendee_code,$csv);}
        self::assertSame($hasCoach?2:1,DB::table('attendee_identities')->count());
        if($paid){$this->assertDatabaseHas('competition_payment_claims',['id'=>$claim->id,'status'=>'verified']);$this->assertDatabaseHas('competition_submissions',['id'=>$file->id,'review_status'=>'verified']);$this->assertDatabaseHas('competition_payment_allocations',['competition_registration_id'=>$x->id,'amount_centavos'=>12550]);$this->assertDatabaseCount('payment_transactions',$hasCoach?3:2);$this->assertDatabaseCount('payment_allocations',$hasCoach?2:1);}else{$this->assertDatabaseCount('competition_payment_claims',0);$this->assertDatabaseCount('competition_payment_allocations',0);}$this->assertDatabaseHas('competition_registrations',['id'=>$x->id,'status'=>$decision['decision']]);$this->postJson('/manage/competitions/'.$x->id.'/review',$decision)->assertStatus(409);$this->assertDatabaseCount('participants',$hasCoach?2:1);
    }
}
