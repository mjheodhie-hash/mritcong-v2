<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::create('registration_email_verifications',function(Blueprint $t){
            $t->uuid('ticket_key')->primary();
            $t->foreignId('congress_edition_id')->constrained('congress_editions')->restrictOnDelete();
            $t->string('kind',16);
            $t->string('revision',64);
            $t->string('email',254);
            $t->uuid('request_id')->unique();
            $t->foreignId('email_template_version_id')->nullable()->constrained('email_template_versions')->restrictOnDelete();
            $t->string('sender_name',150);
            $t->string('code_hash',64)->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->unsignedSmallInteger('requests')->default(0);
            $t->timestampTz('requested_at');
            $t->timestampTz('expires_at');
            $t->timestampTz('send_claimed_at')->nullable();
            $t->timestampTz('verified_at')->nullable();
            $t->timestampsTz();
            $t->index(['congress_edition_id','email','requested_at'],'reg_email_recipient_idx');
        });
        DB::statement("ALTER TABLE registration_email_verifications ADD CONSTRAINT registration_email_kind_check CHECK (kind IN ('individual','bulk','competition')), ADD CONSTRAINT registration_email_limits_check CHECK (requests BETWEEN 1 AND 3 AND attempts BETWEEN 0 AND 5), ADD CONSTRAINT registration_email_state_check CHECK ((verified_at IS NULL AND code_hash ~ '^[0-9a-f]{64}$' AND code_hash IS NOT NULL) OR (verified_at IS NOT NULL AND code_hash IS NULL)), ADD CONSTRAINT registration_email_expiry_check CHECK (expires_at > requested_at)");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION public.mritcong_protect_evaluation_submission()
RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Evaluation submissions cannot be deleted';
                    END IF;
                    -- Only an active, unverified alternate address may be added or changed.
                    IF OLD.voided_at IS NULL AND NEW.voided_at IS NULL AND OLD.certificate_delivery_verified_at IS NULL AND NEW.certificate_delivery_email IS NOT NULL AND NEW.certificate_delivery_email IS DISTINCT FROM OLD.certificate_delivery_email AND NEW.certificate_delivery_verified_at IS NULL AND NEW.certificate_delivery_token_hash IS NULL AND NEW.certificate_delivery_expires_at IS NULL AND
                       (to_jsonb(NEW) - ARRAY['certificate_delivery_email','certificate_delivery_token_hash','certificate_delivery_expires_at']) IS NOT DISTINCT FROM
                       (to_jsonb(OLD) - ARRAY['certificate_delivery_email','certificate_delivery_token_hash','certificate_delivery_expires_at']) THEN RETURN NEW; END IF;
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
    }
    public function down(): void {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION public.mritcong_protect_evaluation_submission()
RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Evaluation submissions cannot be deleted';
                    END IF;
                    -- Only an active, previously unverified alternate address may change.
                    IF OLD.voided_at IS NULL AND NEW.voided_at IS NULL AND OLD.certificate_delivery_email IS NOT NULL AND OLD.certificate_delivery_verified_at IS NULL AND NEW.certificate_delivery_email IS NOT NULL AND NEW.certificate_delivery_email IS DISTINCT FROM OLD.certificate_delivery_email AND NEW.certificate_delivery_verified_at IS NULL AND NEW.certificate_delivery_token_hash IS NULL AND NEW.certificate_delivery_expires_at IS NULL AND
                       (to_jsonb(NEW) - ARRAY['certificate_delivery_email','certificate_delivery_token_hash','certificate_delivery_expires_at']) IS NOT DISTINCT FROM
                       (to_jsonb(OLD) - ARRAY['certificate_delivery_email','certificate_delivery_token_hash','certificate_delivery_expires_at']) THEN RETURN NEW; END IF;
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
        Schema::dropIfExists('registration_email_verifications');
    }
};
