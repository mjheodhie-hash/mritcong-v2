<?php
namespace App\Http\Controllers;

use App\Services\CertificatePdf;
use App\Services\IndividualAttendance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

final class CertificateController extends Controller
{
    private function current(bool $lock=false): ?object {return app(IndividualAttendance::class)->current($lock);}
    private function template(int $edition): ?object {return DB::table('certificate_templates')->where('congress_edition_id',$edition)->where('status','published')->first();}
    private function enabled(int $edition): bool {return (bool)DB::table('edition_settings')->where('congress_edition_id',$edition)->where('status','published')->value('certificate_generation_enabled');}
    private function lockActor(Request $r): void {abort_unless(DB::table('users')->where('id',$r->user()->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(),403);}
    private function staff(Request $r,?object $e,string $ability): void {abort_unless($r->user()->can('mritcong.admin')||($e&&$r->user()->can('mritcong.certificate.'.$ability,$e->id)),403);}
    private function audit(Request $r,int $edition,string $action,string $subject,int $id,?string $reason): void {DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$edition,'actor_user_id'=>$r->user()->id,'actor_type'=>'personnel','actor_role'=>$r->user()->account_type,'module'=>'certificates','action'=>$action,'subject_type'=>$subject,'subject_id'=>(string)$id,'result'=>'success','reason'=>$reason,'occurred_at'=>now()]);}
    private function noStore($response) {return $response->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer')->header('X-Robots-Tag','noindex, nofollow');}
    private function valid(object $c): bool {return app(\App\Services\CertificateIssuance::class)->valid($c);}
    private function bytes(object $c): string {abort_unless($this->valid($c)&&$c->disk==='local'&&Storage::disk('local')->exists($c->storage_path),404);$bytes=Storage::disk('local')->get($c->storage_path);abort_unless(is_string($bytes)&&hash_equals($c->file_sha256,hash('sha256',$bytes)),409,'Certificate file integrity check failed.');return $bytes;}
    public function index(Request $r) {
        $e=$this->current();$this->staff($r,$e,'view');$t=$e?$this->template($e->id):null;
        $filters=\App\Services\ManagementList::filters($r,['not_issued','pending','generating','failed','issued']);
        $rows=$e?\App\Services\ManagementList::apply(DB::table('evaluation_submissions as s')->join('participants as p','p.id','=','s.participant_id')->join('registrations as r','r.id','=','s.registration_id')->join('attendance_records as a','a.id','=','s.attendance_record_id')->leftJoin('certificates as c',function($j){$j->on('c.participant_id','=','p.id')->whereNull('c.revoked_at');})->where('s.congress_edition_id',$e->id)->where('r.status','approved')->where('p.status','active')->whereColumn('s.occupant_version','p.occupant_version')->whereNull('s.voided_at')->whereNull('a.voided_at')->select('p.id','p.full_name','s.preferred_certificate_name','r.reference_code', 'c.id as certificate_id','c.status',DB::raw("(SELECT status FROM email_messages em WHERE em.certificate_id=c.id AND em.kind='certificate_issued' ORDER BY em.id DESC LIMIT 1) AS email_status"))->orderBy('p.id'),$filters,['p.full_name','s.preferred_certificate_name','r.reference_code'],'p.full_name','p.id',fn($q,$s)=>$s==='not_issued'?$q->whereNull('c.id'):$q->where('c.status',$s))->paginate(25)->withQueryString():null;
        return Inertia::render('admin/certificates',['edition'=>$e?->title,'template'=>$t?->title,'version'=>$t?->version??0,'layout'=>CertificatePdf::layout($t?json_decode($t->layout,true,512,JSON_THROW_ON_ERROR):[]),'enabled'=>$e?$this->enabled($e->id):false,'admin'=>$r->user()->can('mritcong.admin'),'rows'=>$rows,'listFilters'=>$filters,]);
    }
    public function publish(Request $r) {
        $v=$r->validate(['title'=>'required|string|max:200','artwork'=>'required|file|mimes:jpg,jpeg|max:8192','expected_version'=>'required|integer|min:0','confirmed'=>'accepted','name_center_x'=>'sometimes|required|integer','name_baseline_y'=>'sometimes|required|integer','name_max_width'=>'sometimes|required|integer','name_font_size'=>'sometimes|required|integer','name_color'=>'sometimes|required|string']);
        try{$layout=CertificatePdf::layout($v);}catch(\InvalidArgumentException $ex){throw \Illuminate\Validation\ValidationException::withMessages(['name_center_x'=>$ex->getMessage()]);}
        $art=file_get_contents($r->file('artwork')->getRealPath());$size=@getimagesizefromstring($art);abort_unless($size&&$size[2]===IMAGETYPE_JPEG&&($size['channels']??0)===3&&$size[0]>=1440&&$size[0]<=4000&&abs($size[0]/$size[1]-16/9)<0.005,422,'Upload a high-resolution 16:9 RGB JPEG.');
        $path='certificate-artwork/'.Str::uuid().'.jpg';$disk=Storage::disk('local');
        try{DB::transaction(function()use($r,$v,$art,$path,$disk,$layout){$this->lockActor($r);abort_unless($r->user()->can('mritcong.admin'),403);$e=$this->current(true);abort_unless($e,409);$hash=hash('sha256',$art);
            abort_if($hash==='520e7e31e59049bad72963de73c26a73bf9aa3a4fb3eb353723e6a08cfe7297b'&&((int)$e->edition_number!==8||(int)$e->year!==2026),422,'The supplied official artwork belongs to the eighth congress only.');
            abort_if($hash==='905cc342b02c8c5800cff12bacd21a138fe1ca0140f1d8d8c7f50a3ebf6636b3'&&config('database.connections.pgsql.database')!=='mritcong_demo',422,'Demo artwork may only be published in the isolated demonstration database.');
            $old=$this->template($e->id);abort_unless((int)($old?->version??0)===(int)$v['expected_version'],409,'Template changed. Reload.');$next=(int)DB::table('certificate_templates')->where('congress_edition_id',$e->id)->max('version')+1;
            abort_unless($disk->put($path,$art),500,'Could not store artwork.');if($old)DB::table('certificate_templates')->where('id',$old->id)->update(['status'=>'retired','retired_at'=>now(),'updated_at'=>now()]);
            $id=DB::table('certificate_templates')->insertGetId(['congress_edition_id'=>$e->id,'version'=>$next,'title'=>$v['title'],'disk'=>'local','artwork_path'=>$path,'artwork_sha256'=>$hash,'page_width_points'=>720,'page_height_points'=>405,'layout'=>json_encode($layout,JSON_THROW_ON_ERROR),'status'=>'published','created_by'=>$r->user()->id,'published_by'=>$r->user()->id,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);$this->audit($r,$e->id,'certificate.template_published','certificate_template',$id,null);
        });}catch(\Throwable $ex){$disk->delete($path);throw $ex;}\App\Services\WorkspaceNotice::success('Certificate artwork and layout published.');
        return back(303);
    }
    public function issue(Request $r,int $participant) {
        $v=$r->validate(['confirmed'=>'accepted','reason'=>'required|string|max:1000']);
        app(\App\Services\CertificateIssuance::class)->issue($participant,$r->user(),$v['reason']);
        \App\Services\WorkspaceNotice::success('Certificate issuance completed. Check the delivery status separately.');
        return back(303);
    }
    public function resend(Request $r,int $certificate) {
        $v=$r->validate(['confirmed'=>'accepted','reason'=>'required|string|max:500']);
        DB::transaction(function()use($r,$certificate,$v){
            $this->lockActor($r);$e=$this->current(true);abort_unless($e,409);$this->staff($r,$e,'support');
            $cert=DB::table('certificates')->where('id',$certificate)->where('congress_edition_id',$e->id)->where('status','issued')->whereNull('revoked_at')->lockForUpdate()->first();abort_unless($cert,404);
            $this->bytes($cert);app(\App\Services\CongressDelivery::class)->resendCertificate($e,$cert,$r->user()->id,trim($v['reason']));
            $this->audit($r,$e->id,'certificate.email_requested','certificate',$cert->id,trim($v['reason']));
        });\App\Services\WorkspaceNotice::success('Certificate email queued. Check its delivery status separately.');return back(303);
    }
    public function download(Request $r,int $certificate) {$e=$this->current();$this->staff($r,$e,'view');abort_unless($e,404);$c=DB::table('certificates')->where('id',$certificate)->where('congress_edition_id',$e->id)->first();abort_unless($c,404);return $this->pdf($c);}
    private function pdf(object $c) {return $this->noStore(response($this->bytes($c),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$c->reference_code.'.pdf"','X-Content-Type-Options'=>'nosniff']));}
    public function personal(Request $r) {$id=$r->session()->get('evaluation.access_id');abort_unless($id,403);$a=DB::table('participant_access_credentials')->where('id',$id)->where('purpose','evaluation')->whereNull('revoked_at')->where('expires_at','>',now())->first();abort_unless($a,403);$c=DB::table('certificates')->where('participant_id',$a->participant_id)->where('registration_id',$a->registration_id)->where('occupant_version',$a->occupant_version)->where('status','issued')->first();abort_unless($c,404);
        $response=$this->pdf($c); // Only record a successful, integrity-checked personal PDF response.
        if($r->isMethod('GET')) DB::transaction(function()use($c){
            $locked=DB::table('certificates')->where('id',$c->id)->where('status','issued')->whereNull('revoked_at')->lockForUpdate()->first();
            abort_unless($locked&&$this->valid($locked),404);
            $record=DB::table('audit_logs')->where('congress_edition_id',$c->congress_edition_id)->where('subject_type','certificate')->where('subject_id',(string)$c->id)->where('action','certificate.personal_pdf_requested')->where('actor_type','public')->where('result','success');
            if(!$record->exists()) DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$c->congress_edition_id,'actor_type'=>'public','module'=>'certificates','action'=>'certificate.personal_pdf_requested','subject_type'=>'certificate','subject_id'=>(string)$c->id,'result'=>'success','occurred_at'=>now()]);
        });
        return $response;
    }
    public function revoke(Request $r,int $certificate) {$v=$r->validate(['password'=>'required|current_password','confirmed'=>'accepted','reason'=>'required|string|max:1000']);DB::transaction(function()use($r,$v,$certificate){$this->lockActor($r);abort_unless($r->user()->can('mritcong.admin'),403);$e=$this->current(true);abort_unless($e,409);$c=DB::table('certificates')->where('congress_edition_id',$e->id)->where('id',$certificate)->where('status','issued')->lockForUpdate()->first();abort_unless($c,404);DB::table('certificates')->where('id',$c->id)->update(['status'=>'revoked','revoked_at'=>now(),'revoked_by'=>$r->user()->id,'revocation_reason'=>$v['reason'],'updated_at'=>now()]);$this->audit($r,$e->id,'certificate.revoked','certificate',$c->id,$v['reason']);});\App\Services\WorkspaceNotice::success('Certificate revoked.');
        return back(303);}
    public function verify(Request $r) {$result=null;if($r->isMethod('post')){$v=$r->validate(['code'=>'required|regex:/\A[a-f0-9]{64}\z/D']);$c=DB::table('certificates')->where('verification_token_hash',hash('sha256',$v['code']))->first();$result=['valid'=>false];if($c&&$this->valid($c)){try{$this->bytes($c);$result=['valid'=>true,'reference'=>$c->reference_code,'edition'=>DB::table('congress_editions')->where('id',$c->congress_edition_id)->value('title')];}catch(\Symfony\Component\HttpKernel\Exception\HttpException $ex){}}}return $this->noStore(response()->view('public.certificate-verify',['result'=>$result]));}
}
