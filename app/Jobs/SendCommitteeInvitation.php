<?php

namespace App\Jobs;

use App\Models\EmailMessage;
use App\Services\CommitteeInvitations;
use App\Services\DeliveryTransport;
use App\Services\QaMailPolicy;
use App\Services\SystemCustomization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

final class SendCommitteeInvitation implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 60;

    public function __construct(public int $messageId) {}

    public function handle(CommitteeInvitations $service): void
    {
        // Refuse to send when deployment readiness is absent. Pending messages can be recovered later.
        if (!$service->readiness()['ready']) return;
        $claimed = DB::transaction(function () {
            $snapshot = DB::table('email_messages')->where('id', $this->messageId)->where('kind', 'committee_invitation')->first();
            if (!$snapshot) return null;
            $edition = DB::table('congress_editions')->where('id', $snapshot->congress_edition_id)->lockForUpdate()->first();
            $invite = DB::table('committee_invitations')->where('id', $snapshot->committee_invitation_id)->lockForUpdate()->first();
            $message = EmailMessage::query()->whereKey($this->messageId)->lockForUpdate()->first();
            if (!$message || $message->status->value !== 'pending' || $message->available_at->isFuture() || !QaMailPolicy::permitsMessage($message, $edition)) return null;
            if (!$invite || !$edition || $edition->status !== 'published' || !$edition->is_current || $invite->revoked_at || $invite->accepted_at
                || now()->gte(Carbon::parse($invite->expires_at)) || $message->expires_at?->isPast()
                || $message->recipient_email !== $invite->email || $message->sender_email !== config('mail.from.address')) {
                $message->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'payload_ciphertext' => null, 'payload_purged_at' => now()])->save();
                return null;
            }
            $lease = (string) Str::uuid(); $started = now();
            $message->forceFill(['status' => 'sending', 'lease_token' => $lease, 'lease_expires_at' => $started->addSeconds(120), 'attempt_count' => 1])->save();
            DB::table('email_delivery_attempts')->insert([
                'public_id' => (string) Str::uuid(), 'email_message_id' => $message->id, 'attempt_number' => 1,
                'provider' => DeliveryTransport::provider(), 'status' => 'started', 'started_at' => $started, 'created_at' => $started,
            ]);
            return ['lease' => $lease, 'invite' => $invite, 'edition' => $edition, 'message' => $message];
        });
        if (!$claimed) return;
        $message = $claimed['message']; $invite = $claimed['invite'];
        $status = 'uncertain'; $code = DeliveryTransport::provider().'_outcome_unknown';
        $providerMessageId = null;
        try {
            // Only the database stores the encrypted secret. Jobs contain a message ID, never the token.
            $token = $message->payload_ciphertext['token'] ?? null;
            if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token) || !hash_equals($invite->token_hash, hash('sha256', $token))) {
                $status = 'failed'; $code = 'invalid_payload';
            } else {
                $valid = DB::table('committee_invitations')->where('id', $invite->id)->whereNull('revoked_at')->whereNull('accepted_at')->where('expires_at', '>', now())->exists();
                if (!$valid || !QaMailPolicy::permitsMessage($message, DB::table('congress_editions')->where('id', $message->congress_edition_id)->first())) { $status = 'cancelled'; $code = 'invitation_inactive'; }
                else {
                    $link = \App\Services\PersonnelPortal::baseUrl().'/personnel/invitations/'.$invite->public_id.'#'.$token;
                    if (DeliveryTransport::provider() === 'smtp') config(['mail.mailers.smtp.timeout' => 30]);
                    $role=$invite->committee_role === 'registration_committee' ? 'Registration Committee' : 'Competition Committee';
                    $content=app(SystemCustomization::class)->renderMail($message,['subject'=>'MRITCONG personnel invitation','body'=>''],SystemCustomization::mailValues($claimed['edition'],$invite->full_name)+['committee_role'=>$role]);
                    if (!$content) { $status='cancelled'; $code='template_invalid'; }
                    else {
                    $sent = Mail::mailer(DeliveryTransport::provider())->send('emails.committee-invitation', [
                        'fullName' => $invite->full_name, 'editionTitle' => $claimed['edition']->title,
                        'committeeRole' => $role, 'activationUrl' => $link, 'expiry' => Carbon::parse($invite->expires_at)->timezone('Asia/Manila')->format('F j, Y, g:i A').' PHT',
                        'customContent'=>$content,
                    ], function ($mail) use ($message,$content) {
                        $mail->from($message->sender_email, $message->sender_name)->to($message->recipient_email, $message->recipient_name)->subject($content['subject']);
                    });
                    if ($sent !== null) {
                        $status = 'accepted'; $code = null;
                        if (DeliveryTransport::provider() === 'brevo') $providerMessageId = $sent->getMessageId();
                    }
                    }
                }
            }
        } catch (\App\Mail\BrevoBudgetBlocked) {
            $status = 'cancelled'; $code = 'brevo_budget_blocked';
        } catch (Throwable) {
            // A provider can accept a message before the connection fails. Never automatically send another token on ambiguity.
            $status = 'uncertain'; $code = DeliveryTransport::provider().'_outcome_unknown';
        }
        DB::transaction(function () use ($status, $code, $claimed, $providerMessageId) {
            $row = DB::table('email_messages')->where('id', $this->messageId)->lockForUpdate()->first();
            if (!$row || $row->status !== 'sending' || $row->lease_token !== $claimed['lease']) return;
            $now = now();
            $values = ['status' => $status, 'last_error_code' => $code, 'lease_token' => null, 'lease_expires_at' => null,
                'payload_ciphertext' => null, 'payload_purged_at' => $now, 'updated_at' => $now];
            if (in_array($status, ['accepted','failed','cancelled'], true)) $values[$status.'_at'] = $now;
            DB::table('email_messages')->where('id', $row->id)->update($values);
            DB::table('email_delivery_attempts')->where('email_message_id', $row->id)->where('attempt_number', 1)->where('status', 'started')->update([
                'status' => $status === 'cancelled' ? 'failed' : $status, 'finished_at' => $now, 'error_code' => $code, 'retryable' => false, 'provider_message_id' => $providerMessageId,
            ]);
        });
    }
}
