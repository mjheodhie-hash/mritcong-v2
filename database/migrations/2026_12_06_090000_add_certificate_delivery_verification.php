<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('evaluation_submissions', function (Blueprint $table) {
            $table->string('certificate_delivery_email',254)->nullable();
            $table->timestampTz('certificate_delivery_verified_at')->nullable();
            $table->char('certificate_delivery_token_hash',64)->nullable();
            $table->timestampTz('certificate_delivery_expires_at')->nullable();
        });
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION public.mritcong_protect_evaluation_submission()
RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Evaluation submissions cannot be deleted';
                    END IF;
                    -- Allow only the delivery challenge state to change on an active, unverified submission.
                    IF OLD.voided_at IS NULL AND NEW.voided_at IS NULL AND OLD.certificate_delivery_email IS NOT NULL AND OLD.certificate_delivery_verified_at IS NULL AND
                       (to_jsonb(NEW) - ARRAY['certificate_delivery_verified_at','certificate_delivery_token_hash','certificate_delivery_expires_at']) IS NOT DISTINCT FROM
                       (to_jsonb(OLD) - ARRAY['certificate_delivery_verified_at','certificate_delivery_token_hash','certificate_delivery_expires_at']) THEN
                        IF NEW.certificate_delivery_verified_at IS NULL AND NEW.certificate_delivery_token_hash IS NOT NULL AND NEW.certificate_delivery_expires_at IS NOT NULL THEN RETURN NEW; END IF;
                        IF NEW.certificate_delivery_verified_at IS NOT NULL AND OLD.certificate_delivery_token_hash IS NOT NULL AND OLD.certificate_delivery_expires_at IS NOT NULL AND NEW.certificate_delivery_token_hash IS NULL AND NEW.certificate_delivery_expires_at IS NULL THEN RETURN NEW; END IF;
                    END IF;
                    IF OLD.voided_at IS NOT NULL OR NEW.voided_at IS NULL OR
                       (to_jsonb(NEW) - ARRAY['voided_at', 'voided_by', 'void_reason']) IS DISTINCT FROM
                       (to_jsonb(OLD) - ARRAY['voided_at', 'voided_by', 'void_reason']) THEN
                        RAISE EXCEPTION 'Only one documented evaluation invalidation is permitted';
                    END IF;
                    RETURN NEW;
                END;
                $$;
SQL);
        DB::statement("ALTER TABLE public.evaluation_submissions ADD CONSTRAINT certificate_delivery_state CHECK ((certificate_delivery_email IS NOT NULL OR (certificate_delivery_verified_at IS NULL AND certificate_delivery_token_hash IS NULL AND certificate_delivery_expires_at IS NULL)) AND ((certificate_delivery_token_hash IS NULL) = (certificate_delivery_expires_at IS NULL)) AND (certificate_delivery_verified_at IS NULL OR certificate_delivery_token_hash IS NULL))");
        DB::statement('ALTER TABLE public.email_messages DROP CONSTRAINT email_message_context');
        DB::statement("ALTER TABLE public.email_messages ADD CONSTRAINT email_message_context CHECK ((kind IN ('registration_approved','registration_rejected') AND registration_id IS NOT NULL) OR (kind IN ('competition_approved','competition_rejected') AND competition_registration_id IS NOT NULL) OR (kind = 'committee_invitation' AND committee_invitation_id IS NOT NULL) OR (kind IN ('password_reset','email_verification') AND recipient_user_id IS NOT NULL) OR (kind IN ('participant_replacement','credential_changed') AND registration_id IS NOT NULL) OR (kind IN ('certificate_issued','certificate_revoked') AND certificate_id IS NOT NULL AND participant_id IS NOT NULL) OR (kind = 'email_verification' AND recipient_type = 'member' AND registration_id IS NOT NULL AND participant_id IS NOT NULL AND occupant_version IS NOT NULL AND recipient_user_id IS NULL))");
    }
    public function down(): void {
        // Never discard actual attendee verification history in a rollback.
        if (DB::table('email_messages')->where('kind','email_verification')->where('recipient_type','member')->exists() || DB::table('evaluation_submissions')->whereNotNull('certificate_delivery_email')->exists()) throw new RuntimeException('Certificate delivery verification history exists; rollback refused.');
        DB::statement('ALTER TABLE public.email_messages DROP CONSTRAINT email_message_context');
        DB::statement("ALTER TABLE public.email_messages ADD CONSTRAINT email_message_context CHECK ((kind IN ('registration_approved','registration_rejected') AND registration_id IS NOT NULL) OR (kind IN ('competition_approved','competition_rejected') AND competition_registration_id IS NOT NULL) OR (kind = 'committee_invitation' AND committee_invitation_id IS NOT NULL) OR (kind IN ('password_reset','email_verification') AND recipient_user_id IS NOT NULL) OR (kind IN ('participant_replacement','credential_changed') AND registration_id IS NOT NULL) OR (kind IN ('certificate_issued','certificate_revoked') AND certificate_id IS NOT NULL AND participant_id IS NOT NULL))");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION public.mritcong_protect_evaluation_submission()
RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Evaluation submissions cannot be deleted';
                    END IF;
                    IF OLD.voided_at IS NOT NULL OR NEW.voided_at IS NULL OR
                       (to_jsonb(NEW) - ARRAY['voided_at', 'voided_by', 'void_reason']) IS DISTINCT FROM
                       (to_jsonb(OLD) - ARRAY['voided_at', 'voided_by', 'void_reason']) THEN
                        RAISE EXCEPTION 'Only one documented evaluation invalidation is permitted';
                    END IF;
                    RETURN NEW;
                END;
                $$;
SQL);
        DB::statement('ALTER TABLE public.evaluation_submissions DROP CONSTRAINT certificate_delivery_state');
        Schema::table('evaluation_submissions', fn (Blueprint $table) => $table->dropColumn(['certificate_delivery_email','certificate_delivery_verified_at','certificate_delivery_token_hash','certificate_delivery_expires_at']));
    }
};
