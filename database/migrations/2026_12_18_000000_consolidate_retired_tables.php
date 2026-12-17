<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Migration is transactional in PostgreSQL. Reject unexpected dependencies
        // and occupied retired tables; never CASCADE or discard historical evidence.
        DB::statement('LOCK TABLE public.job_batches, public.email_attachments, public.competition_registrations, public.competition_members, public.competition_attendee_identities, public.attendee_identities IN ACCESS EXCLUSIVE MODE');
        if (DB::table('job_batches')->exists() || DB::table('email_attachments')->exists()) {
            throw new RuntimeException('Retired infrastructure has records; review and preserve them before consolidation.');
        }
        DB::unprepared(<<<'SQL'
            ALTER TABLE public.competition_members
                ADD COLUMN attendee_identity_id bigint REFERENCES public.attendee_identities(id) ON DELETE RESTRICT,
                ADD COLUMN identity_linked_at timestamptz,
                ADD COLUMN legacy_competition_identity_id bigint UNIQUE,
                ADD COLUMN legacy_competition_code text UNIQUE,
                ADD CONSTRAINT comp_member_identity_shape CHECK (
                    (attendee_identity_id IS NULL) = (identity_linked_at IS NULL)
                    AND (legacy_competition_identity_id IS NULL) = (legacy_competition_code IS NULL)
                    AND (legacy_competition_identity_id IS NULL OR (
                        attendee_identity_id IS NOT NULL AND legacy_competition_identity_id > 0
                        AND legacy_competition_code = public.mritcong_attendee_code('ATT-COM-', legacy_competition_identity_id)
                    ))
                );
            CREATE INDEX comp_member_attendee_identity_idx ON public.competition_members(attendee_identity_id);
            UPDATE public.competition_members m
            SET attendee_identity_id=ci.attendee_identity_id, identity_linked_at=ci.issued_at,
                legacy_competition_identity_id=ci.id, legacy_competition_code=ci.attendee_code
            FROM public.competition_attendee_identities ci WHERE ci.competition_member_id=m.id;
            DO $proof$
            BEGIN
                IF (SELECT count(*) FROM public.competition_attendee_identities) <>
                   (SELECT count(*) FROM public.competition_members WHERE legacy_competition_identity_id IS NOT NULL)
                OR EXISTS (
                    SELECT 1 FROM public.competition_attendee_identities ci
                    JOIN public.competition_members m ON m.id=ci.competition_member_id
                    JOIN public.attendee_identities i ON i.id=ci.attendee_identity_id
                    WHERE (m.legacy_competition_identity_id,m.legacy_competition_code,m.attendee_identity_id,m.identity_linked_at)
                          IS DISTINCT FROM (ci.id,ci.attendee_code,ci.attendee_identity_id,ci.issued_at)
                       OR (m.participant_id,m.occupant_version) IS DISTINCT FROM (i.participant_id,i.occupant_version)
                ) THEN RAISE EXCEPTION 'Competition identity preservation check failed'; END IF;
                IF EXISTS (
                    SELECT 1 FROM public.competition_members m JOIN public.competition_registrations r
                        ON r.id=m.competition_registration_id
                    WHERE r.status='approved' AND m.removed_at IS NULL AND m.attendee_identity_id IS NULL
                ) THEN RAISE EXCEPTION 'Approved competition has an unlinked member'; END IF;
            END;
            $proof$;

            -- Existing old triggers are replaced, not disabled. All new links
            -- refer to the original immutable congress attendee ID.
            CREATE OR REPLACE FUNCTION public.mritcong_issue_competition_attendee_ids()
            RETURNS trigger LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
            BEGIN
                IF NEW.status='approved' THEN
                    UPDATE public.competition_members m SET attendee_identity_id=i.id, identity_linked_at=CURRENT_TIMESTAMP
                    FROM public.attendee_identities i
                    JOIN public.participants p ON p.id=i.participant_id AND p.occupant_version=i.occupant_version
                    JOIN public.registrations r ON r.id=p.registration_id
                    WHERE m.competition_registration_id=NEW.id AND m.removed_at IS NULL
                        AND m.attendee_identity_id IS NULL AND m.participant_id=p.id AND m.occupant_version=p.occupant_version
                        AND p.status='active' AND r.status='approved';
                    IF EXISTS (SELECT 1 FROM public.competition_members m WHERE m.competition_registration_id=NEW.id
                        AND m.removed_at IS NULL AND m.attendee_identity_id IS NULL) THEN
                        RAISE EXCEPTION 'Approved competition members must have approved attendee identities';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE OR REPLACE FUNCTION public.mritcong_issue_competition_member_id()
            RETURNS trigger LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
            BEGIN
                IF NEW.removed_at IS NULL AND EXISTS (SELECT 1 FROM public.competition_registrations cr
                    WHERE cr.id=NEW.competition_registration_id AND cr.status='approved') THEN
                    UPDATE public.competition_members m SET attendee_identity_id=i.id, identity_linked_at=CURRENT_TIMESTAMP
                    FROM public.attendee_identities i JOIN public.participants p
                        ON p.id=i.participant_id AND p.occupant_version=i.occupant_version
                    JOIN public.registrations r ON r.id=p.registration_id
                    WHERE m.id=NEW.id AND m.attendee_identity_id IS NULL AND p.id=NEW.participant_id
                        AND p.occupant_version=NEW.occupant_version AND p.status='active' AND r.status='approved';
                    IF EXISTS(SELECT 1 FROM public.competition_members m WHERE m.id=NEW.id AND m.attendee_identity_id IS NULL) THEN
                        RAISE EXCEPTION 'Approved competition member must have an approved attendee identity';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE FUNCTION public.mritcong_protect_competition_identity()
            RETURNS trigger LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
            BEGIN
                IF TG_OP='DELETE' THEN
                    IF OLD.attendee_identity_id IS NOT NULL THEN RAISE EXCEPTION 'Issued competition identity cannot be removed'; END IF;
                    RETURN OLD;
                END IF;
                IF TG_OP='UPDATE' THEN
                    IF OLD.attendee_identity_id IS NOT NULL AND
                        (NEW.attendee_identity_id,NEW.identity_linked_at,NEW.participant_id,NEW.occupant_version,NEW.competition_registration_id,NEW.id)
                        IS DISTINCT FROM
                        (OLD.attendee_identity_id,OLD.identity_linked_at,OLD.participant_id,OLD.occupant_version,OLD.competition_registration_id,OLD.id) THEN
                        RAISE EXCEPTION 'Issued competition identity cannot be modified';
                    END IF;
                    IF (NEW.legacy_competition_identity_id,NEW.legacy_competition_code)
                        IS DISTINCT FROM (OLD.legacy_competition_identity_id,OLD.legacy_competition_code) THEN
                        RAISE EXCEPTION 'Legacy competition identity cannot be modified';
                    END IF;
                    IF OLD.attendee_identity_id IS NOT NULL THEN RETURN NEW; END IF;
                ELSIF NEW.legacy_competition_identity_id IS NOT NULL OR NEW.legacy_competition_code IS NOT NULL THEN
                    RAISE EXCEPTION 'Legacy competition codes are not issued to new members';
                END IF;
                IF NEW.attendee_identity_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM public.attendee_identities i
                    JOIN public.participants p ON p.id=i.participant_id AND p.occupant_version=i.occupant_version
                    JOIN public.registrations r ON r.id=p.registration_id
                    JOIN public.competition_registrations cr ON cr.id=NEW.competition_registration_id
                    WHERE i.id=NEW.attendee_identity_id AND i.participant_id=NEW.participant_id
                        AND i.occupant_version=NEW.occupant_version AND p.status='active' AND r.status='approved'
                        AND r.congress_edition_id=cr.congress_edition_id AND cr.status='approved' AND NEW.removed_at IS NULL
                ) THEN RAISE EXCEPTION 'Competition identity must match an approved current attendee'; END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER protect_competition_identity BEFORE INSERT OR UPDATE OR DELETE ON public.competition_members
                FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_competition_identity();
            DROP TABLE public.competition_attendee_identities;
            DROP TABLE public.email_attachments;
            DROP TABLE public.job_batches;
            SQL);
    }

    public function down(): void
    {
        // Test-fixture restoration may recreate empty retired tables. A real
        // release with any issued link must recover from a reviewed backup.
        if (DB::table('competition_members')->whereNotNull('attendee_identity_id')->exists()) {
            throw new RuntimeException('Competition identity history exists; empty rollback only.');
        }
        DB::unprepared(<<<'SQL'
            DROP TRIGGER protect_competition_identity ON public.competition_members;
            DROP FUNCTION public.mritcong_protect_competition_identity();
            ALTER TABLE public.competition_members DROP COLUMN legacy_competition_code,
                DROP COLUMN legacy_competition_identity_id, DROP COLUMN identity_linked_at, DROP COLUMN attendee_identity_id;
            CREATE TABLE public.competition_attendee_identities (
                id bigint GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                competition_member_id bigint NOT NULL UNIQUE REFERENCES public.competition_members(id) ON DELETE RESTRICT,
                attendee_identity_id bigint NOT NULL REFERENCES public.attendee_identities(id) ON DELETE RESTRICT,
                attendee_code text GENERATED ALWAYS AS (public.mritcong_attendee_code('ATT-COM-', id)) STORED UNIQUE,
                issued_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            ALTER TABLE public.competition_attendee_identities ENABLE ROW LEVEL SECURITY;
            CREATE OR REPLACE FUNCTION public.mritcong_issue_competition_attendee_ids()
            RETURNS trigger LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
            BEGIN
                IF NEW.status='approved' THEN
                    INSERT INTO public.competition_attendee_identities(competition_member_id, attendee_identity_id)
                    SELECT m.id, i.id FROM public.competition_members m
                    JOIN public.participants p ON p.id=m.participant_id AND p.occupant_version=m.occupant_version
                    JOIN public.registrations r ON r.id=p.registration_id
                    JOIN public.attendee_identities i ON i.participant_id=p.id AND i.occupant_version=p.occupant_version
                    WHERE m.competition_registration_id=NEW.id AND m.removed_at IS NULL AND p.status='active' AND r.status='approved'
                    ORDER BY m.id ON CONFLICT(competition_member_id) DO NOTHING;
                    IF EXISTS (SELECT 1 FROM public.competition_members m WHERE m.competition_registration_id=NEW.id AND m.removed_at IS NULL
                        AND NOT EXISTS(SELECT 1 FROM public.competition_attendee_identities ci WHERE ci.competition_member_id=m.id)) THEN
                        RAISE EXCEPTION 'Approved competition members must have approved attendee identities';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE OR REPLACE FUNCTION public.mritcong_issue_competition_member_id()
            RETURNS trigger LANGUAGE plpgsql SET search_path = pg_catalog, public AS $$
            BEGIN
                IF NEW.removed_at IS NULL AND EXISTS (SELECT 1 FROM public.competition_registrations cr WHERE cr.id=NEW.competition_registration_id AND cr.status='approved') THEN
                    INSERT INTO public.competition_attendee_identities(competition_member_id, attendee_identity_id)
                    SELECT NEW.id, i.id FROM public.attendee_identities i
                    JOIN public.participants p ON p.id=i.participant_id AND p.occupant_version=i.occupant_version
                    JOIN public.registrations r ON r.id=p.registration_id
                    WHERE p.id=NEW.participant_id AND p.occupant_version=NEW.occupant_version AND p.status='active' AND r.status='approved'
                    ON CONFLICT(competition_member_id) DO NOTHING;
                    IF NOT EXISTS(SELECT 1 FROM public.competition_attendee_identities ci WHERE ci.competition_member_id=NEW.id) THEN
                        RAISE EXCEPTION 'Approved competition member must have an approved attendee identity';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER competition_attendee_identity_append_only BEFORE UPDATE OR DELETE ON public.competition_attendee_identities
                FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_registration_history();
            SQL);
        Schema::create('email_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_message_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['attendance_qr', 'certificate_pdf', 'instructions']);
            $table->string('disk', 50);
            $table->string('storage_path', 1024);
            $table->string('filename');
            $table->string('mime_type', 100);
            $table->char('file_sha256', 64);
            $table->unsignedBigInteger('file_size_bytes');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['email_message_id', 'filename'], 'email_attachment_filename_unique');
        });

        DB::statement("ALTER TABLE public.email_attachments ADD CONSTRAINT email_attachment_valid_file CHECK (file_size_bytes > 0 AND file_sha256 ~ '^[0-9a-f]{64}$'), ADD CONSTRAINT email_attachment_mime CHECK ((kind <> 'attendance_qr' OR mime_type = 'image/png') AND (kind <> 'certificate_pdf' OR mime_type = 'application/pdf'))");
        DB::statement('ALTER TABLE public.email_attachments ENABLE ROW LEVEL SECURITY');
        Schema::create('job_batches', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });

    }
};
