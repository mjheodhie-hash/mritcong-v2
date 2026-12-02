<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A group QR belongs to a registration. An individual QR also identifies
        // a specific participant and the occupant version at issuance.
        Schema::create('qr_credentials', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('registration_id');
            $table->unsignedBigInteger('congress_edition_id');
            $table->foreign(['registration_id', 'congress_edition_id'], 'qr_registration_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('registrations')->restrictOnDelete();
            $table->enum('kind', ['individual', 'bulk']);
            $table->unsignedBigInteger('participant_id')->nullable();
            $table->foreign(['participant_id', 'registration_id'], 'qr_participant_registration_fk')
                ->references(['id', 'registration_id'])->on('participants')->restrictOnDelete();
            $table->unsignedInteger('occupant_version')->nullable();
            $table->char('token_hash', 64)->unique();
            // Encrypt using Laravel Crypt before storing; never expose or log.
            $table->text('token_ciphertext');
            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revocation_reason')->nullable();
            $table->unique(['id', 'registration_id'], 'qr_id_registration_unique');
            $table->index(['congress_edition_id', 'revoked_at']);
        });

        // Personal evaluation/download access is separate from attendance QR.
        Schema::create('participant_access_credentials', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('registration_id');
            $table->unsignedBigInteger('participant_id');
            $table->foreign(['participant_id', 'registration_id'], 'access_participant_registration_fk')
                ->references(['id', 'registration_id'])->on('participants')->restrictOnDelete();
            $table->unsignedInteger('occupant_version');
            $table->enum('purpose', ['evaluation', 'certificate_download']);
            $table->char('token_hash', 64)->unique();
            $table->text('token_ciphertext');
            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revocation_reason')->nullable();
            $table->index(['participant_id', 'occupant_version', 'purpose'], 'member_access_lookup_idx');
        });

        // A separate expiring private link lets the authorized representative
        // distribute members' individual credentials or retrieve eligible PDFs.
        Schema::create('representative_access_credentials', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('registration_id')->constrained()->restrictOnDelete();
            $table->enum('purpose', ['member_distribution', 'certificate_distribution']);
            $table->string('recipient_email');
            $table->char('token_hash', 64)->unique();
            $table->text('token_ciphertext');
            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revocation_reason')->nullable();
        });

        // Idempotency records are claimed and completed in the same transaction
        // as attendance changes. Never store the raw QR or full roster here.
        Schema::create('attendance_scan_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_id')->unique();
            $table->foreignId('congress_edition_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->enum('operation', ['qr_scan', 'bulk_check_in', 'manual_check_in', 'correction']);
            $table->char('request_fingerprint', 64);
            $table->enum('result', ['pending', 'success', 'already_scanned', 'invalid', 'blocked', 'error', 'selection_required', 'partial'])->default('pending');
            $table->jsonb('response_metadata')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('completed_at')->nullable();
            $table->unique(['id', 'congress_edition_id'], 'scan_request_id_edition_unique');
            $table->index(['congress_edition_id', 'created_at']);
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('congress_edition_id');
            $table->unsignedBigInteger('registration_id');
            $table->foreign(['registration_id', 'congress_edition_id'], 'attendance_registration_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('registrations')->restrictOnDelete();
            $table->unsignedBigInteger('participant_id');
            $table->foreign(['participant_id', 'registration_id'], 'attendance_participant_registration_fk')
                ->references(['id', 'registration_id'])->on('participants')->restrictOnDelete();
            $table->unsignedInteger('occupant_version');
            $table->unsignedBigInteger('qr_credential_id')->nullable();
            $table->foreign(['qr_credential_id', 'registration_id'], 'attendance_qr_registration_fk')
                ->references(['id', 'registration_id'])->on('qr_credentials')->restrictOnDelete();
            $table->unsignedBigInteger('scan_request_id');
            $table->foreign(['scan_request_id', 'congress_edition_id'], 'attendance_scan_request_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('attendance_scan_requests')->restrictOnDelete();
            $table->enum('source', ['camera', 'qr_image', 'keyboard_scanner', 'manual', 'correction']);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('checked_in_at');
            $table->timestampTz('recorded_at')->useCurrent();
            $table->text('reason')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('void_reason')->nullable();
            $table->index(['congress_edition_id', 'voided_at', 'checked_in_at'], 'attendance_edition_active_time_idx');
            $table->index(['registration_id', 'voided_at']);
            $table->index(['participant_id', 'occupant_version']);
        });

        $indexes = [
            'CREATE UNIQUE INDEX qr_one_active_registration ON qr_credentials (registration_id) WHERE revoked_at IS NULL',
            'CREATE UNIQUE INDEX member_access_one_active ON participant_access_credentials (participant_id, purpose) WHERE revoked_at IS NULL',
            'CREATE UNIQUE INDEX representative_access_one_active ON representative_access_credentials (registration_id, purpose) WHERE revoked_at IS NULL',
            'CREATE UNIQUE INDEX attendance_one_active_slot ON attendance_records (participant_id) WHERE voided_at IS NULL',
        ];
        foreach ($indexes as $sql) {
            DB::statement($sql);
        }

        if (DB::getDriverName() === 'pgsql') {
            foreach (['qr_credentials', 'participant_access_credentials', 'representative_access_credentials'] as $table) {
                DB::statement("ALTER TABLE public.{$table} ADD CONSTRAINT {$table}_valid_token CHECK (token_hash ~ '^[0-9a-f]{64}$' AND length(token_ciphertext) > 0)");
                DB::statement("ALTER TABLE public.{$table} ADD CONSTRAINT {$table}_valid_expiry CHECK (expires_at IS NULL OR expires_at > issued_at)");
                DB::statement("ALTER TABLE public.{$table} ADD CONSTRAINT {$table}_valid_revocation CHECK ((revoked_at IS NULL AND revoked_by IS NULL AND revocation_reason IS NULL) OR (revoked_at IS NOT NULL AND revoked_at >= issued_at AND nullif(btrim(revocation_reason), '') IS NOT NULL))");
            }
            DB::statement("ALTER TABLE public.qr_credentials ADD CONSTRAINT qr_valid_scope CHECK ((kind = 'bulk' AND participant_id IS NULL AND occupant_version IS NULL) OR (kind = 'individual' AND participant_id IS NOT NULL AND occupant_version IS NOT NULL AND occupant_version > 0))");
            DB::statement('ALTER TABLE public.participant_access_credentials ADD CONSTRAINT member_access_valid_occupant CHECK (occupant_version > 0)');
            DB::statement("ALTER TABLE public.attendance_scan_requests ADD CONSTRAINT scan_request_valid_fingerprint CHECK (request_fingerprint ~ '^[0-9a-f]{64}$')");
            DB::statement("ALTER TABLE public.attendance_scan_requests ADD CONSTRAINT scan_request_valid_completion CHECK ((result = 'pending' AND completed_at IS NULL) OR (result <> 'pending' AND completed_at IS NOT NULL AND completed_at >= created_at))");
            DB::statement("ALTER TABLE public.attendance_records ADD CONSTRAINT attendance_valid_source CHECK (occupant_version > 0 AND ((source IN ('camera', 'qr_image', 'keyboard_scanner') AND qr_credential_id IS NOT NULL) OR (source IN ('manual', 'correction') AND qr_credential_id IS NULL AND nullif(btrim(reason), '') IS NOT NULL)))");
            DB::statement('ALTER TABLE public.attendance_records ADD CONSTRAINT attendance_valid_time CHECK (checked_in_at <= recorded_at)');
            DB::statement("ALTER TABLE public.attendance_records ADD CONSTRAINT attendance_valid_void CHECK ((voided_at IS NULL AND voided_by IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND voided_by IS NOT NULL AND voided_at >= recorded_at AND nullif(btrim(void_reason), '') IS NOT NULL))");

            foreach (['qr_credentials', 'participant_access_credentials', 'representative_access_credentials', 'attendance_scan_requests', 'attendance_records'] as $table) {
                DB::statement("ALTER TABLE public.{$table} ENABLE ROW LEVEL SECURITY");
            }

            // Preserve historical check-ins. Only the one-way void transition
            // is allowed; corrections create another record, not an overwrite.
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION public.mritcong_protect_attendance_record()
                RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Attendance history must be retained';
                    END IF;
                    IF OLD.voided_at IS NOT NULL OR NEW.voided_at IS NULL THEN
                        RAISE EXCEPTION 'Only a first-time attendance void is permitted';
                    END IF;
                    IF (to_jsonb(NEW) - ARRAY['voided_at', 'voided_by', 'void_reason'])
                        IS DISTINCT FROM
                       (to_jsonb(OLD) - ARRAY['voided_at', 'voided_by', 'void_reason']) THEN
                        RAISE EXCEPTION 'Attendance history cannot be rewritten';
                    END IF;
                    RETURN NEW;
                END;
                $$;
            SQL);
            DB::unprepared('CREATE TRIGGER attendance_record_protection BEFORE UPDATE OR DELETE ON public.attendance_records FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_attendance_record()');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_scan_requests');
        Schema::dropIfExists('representative_access_credentials');
        Schema::dropIfExists('participant_access_credentials');
        Schema::dropIfExists('qr_credentials');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS public.mritcong_protect_attendance_record()');
        }
    }
};
