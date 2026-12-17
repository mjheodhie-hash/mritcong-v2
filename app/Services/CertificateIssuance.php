<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** One issuance path for staff and completed evaluations. System actions have no fabricated actor. */
final class CertificateIssuance
{
    public function eligible(int $edition,int $participant): ?object {
        return DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')->join('evaluation_submissions as s',function($j){$j->on('s.participant_id','=','p.id')->on('s.registration_id','=','r.id')->on('s.occupant_version','=','p.occupant_version');})->join('attendance_records as a','a.id','=','s.attendance_record_id')->where('r.congress_edition_id',$edition)->where('r.status','approved')->where('p.id',$participant)->where('p.status','active')->whereRaw('(NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL)')->whereNull('s.voided_at')->whereNull('a.voided_at')->whereColumn('a.occupant_version','p.occupant_version')->select('p.id','p.full_name','s.preferred_certificate_name','p.registration_id','p.occupant_version','s.id as submission_id','r.reference_code','r.kind','p.participant_code')->first();
    }
    public function valid(object $c): bool {$p=$this->eligible($c->congress_edition_id,$c->participant_id);return $c->status==='issued'&&$p&&(int)$p->occupant_version===(int)$c->occupant_version&&(int)$p->submission_id===(int)$c->evaluation_submission_id;}
    public function issue(int $participant, ?User $actor = null, ?string $reason = null, ?int $submission = null, ?int $edition = null, ?int $expectedOccupant = null, ?int $expectedSubmission = null): void
    {
        abort_unless($actor || ($submission && $edition),403);
        $path='certificates/'.Str::uuid().'.pdf';$disk=Storage::disk('local');
        try { DB::transaction(function()use($actor,$reason,$participant,$submission,$edition,$expectedOccupant,$expectedSubmission,$path,$disk){
            if($actor) abort_unless(DB::table('users')->where('id',$actor->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(),403);
            $e=app(IndividualAttendance::class)->current(true);abort_unless($e,409);
            if($actor) {
                abort_unless($actor->can('mritcong.admin')||$actor->can('mritcong.certificate.support',$e->id),403);
                abort_if($edition!==null && (int)$e->id!==$edition,409,'Congress changed. Refresh the list.');
            }
            elseif((int)$e->id!==$edition) return;
            $s=DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->first();
            if(!$actor && (!$s || !$s->certificate_generation_enabled)) return;
            abort_unless($s && $s->certificate_generation_enabled,409,'Certificate issuance is disabled.');
            $t=DB::table('certificate_templates')->where('congress_edition_id',$e->id)->where('status','published')->first();
            abort_unless($t,409,'Publish artwork first.');
            $deliver=(bool)$s->certificate_delivery_enabled;
            abort_if($deliver&&!app(CongressDelivery::class)->ready(),409,'Certificate delivery is not ready.');
            $p=$this->eligible($e->id,$participant);abort_unless($p,409,'Approval, attendance and evaluation are required.');
            abort_if(($expectedOccupant!==null && (int)$p->occupant_version!==$expectedOccupant) || ($expectedSubmission!==null && (int)$p->submission_id!==$expectedSubmission),409,'Attendee or evaluation changed. Refresh the list.');
            if ($actor===null) {
                if ((int)$p->submission_id!==$submission || DB::table('certificates')->where('participant_id',$participant)->exists()) return;
            }$existing=DB::table('certificates')->where('participant_id',$participant)->whereNull('revoked_at')->first();if($existing){abort_unless($this->valid($existing),409,'Existing certificate needs review.');return;}
            abort_unless($t->disk==='local'&&$disk->exists($t->artwork_path),409,'Artwork missing.');$art=$disk->get($t->artwork_path);abort_unless(is_string($art)&&hash_equals($t->artwork_sha256,hash('sha256',$art)),409,'Artwork integrity check failed.');$version=(int)DB::table('certificates')->where('participant_id',$participant)->max('version')+1;$ref='CERT-'.($p->kind==='bulk'?$p->participant_code:$p->reference_code).'-V'.$version;$token=bin2hex(random_bytes(32));
            try{$bytes=CertificatePdf::render($art,$p->preferred_certificate_name??$p->full_name,$ref,$token,json_decode($t->layout,true,512,JSON_THROW_ON_ERROR));}catch(\InvalidArgumentException $ex){abort(422,$ex->getMessage());}abort_unless($disk->put($path,$bytes),500,'Could not store certificate.');
            $id=DB::table('certificates')->insertGetId(['public_id'=>(string)Str::uuid(),'reference_code'=>$ref,'congress_edition_id'=>$e->id,'registration_id'=>$p->registration_id,'participant_id'=>$p->id,'occupant_version'=>$p->occupant_version,'evaluation_submission_id'=>$p->submission_id,'certificate_template_id'=>$t->id,'version'=>$version,'recipient_name'=>$p->preferred_certificate_name??$p->full_name,'render_snapshot'=>$t->layout,'verification_token_hash'=>hash('sha256',$token),'verification_token_ciphertext'=>Crypt::encryptString($token),'status'=>'issued','disk'=>'local','storage_path'=>$path,'file_sha256'=>hash('sha256',$bytes),'file_size_bytes'=>strlen($bytes),'generation_attempts'=>1,'last_attempt_at'=>now(),'issued_at'=>now(),'requested_by'=>$actor?->id,'created_at'=>now(),'updated_at'=>now()]);DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_user_id'=>$actor?->id,'actor_type'=>$actor?'personnel':'system','actor_role'=>$actor?->account_type?->value,'module'=>'certificates','action'=>'certificate.issued','subject_type'=>'certificate','subject_id'=>(string)$id,'result'=>'success','reason'=>$reason??'Automatically generated after completed evaluation.','occurred_at'=>now()]);
            if($deliver)app(CongressDelivery::class)->certificate($id,$actor?->id);
        }); } catch(\Throwable $ex) { $disk->delete($path);throw $ex; }
    }
}
