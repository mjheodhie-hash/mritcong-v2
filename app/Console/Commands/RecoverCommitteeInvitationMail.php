<?php

namespace App\Console\Commands;

use App\Services\CommitteeInvitations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecoverCommitteeInvitationMail extends Command
{
    protected $signature = 'mritcong:invitations:recover {--apply : Apply recovery and queue eligible pending messages}';
    protected $description = 'Inspect or recover committee invitation email outbox (never retry ambiguous SMTP delivery)';

    public function handle(CommitteeInvitations $service): int
    {
        $base = DB::table('email_messages')->where('kind', 'committee_invitation');
        $this->info('Pending: '.(clone $base)->where('status','pending')->count());
        $this->info('Expired sending leases: '.(clone $base)->where('status','sending')->where('lease_expires_at','<=',now())->count());
        if (!$this->option('apply')) { $this->info('Preview only. No changes.'); return self::SUCCESS; }
        if (!$this->confirm('Apply authorized invitation outbox recovery?')) return self::FAILURE;
        DB::transaction(function () use ($base) {
            $now = now();
            $ids = (clone $base)->where('status','sending')->where('lease_expires_at','<=',$now)->lockForUpdate()->pluck('id');
            DB::table('email_delivery_attempts')->whereIn('email_message_id',$ids)->where('status','started')->update([
                'status'=>'uncertain','finished_at'=>$now,'retryable'=>false,'error_code'=>'worker_lease_expired',
            ]);
            (clone $base)->whereIn('id',$ids)->update(['status'=>'uncertain','lease_token'=>null,'lease_expires_at'=>null,
                'last_error_code'=>'worker_lease_expired','payload_ciphertext'=>null,'payload_purged_at'=>$now,'updated_at'=>$now]);
            (clone $base)->where('status','pending')->where('expires_at','<=',$now)->update([
                'status'=>'cancelled','cancelled_at'=>$now,'payload_ciphertext'=>null,'payload_purged_at'=>$now,'updated_at'=>$now,
            ]);
        });
        if (!$service->readiness()['ready']) { $this->warn('Issuance not ready. No messages queued.'); return self::SUCCESS; }
        $ids = (clone $base)->where('status','pending')->where('available_at','<=',now())->pluck('id');
        foreach ($ids as $id) $service->dispatch((int) $id);
        $this->info('Pending messages submitted for queue dispatch: '.$ids->count());
        return self::SUCCESS;
    }
}
