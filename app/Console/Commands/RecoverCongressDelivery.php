<?php
namespace App\Console\Commands;

use App\Services\CongressDelivery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecoverCongressDelivery extends Command
{
    protected $signature='mritcong:delivery:recover {--apply : Apply authorized recovery}';
    protected $description='Inspect or recover congress email outbox; never retry ambiguous provider sends';
    public function handle(CongressDelivery $service): int
    {
        $base=DB::table('email_messages')->whereIn('kind',['registration_approved','certificate_issued','password_reset','registration_rejected','competition_approved','competition_rejected', 'email_verification','bulk_member_verification']);
        $this->info('Delivery readiness: '.($service->ready()?'ready':'not ready'));
        foreach(['pending','sending','accepted','uncertain','cancelled','failed'] as $s)$this->info($s.': '.(clone $base)->where('status',$s)->count());
        if(!$this->option('apply'))return self::SUCCESS;
        if(!$this->confirm('Apply authorized outbox recovery?'))return self::FAILURE;
        DB::transaction(function()use($base){
            $ids=(clone $base)->where('status','sending')->where('lease_expires_at','<=',now())->lockForUpdate()->pluck('id');
            DB::table('email_delivery_attempts')->whereIn('email_message_id',$ids)->where('status','started')->update(['status'=>'uncertain','finished_at'=>now(),'error_code'=>'worker_lease_expired','retryable'=>false]);
            (clone $base)->whereIn('id',$ids)->update(['status'=>'uncertain','lease_token'=>null,'lease_expires_at'=>null,'payload_ciphertext'=>null,'payload_purged_at'=>now(),'last_error_code'=>'worker_lease_expired','updated_at'=>now()]);
            (clone $base)->where('status','pending')->where('expires_at','<=',now())->update(['status'=>'cancelled','cancelled_at'=>now(),'payload_ciphertext'=>null,'payload_purged_at'=>now(),'updated_at'=>now()]);
        });
        if(!$service->ready())return self::SUCCESS;
        (clone $base)->where('status','pending')->where('available_at','<=',now())->orderBy('id')->chunkById(100,function($rows)use($service){foreach($rows as $row)$service->queue($row->id);});
        return self::SUCCESS;
    }
}
