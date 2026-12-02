<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('congress_edition_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('template_key', 80);
            $table->unsignedInteger('version');
            $table->string('subject_template');
            // Plain text with allowlisted variables; HTML is rendered by trusted application code.
            $table->longText('body_template');
            $table->enum('status', ['draft', 'published', 'retired'])->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('retired_at')->nullable();
            $table->timestampsTz();
            $table->index(['template_key', 'status']);
        });

        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->char('idempotency_key', 64)->unique();
            $table->foreignId('congress_edition_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('email_template_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('branding_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('kind', [
                'registration_approved', 'registration_rejected',
                'competition_approved', 'competition_rejected',
                'committee_invitation', 'password_reset', 'email_verification',
                'participant_replacement', 'credential_changed',
                'certificate_issued', 'certificate_revoked',
            ]);
            // Linked records, not arbitrary public recipient addresses.
            $table->unsignedBigInteger('registration_id')->nullable();
            $table->foreign(['registration_id', 'congress_edition_id'], 'email_registration_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('registrations')->restrictOnDelete();
            $table->unsignedBigInteger('participant_id')->nullable();
            $table->foreign(['participant_id', 'registration_id'], 'email_participant_registration_fk')
                ->references(['id', 'registration_id'])->on('participants')->restrictOnDelete();
            $table->unsignedInteger('occupant_version')->nullable();
            $table->unsignedBigInteger('competition_registration_id')->nullable();
            $table->foreign(['competition_registration_id', 'congress_edition_id'], 'email_competition_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('competition_registrations')->restrictOnDelete();
            $table->foreignId('committee_invitation_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('certificate_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('qr_credential_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('participant_access_credential_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('representative_access_credential_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('recipient_type', ['individual', 'representative', 'member', 'competition_contact', 'personnel', 'invitee']);
            $table->string('recipient_email', 254);
            $table->string('recipient_name')->nullable();
            $table->string('sender_email', 254);
            $table->string('sender_name');
            // Encrypted at the application layer; never include this payload in logs or queue jobs.
            $table->text('payload_ciphertext')->nullable();
            $table->timestampTz('payload_purged_at')->nullable();
            $table->enum('status', [
                'pending', 'sending', 'retry_wait', 'accepted', 'delivered',
                'bounced', 'failed', 'uncertain', 'cancelled',
            ])->default('pending');
            $table->timestampTz('available_at')->useCurrent();
            $table->timestampTz('expires_at')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->timestampTz('lease_expires_at')->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->unsignedInteger('max_attempts')->default(5);
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('bounced_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('resend_of_id')->nullable()->constrained('email_messages')->restrictOnDelete();
            $table->text('resend_reason')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'available_at'], 'email_outbox_ready_idx');
            $table->index(['status', 'lease_expires_at'], 'email_outbox_lease_idx');
            $table->index(['congress_edition_id', 'kind', 'status'], 'email_edition_kind_status_idx');
            $table->index(['registration_id', 'kind']);
            $table->index(['participant_id', 'occupant_version']);
            $table->index(['competition_registration_id', 'kind'], 'email_comp_entry_kind_idx');
            $table->index('committee_invitation_id');
            $table->index('certificate_id');
        });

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

        Schema::create('email_delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('email_message_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->string('provider', 50);
            // Stable provider idempotency key for retries, if the provider supports it.
            $table->string('provider_request_key', 255)->nullable();
            $table->string('provider_message_id', 255)->nullable();
            $table->enum('status', ['started', 'accepted', 'failed', 'uncertain'])->default('started');
            $table->timestampTz('started_at')->useCurrent();
            $table->timestampTz('finished_at')->nullable();
            $table->boolean('retryable')->default(false);
            // Sanitized classifications only; do not persist raw SMTP responses, headers or bodies.
            $table->string('error_code', 100)->nullable();
            $table->string('provider_status_code', 50)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['email_message_id', 'attempt_number'], 'email_attempt_number_unique');
            $table->index(['provider', 'provider_message_id'], 'email_provider_message_idx');
        });

        foreach ([
            "CREATE UNIQUE INDEX email_template_global_version ON email_template_versions (template_key, version) WHERE congress_edition_id IS NULL",
            "CREATE UNIQUE INDEX email_template_edition_version ON email_template_versions (congress_edition_id, template_key, version) WHERE congress_edition_id IS NOT NULL",
            "CREATE UNIQUE INDEX email_template_global_published ON email_template_versions (template_key) WHERE congress_edition_id IS NULL AND status = 'published'",
            "CREATE UNIQUE INDEX email_template_edition_published ON email_template_versions (congress_edition_id, template_key) WHERE congress_edition_id IS NOT NULL AND status = 'published'",
            "CREATE UNIQUE INDEX email_one_open_attempt ON email_delivery_attempts (email_message_id) WHERE status = 'started'",
        ] as $sql) {
            DB::statement($sql);
        }

        if (DB::getDriverName() === 'pgsql') {
            $checks = [
                'email_template_versions' => [
                    'email_template_version_positive' => 'version > 0',
                    'email_template_publication' => "status = 'draft' OR (published_at IS NOT NULL AND published_by IS NOT NULL)",
                    'email_template_retirement' => "(status = 'retired') = (retired_at IS NOT NULL)",
                ],
                'email_messages' => [
                    'email_message_key_format' => "idempotency_key ~ '^[0-9a-f]{64}$'",
                    'email_message_scope' => '(registration_id IS NULL AND competition_registration_id IS NULL) OR congress_edition_id IS NOT NULL',
                    'email_message_occupant' => '(participant_id IS NULL AND occupant_version IS NULL) OR (participant_id IS NOT NULL AND registration_id IS NOT NULL AND occupant_version IS NOT NULL AND occupant_version > 0)',
                    'email_message_context' => "(kind IN ('registration_approved','registration_rejected') AND registration_id IS NOT NULL) OR (kind IN ('competition_approved','competition_rejected') AND competition_registration_id IS NOT NULL) OR (kind = 'committee_invitation' AND committee_invitation_id IS NOT NULL) OR (kind IN ('password_reset','email_verification') AND recipient_user_id IS NOT NULL) OR (kind IN ('participant_replacement','credential_changed') AND registration_id IS NOT NULL) OR (kind IN ('certificate_issued','certificate_revoked') AND certificate_id IS NOT NULL AND participant_id IS NOT NULL)",
                    'email_message_recipient' => "(recipient_type IN ('individual','representative') AND registration_id IS NOT NULL) OR (recipient_type = 'member' AND participant_id IS NOT NULL) OR (recipient_type = 'competition_contact' AND competition_registration_id IS NOT NULL) OR (recipient_type = 'personnel' AND recipient_user_id IS NOT NULL) OR (recipient_type = 'invitee' AND committee_invitation_id IS NOT NULL)",
                    'email_message_attempts' => 'max_attempts > 0 AND attempt_count >= 0 AND attempt_count <= max_attempts',
                    'email_message_lease' => "(status = 'sending' AND lease_token IS NOT NULL AND lease_expires_at IS NOT NULL) OR (status <> 'sending' AND lease_token IS NULL AND lease_expires_at IS NULL)",
                    'email_message_payload' => '(payload_ciphertext IS NOT NULL AND payload_purged_at IS NULL) OR (payload_ciphertext IS NULL AND payload_purged_at IS NOT NULL)',
                    'email_message_live_payload' => "status NOT IN ('pending','sending','retry_wait') OR payload_ciphertext IS NOT NULL",
                    'email_message_resend' => "(resend_of_id IS NULL AND resend_reason IS NULL) OR (resend_of_id IS NOT NULL AND resend_of_id <> id AND requested_by IS NOT NULL AND nullif(btrim(resend_reason), '') IS NOT NULL)",
                    'email_message_delivery_times' => "(status NOT IN ('accepted','delivered','bounced') OR accepted_at IS NOT NULL) AND (status <> 'delivered' OR delivered_at IS NOT NULL) AND (status <> 'bounced' OR bounced_at IS NOT NULL) AND (status <> 'failed' OR failed_at IS NOT NULL) AND (status <> 'cancelled' OR cancelled_at IS NOT NULL)",
                ],
                'email_attachments' => [
                    'email_attachment_valid_file' => "file_size_bytes > 0 AND file_sha256 ~ '^[0-9a-f]{64}$'",
                    'email_attachment_mime' => "(kind <> 'attendance_qr' OR mime_type = 'image/png') AND (kind <> 'certificate_pdf' OR mime_type = 'application/pdf')",
                ],
                'email_delivery_attempts' => [
                    'email_attempt_positive' => 'attempt_number > 0',
                    'email_attempt_completion' => "(status = 'started' AND finished_at IS NULL) OR (status <> 'started' AND finished_at IS NOT NULL AND finished_at >= started_at)",
                    'email_attempt_retryable' => "NOT retryable OR status = 'failed'",
                ],
            ];

            foreach ($checks as $table => $constraints) {
                foreach ($constraints as $name => $condition) {
                    DB::statement("ALTER TABLE public.{$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
                }
                DB::statement("ALTER TABLE public.{$table} ENABLE ROW LEVEL SECURITY");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_delivery_attempts');
        Schema::dropIfExists('email_attachments');
        Schema::dropIfExists('email_messages');
        Schema::dropIfExists('email_template_versions');
    }
};
