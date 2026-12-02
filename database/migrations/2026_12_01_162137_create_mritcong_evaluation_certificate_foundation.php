<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->unique(['id', 'participant_id', 'registration_id', 'occupant_version'], 'attendance_id_occupant_unique');
        });

        Schema::table('participant_access_credentials', function (Blueprint $table) {
            $table->unique(['id', 'participant_id', 'registration_id', 'occupant_version'], 'member_access_id_occupant_unique');
        });

        Schema::create('evaluation_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('congress_edition_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->enum('status', ['draft', 'published', 'retired'])->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('retired_at')->nullable();
            $table->timestampsTz();
            $table->unique(['congress_edition_id', 'version'], 'eval_edition_version_unique');
            $table->unique(['id', 'congress_edition_id'], 'eval_version_id_edition_unique');
        });

        Schema::create('evaluation_question_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_version_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestampsTz();
            $table->unique(['id', 'evaluation_version_id'], 'eval_group_id_version_unique');
        });

        Schema::create('evaluation_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_version_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('evaluation_question_group_id')->nullable();
            $table->foreign(['evaluation_question_group_id', 'evaluation_version_id'], 'eval_question_group_version_fk')
                ->references(['id', 'evaluation_version_id'])->on('evaluation_question_groups')->restrictOnDelete();
            $table->string('question_key', 100);
            $table->text('prompt');
            $table->text('help_text')->nullable();
            $table->enum('question_type', ['scale', 'single_choice', 'multiple_choice', 'short_text', 'long_text']);
            $table->boolean('is_required')->default(true);
            // Validated choices with stable keys, scale bounds/labels or text limits.
            $table->jsonb('configuration')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestampsTz();
            $table->unique(['evaluation_version_id', 'question_key'], 'eval_question_key_unique');
            $table->unique(['id', 'evaluation_version_id'], 'eval_question_id_version_unique');
        });

        Schema::create('evaluation_access_extensions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('congress_edition_id');
            $table->unsignedBigInteger('registration_id');
            $table->foreign(['registration_id', 'congress_edition_id'], 'eval_extension_registration_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('registrations')->restrictOnDelete();
            $table->unsignedBigInteger('participant_id');
            $table->foreign(['participant_id', 'registration_id'], 'eval_extension_participant_registration_fk')
                ->references(['id', 'registration_id'])->on('participants')->restrictOnDelete();
            $table->unsignedInteger('occupant_version');
            $table->unsignedBigInteger('evaluation_version_id');
            $table->foreign(['evaluation_version_id', 'congress_edition_id'], 'eval_extension_version_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('evaluation_versions')->restrictOnDelete();
            $table->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('granted_at');
            $table->timestampTz('expires_at');
            $table->text('reason');
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revocation_reason')->nullable();
            $table->unique(['id', 'participant_id', 'registration_id', 'occupant_version', 'evaluation_version_id'], 'eval_extension_id_occupant_version_unique');
            $table->index(['participant_id', 'occupant_version', 'expires_at'], 'eval_extension_lookup_idx');
        });

        Schema::create('evaluation_submissions', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->uuid('request_id')->unique();
            $table->unsignedBigInteger('congress_edition_id');
            $table->unsignedBigInteger('registration_id');
            $table->foreign(['registration_id', 'congress_edition_id'], 'eval_submission_registration_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('registrations')->restrictOnDelete();
            $table->unsignedBigInteger('participant_id');
            $table->foreign(['participant_id', 'registration_id'], 'eval_submission_participant_registration_fk')
                ->references(['id', 'registration_id'])->on('participants')->restrictOnDelete();
            $table->unsignedInteger('occupant_version');
            $table->unsignedBigInteger('attendance_record_id');
            $table->foreign(['attendance_record_id', 'participant_id', 'registration_id', 'occupant_version'], 'eval_submission_attendance_occupant_fk')
                ->references(['id', 'participant_id', 'registration_id', 'occupant_version'])->on('attendance_records')->restrictOnDelete();
            $table->unsignedBigInteger('evaluation_version_id');
            $table->foreign(['evaluation_version_id', 'congress_edition_id'], 'eval_submission_version_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('evaluation_versions')->restrictOnDelete();
            $table->unsignedBigInteger('participant_access_credential_id');
            $table->foreign(['participant_access_credential_id', 'participant_id', 'registration_id', 'occupant_version'], 'eval_submission_credential_occupant_fk')
                ->references(['id', 'participant_id', 'registration_id', 'occupant_version'])->on('participant_access_credentials')->restrictOnDelete();
            $table->unsignedBigInteger('evaluation_access_extension_id')->nullable();
            $table->foreign(['evaluation_access_extension_id', 'participant_id', 'registration_id', 'occupant_version', 'evaluation_version_id'], 'eval_submission_extension_occupant_fk')
                ->references(['id', 'participant_id', 'registration_id', 'occupant_version', 'evaluation_version_id'])->on('evaluation_access_extensions')->restrictOnDelete();
            $table->timestampTz('submitted_at');
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('void_reason')->nullable();
            $table->unique(['id', 'evaluation_version_id'], 'eval_submission_id_version_unique');
            $table->unique(['id', 'participant_id', 'registration_id', 'occupant_version'], 'eval_submission_id_occupant_unique');
            $table->index(['congress_edition_id', 'voided_at', 'submitted_at'], 'eval_submission_edition_time_idx');
        });

        Schema::create('evaluation_answers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('evaluation_submission_id');
            $table->unsignedBigInteger('evaluation_version_id');
            $table->unsignedBigInteger('evaluation_question_id');
            $table->foreign(['evaluation_submission_id', 'evaluation_version_id'], 'eval_answer_submission_version_fk')
                ->references(['id', 'evaluation_version_id'])->on('evaluation_submissions')->restrictOnDelete();
            $table->foreign(['evaluation_question_id', 'evaluation_version_id'], 'eval_answer_question_version_fk')
                ->references(['id', 'evaluation_version_id'])->on('evaluation_questions')->restrictOnDelete();
            $table->jsonb('answer');
            $table->unique(['evaluation_submission_id', 'evaluation_question_id'], 'eval_answer_question_unique');
        });

        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('congress_edition_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('title');
            $table->string('disk', 50);
            $table->string('artwork_path', 1024);
            $table->char('artwork_sha256', 64);
            $table->decimal('page_width_points', 10, 3);
            $table->decimal('page_height_points', 10, 3);
            // Strictly validated data: name box, font, size, color, reference and QR placement.
            $table->jsonb('layout');
            $table->enum('status', ['draft', 'published', 'retired'])->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('retired_at')->nullable();
            $table->timestampsTz();
            $table->unique(['congress_edition_id', 'version'], 'cert_template_edition_version_unique');
            $table->unique(['id', 'congress_edition_id'], 'cert_template_id_edition_unique');
        });

        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('reference_code', 100)->unique();
            $table->unsignedBigInteger('congress_edition_id');
            $table->unsignedBigInteger('registration_id');
            $table->foreign(['registration_id', 'congress_edition_id'], 'cert_registration_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('registrations')->restrictOnDelete();
            $table->unsignedBigInteger('participant_id');
            $table->foreign(['participant_id', 'registration_id'], 'cert_participant_registration_fk')
                ->references(['id', 'registration_id'])->on('participants')->restrictOnDelete();
            $table->unsignedInteger('occupant_version');
            $table->unsignedBigInteger('evaluation_submission_id');
            $table->foreign(['evaluation_submission_id', 'participant_id', 'registration_id', 'occupant_version'], 'cert_submission_occupant_fk')
                ->references(['id', 'participant_id', 'registration_id', 'occupant_version'])->on('evaluation_submissions')->restrictOnDelete();
            $table->unsignedBigInteger('certificate_template_id');
            $table->foreign(['certificate_template_id', 'congress_edition_id'], 'cert_template_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('certificate_templates')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('recipient_name');
            $table->jsonb('render_snapshot');
            $table->char('verification_token_hash', 64)->unique();
            $table->text('verification_token_ciphertext');
            $table->enum('status', ['pending', 'generating', 'failed', 'issued', 'revoked'])->default('pending');
            $table->string('disk', 50)->nullable();
            $table->string('storage_path', 1024)->nullable();
            $table->char('file_sha256', 64)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            $table->unsignedInteger('generation_attempts')->default(0);
            $table->timestampTz('last_attempt_at')->nullable();
            $table->timestampTz('issued_at')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revocation_reason')->nullable();
            $table->timestampsTz();
            $table->unique(['participant_id', 'version'], 'cert_participant_version_unique');
            $table->index(['congress_edition_id', 'status']);
        });

        foreach ([
            "CREATE UNIQUE INDEX eval_one_published_version ON evaluation_versions (congress_edition_id) WHERE status = 'published'",
            'CREATE UNIQUE INDEX eval_one_active_submission ON evaluation_submissions (participant_id) WHERE voided_at IS NULL',
            "CREATE UNIQUE INDEX cert_one_published_template ON certificate_templates (congress_edition_id) WHERE status = 'published'",
            'CREATE UNIQUE INDEX cert_one_active_slot ON certificates (participant_id) WHERE revoked_at IS NULL',
        ] as $sql) {
            DB::statement($sql);
        }

        if (DB::getDriverName() === 'pgsql') {
            $checks = [
                'evaluation_versions' => [
                    'eval_version_positive' => 'version > 0',
                    'eval_publication_valid' => "status = 'draft' OR (published_by IS NOT NULL AND published_at IS NOT NULL)",
                ],
                'evaluation_access_extensions' => [
                    'eval_extension_valid' => "occupant_version > 0 AND expires_at > granted_at AND nullif(btrim(reason), '') IS NOT NULL",
                    'eval_extension_revocation_valid' => "(revoked_at IS NULL AND revoked_by IS NULL AND revocation_reason IS NULL) OR (revoked_at >= granted_at AND revoked_at IS NOT NULL AND revoked_by IS NOT NULL AND nullif(btrim(revocation_reason), '') IS NOT NULL)",
                ],
                'evaluation_submissions' => [
                    'eval_submission_occupant_positive' => 'occupant_version > 0',
                    'eval_submission_void_valid' => "(voided_at IS NULL AND voided_by IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND voided_at >= submitted_at AND voided_by IS NOT NULL AND nullif(btrim(void_reason), '') IS NOT NULL)",
                ],
                'certificate_templates' => [
                    'cert_template_valid' => "version > 0 AND page_width_points > 0 AND page_height_points > 0 AND artwork_sha256 ~ '^[0-9a-f]{64}$'",
                    'cert_template_publication_valid' => "status = 'draft' OR (published_by IS NOT NULL AND published_at IS NOT NULL)",
                ],
                'certificates' => [
                    'cert_valid_version' => 'version > 0 AND occupant_version > 0 AND generation_attempts >= 0',
                    'cert_valid_token' => "verification_token_hash ~ '^[0-9a-f]{64}$' AND length(verification_token_ciphertext) > 0",
                    'cert_valid_file' => "(issued_at IS NULL AND disk IS NULL AND storage_path IS NULL AND file_sha256 IS NULL AND file_size_bytes IS NULL) OR (issued_at IS NOT NULL AND disk IS NOT NULL AND storage_path IS NOT NULL AND file_sha256 IS NOT NULL AND file_sha256 ~ '^[0-9a-f]{64}$' AND file_size_bytes IS NOT NULL AND file_size_bytes > 0)",
                    'cert_issued_state' => "(status = 'issued' AND issued_at IS NOT NULL) OR (status IN ('pending', 'generating', 'failed') AND issued_at IS NULL) OR status = 'revoked'",
                    'cert_valid_revocation' => "(status <> 'revoked' AND revoked_at IS NULL AND revoked_by IS NULL AND revocation_reason IS NULL) OR (status = 'revoked' AND revoked_at IS NOT NULL AND (issued_at IS NULL OR revoked_at >= issued_at) AND nullif(btrim(revocation_reason), '') IS NOT NULL)",
                ],
            ];
            foreach ($checks as $table => $constraints) {
                foreach ($constraints as $name => $expression) {
                    DB::statement("ALTER TABLE public.{$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
                }
            }
            foreach (['evaluation_versions', 'evaluation_question_groups', 'evaluation_questions', 'evaluation_access_extensions', 'evaluation_submissions', 'evaluation_answers', 'certificate_templates', 'certificates'] as $table) {
                DB::statement("ALTER TABLE public.{$table} ENABLE ROW LEVEL SECURITY");
            }

            // Protect submitted answers from ordinary historical rewriting.
            DB::unprepared('CREATE TRIGGER evaluation_answers_append_only BEFORE UPDATE OR DELETE ON public.evaluation_answers FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_audit_logs()');
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION public.mritcong_protect_evaluation_submission()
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
            DB::unprepared('CREATE TRIGGER evaluation_submission_protection BEFORE UPDATE OR DELETE ON public.evaluation_submissions FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_evaluation_submission()');

            DB::unprepared(<<<'SQL'
                CREATE FUNCTION public.mritcong_protect_certificate()
                RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Certificate history cannot be deleted';
                    END IF;
                    IF OLD.revoked_at IS NOT NULL THEN
                        RAISE EXCEPTION 'Revoked certificate history cannot change';
                    END IF;
                    IF (to_jsonb(NEW) - ARRAY['status','disk','storage_path','file_sha256','file_size_bytes','generation_attempts','last_attempt_at','issued_at','revoked_at','revoked_by','revocation_reason','updated_at']) IS DISTINCT FROM
                       (to_jsonb(OLD) - ARRAY['status','disk','storage_path','file_sha256','file_size_bytes','generation_attempts','last_attempt_at','issued_at','revoked_at','revoked_by','revocation_reason','updated_at']) THEN
                        RAISE EXCEPTION 'Certificate identity and render snapshot cannot change';
                    END IF;
                    IF OLD.issued_at IS NOT NULL AND (
                       NEW.status <> 'revoked' OR
                       (to_jsonb(NEW) - ARRAY['status','revoked_at','revoked_by','revocation_reason','updated_at']) IS DISTINCT FROM
                       (to_jsonb(OLD) - ARRAY['status','revoked_at','revoked_by','revocation_reason','updated_at'])) THEN
                        RAISE EXCEPTION 'Issued certificate may only be revoked';
                    END IF;
                    RETURN NEW;
                END;
                $$;
                SQL);
            DB::unprepared('CREATE TRIGGER certificate_history_protection BEFORE UPDATE OR DELETE ON public.certificates FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_certificate()');
        }
    }

    public function down(): void
    {
        foreach (['certificates', 'certificate_templates', 'evaluation_answers', 'evaluation_submissions', 'evaluation_access_extensions', 'evaluation_questions', 'evaluation_question_groups', 'evaluation_versions'] as $table) {
            Schema::dropIfExists($table);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS public.mritcong_protect_certificate()');
            DB::statement('DROP FUNCTION IF EXISTS public.mritcong_protect_evaluation_submission()');
        }
        Schema::table('participant_access_credentials', function (Blueprint $table) {
            $table->dropUnique('member_access_id_occupant_unique');
        });
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropUnique('attendance_id_occupant_unique');
        });
    }
};
