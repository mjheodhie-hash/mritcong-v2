<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const OLD_CONTEXT = "(kind IN ('registration_approved','registration_rejected') AND registration_id IS NOT NULL) OR (kind IN ('competition_approved','competition_rejected') AND competition_registration_id IS NOT NULL) OR (kind = 'committee_invitation' AND committee_invitation_id IS NOT NULL) OR (kind IN ('password_reset','email_verification') AND recipient_user_id IS NOT NULL) OR (kind IN ('participant_replacement','credential_changed') AND registration_id IS NOT NULL) OR (kind IN ('certificate_issued','certificate_revoked') AND certificate_id IS NOT NULL AND participant_id IS NOT NULL) OR (kind = 'email_verification' AND recipient_type = 'member' AND registration_id IS NOT NULL AND participant_id IS NOT NULL AND occupant_version IS NOT NULL AND recipient_user_id IS NULL)";
    private const OLD_KINDS = "'registration_approved','registration_rejected','competition_approved','competition_rejected','committee_invitation','password_reset','email_verification','participant_replacement','credential_changed','certificate_issued','certificate_revoked'";

    private function emailChecks(bool $enabled): void
    {
        DB::statement('ALTER TABLE public.email_messages DROP CONSTRAINT email_messages_kind_check, DROP CONSTRAINT email_message_context');
        $kinds=self::OLD_KINDS.($enabled?",'bulk_member_verification'":'');
        $context=self::OLD_CONTEXT.($enabled?" OR (kind = 'bulk_member_verification' AND recipient_type='member' AND registration_id IS NOT NULL AND participant_id IS NOT NULL AND occupant_version IS NOT NULL AND qr_credential_id IS NULL AND recipient_user_id IS NULL)":'');
        DB::statement("ALTER TABLE public.email_messages ADD CONSTRAINT email_messages_kind_check CHECK (kind IN ($kinds)), ADD CONSTRAINT email_message_context CHECK ($context)");
    }

    private function identityFunctions(bool $enabled): void
    {
        $member=$enabled?' AND (NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL)':'';
        $occupant=$enabled?' AND (NOT NEW.bulk_verification_required OR NEW.bulk_email_verified_at IS NOT NULL)':'';
        DB::unprepared(<<<SQL
        CREATE OR REPLACE FUNCTION public.mritcong_issue_approved_attendee_ids()
        RETURNS trigger LANGUAGE plpgsql SET search_path = pg_catalog, public AS \$\$
        BEGIN
            IF NEW.status='approved' THEN
                INSERT INTO public.attendee_identities(participant_id, occupant_version, kind)
                SELECT p.id, p.occupant_version, NEW.kind FROM public.participants p
                WHERE p.registration_id=NEW.id AND p.status='active'$member ORDER BY p.id
                ON CONFLICT(participant_id, occupant_version) DO NOTHING;
            END IF;
            RETURN NEW;
        END;
        \$\$;
        CREATE OR REPLACE FUNCTION public.mritcong_issue_occupant_attendee_id()
        RETURNS trigger LANGUAGE plpgsql SET search_path = pg_catalog, public AS \$\$
        BEGIN
            IF NEW.status='active'$occupant THEN
                INSERT INTO public.attendee_identities(participant_id, occupant_version, kind)
                SELECT NEW.id, NEW.occupant_version, r.kind FROM public.registrations r
                WHERE r.id=NEW.registration_id AND r.status='approved'
                ON CONFLICT(participant_id, occupant_version) DO NOTHING;
            END IF;
            RETURN NEW;
        END;
        \$\$;
        SQL);
        DB::statement('DROP TRIGGER occupant_attendee_id ON public.participants');
        DB::statement('CREATE TRIGGER occupant_attendee_id AFTER INSERT OR UPDATE OF occupant_version, status'.($enabled?', bulk_email_verified_at':'').' ON public.participants FOR EACH ROW EXECUTE FUNCTION public.mritcong_issue_occupant_attendee_id()');
    }

    public function up(): void
    {
        // Existing confirmed occupants and demonstration data are grandfathered.
        DB::unprepared(<<<'SQL'
        ALTER TABLE public.participants
            ADD COLUMN bulk_verification_required boolean NOT NULL DEFAULT false,
            ADD COLUMN bulk_email_verified_at timestamptz,
            ADD COLUMN bulk_email_token_hash char(64),
            ADD CONSTRAINT bulk_email_verification_shape CHECK (
                (bulk_verification_required OR (bulk_email_verified_at IS NULL AND bulk_email_token_hash IS NULL))
                AND (bulk_email_verified_at IS NULL OR bulk_email_token_hash IS NULL)
                AND (bulk_email_token_hash IS NULL OR bulk_email_token_hash ~ '^[0-9a-f]{64}$')
            );
        CREATE UNIQUE INDEX participant_bulk_email_token_unique ON public.participants(bulk_email_token_hash) WHERE bulk_email_token_hash IS NOT NULL;
        CREATE FUNCTION public.mritcong_reset_bulk_email_proof()
        RETURNS trigger LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
        BEGIN
            IF OLD.bulk_verification_required AND NOT NEW.bulk_verification_required THEN
                RAISE EXCEPTION 'Bulk member verification cannot be waived';
            END IF;
            IF NEW.occupant_version <> OLD.occupant_version OR NEW.email IS DISTINCT FROM OLD.email OR NEW.status <> 'active' THEN
                NEW.bulk_email_verified_at := NULL;
                NEW.bulk_email_token_hash := NULL;
            END IF;
            RETURN NEW;
        END;
        $$;
        CREATE TRIGGER reset_bulk_email_proof BEFORE UPDATE ON public.participants
            FOR EACH ROW EXECUTE FUNCTION public.mritcong_reset_bulk_email_proof();
        CREATE FUNCTION public.mritcong_require_verified_bulk_attendee()
        RETURNS trigger LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
        BEGIN
            IF NEW.participant_id IS NOT NULL AND EXISTS (
                SELECT 1 FROM public.participants p WHERE p.id=NEW.participant_id AND p.occupant_version=NEW.occupant_version
                    AND p.bulk_verification_required AND p.bulk_email_verified_at IS NULL
            ) THEN RAISE EXCEPTION 'Bulk member must verify email before receiving credentials or attendance'; END IF;
            RETURN NEW;
        END;
        $$;
        CREATE TRIGGER verified_bulk_qr BEFORE INSERT ON public.qr_credentials FOR EACH ROW EXECUTE FUNCTION public.mritcong_require_verified_bulk_attendee();
        CREATE TRIGGER verified_bulk_attendance BEFORE INSERT ON public.attendance_records FOR EACH ROW EXECUTE FUNCTION public.mritcong_require_verified_bulk_attendee();
        SQL);
        $this->identityFunctions(true);
        $this->emailChecks(true);
    }

    public function down(): void
    {
        if (DB::table('participants')->where('bulk_verification_required',true)->exists() || DB::table('email_messages')->where('kind','bulk_member_verification')->exists())
            throw new RuntimeException('Bulk verification history exists. Restore a reviewed backup instead of discarding proof.');
        $this->identityFunctions(false);
        $this->emailChecks(false);
        DB::unprepared(<<<'SQL'
        DROP TRIGGER verified_bulk_attendance ON public.attendance_records;
        DROP TRIGGER verified_bulk_qr ON public.qr_credentials;
        DROP FUNCTION public.mritcong_require_verified_bulk_attendee();
        DROP TRIGGER reset_bulk_email_proof ON public.participants;
        DROP FUNCTION public.mritcong_reset_bulk_email_proof();
        DROP INDEX public.participant_bulk_email_token_unique;
        ALTER TABLE public.participants DROP CONSTRAINT bulk_email_verification_shape, DROP COLUMN bulk_email_token_hash, DROP COLUMN bulk_email_verified_at, DROP COLUMN bulk_verification_required;
        SQL);
    }
};
