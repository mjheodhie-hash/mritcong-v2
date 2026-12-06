<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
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
    }
    public function down(): void {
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
    }
};
