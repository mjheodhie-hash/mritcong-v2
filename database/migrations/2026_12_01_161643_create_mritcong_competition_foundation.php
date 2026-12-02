<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stable competition identity, separate from its published mechanics.
        Schema::create('competitions', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('congress_edition_id')->constrained()->restrictOnDelete();
            $table->string('slug');
            $table->boolean('is_active')->default(false);
            $table->timestampsTz();
            $table->unique(['congress_edition_id', 'slug']);
            $table->unique(['id', 'congress_edition_id'], 'competition_id_edition_unique');
        });

        Schema::create('competition_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('competition_id');
            $table->foreignId('congress_edition_id')->constrained()->restrictOnDelete();
            $table->foreign(['competition_id', 'congress_edition_id'], 'comp_version_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('competitions')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('title');
            $table->longText('mechanics')->nullable();
            $table->enum('format', ['individual', 'team']);
            $table->unsignedInteger('min_members');
            $table->unsignedInteger('max_members');
            $table->enum('coach_mode', ['none', 'separate', 'counted'])->default('none');
            $table->boolean('coach_required')->default(false);
            $table->unsignedBigInteger('fee_centavos')->nullable();
            $table->enum('fee_basis', ['per_entry', 'per_contestant'])->default('per_entry');
            $table->unsignedInteger('entry_capacity')->nullable();
            $table->timestampTz('registration_opens_at')->nullable();
            $table->timestampTz('registration_closes_at')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->string('venue')->nullable();
            $table->boolean('substitution_enabled')->default(false);
            $table->timestampTz('substitution_closes_at')->nullable();
            $table->jsonb('eligibility_rules')->nullable();
            $table->jsonb('form_fields')->nullable();
            $table->jsonb('submission_requirements')->nullable();
            $table->longText('registration_terms')->nullable();
            $table->longText('no_refund_policy')->nullable();
            $table->enum('status', ['draft', 'published', 'retired'])->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('retired_at')->nullable();
            $table->timestampsTz();
            $table->unique(['competition_id', 'version']);
            $table->unique(['id', 'competition_id', 'congress_edition_id'], 'comp_version_identity_unique');
        });

        Schema::create('competition_registrations', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('reference_code', 40)->unique();
            $table->unsignedBigInteger('competition_id');
            $table->unsignedBigInteger('competition_version_id');
            $table->foreignId('congress_edition_id')->constrained()->restrictOnDelete();
            $table->foreign(['competition_version_id', 'competition_id', 'congress_edition_id'], 'comp_entry_version_fk')
                ->references(['id', 'competition_id', 'congress_edition_id'])->on('competition_versions')->restrictOnDelete();
            $table->unsignedBigInteger('edition_setting_id');
            $table->foreign(['edition_setting_id', 'congress_edition_id'], 'comp_entry_settings_fk')
                ->references(['id', 'congress_edition_id'])->on('edition_settings')->restrictOnDelete();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('institution_name_snapshot');
            $table->string('team_name')->nullable();
            $table->string('contact_name');
            $table->string('contact_email');
            $table->string('contact_number', 40);
            $table->jsonb('additional_fields')->nullable();
            $table->char('currency', 3)->default('PHP');
            $table->unsignedBigInteger('amount_due_centavos');
            $table->jsonb('pricing_snapshot');
            $table->enum('source', ['public', 'internal']);
            $table->foreignId('encoded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('internal_reason')->nullable();
            $table->enum('status', ['pending', 'on_hold', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->timestampTz('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'congress_edition_id'], 'comp_entry_id_edition_unique');
            $table->unique(['id', 'competition_version_id'], 'comp_entry_id_version_unique');
            $table->index(['competition_id', 'status']);
            $table->index(['congress_edition_id', 'institution_id', 'status'], 'comp_entry_school_status_idx');
        });

        // A member references an existing attendee slot, never a new attendee.
        Schema::create('competition_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('competition_registration_id');
            $table->unsignedBigInteger('congress_edition_id');
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('registration_id');
            $table->foreign(['competition_registration_id', 'congress_edition_id'], 'comp_member_entry_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('competition_registrations')->restrictOnDelete();
            $table->foreign(['participant_id', 'registration_id'], 'comp_member_participant_fk')
                ->references(['id', 'registration_id'])->on('participants')->restrictOnDelete();
            $table->foreign(['registration_id', 'congress_edition_id'], 'comp_member_attendee_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('registrations')->restrictOnDelete();
            $table->unsignedInteger('occupant_version');
            $table->string('full_name_snapshot');
            $table->enum('member_role', ['contestant', 'coach']);
            $table->unsignedInteger('position');
            $table->foreignId('added_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('added_at');
            $table->foreignId('removed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('removed_at')->nullable();
            $table->text('removal_reason')->nullable();
            $table->timestampsTz();
            $table->index(['participant_id', 'occupant_version']);
        });

        // Private documents and external Drive video links are distinct types.
        Schema::create('competition_submissions', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('competition_registration_id')->constrained()->restrictOnDelete();
            $table->string('field_key', 100);
            $table->enum('kind', ['document', 'image', 'spreadsheet', 'receipt', 'evidence', 'drive_video']);
            $table->unsignedInteger('revision')->default(1);
            $table->string('disk', 50)->nullable();
            $table->string('storage_path', 1024)->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->text('external_url')->nullable();
            $table->timestampTz('sharing_confirmed_at')->nullable();
            $table->timestampTz('permissions_confirmed_at')->nullable();
            $table->enum('review_status', ['pending', 'verified', 'rejected'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at');
            $table->timestampTz('superseded_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'competition_registration_id'], 'comp_submission_entry_unique');
            $table->unique(['competition_registration_id', 'field_key', 'revision'], 'comp_submission_revision_unique');
            $table->unique(['disk', 'storage_path'], 'comp_submission_storage_unique');
            $table->index(['kind', 'sha256']);
        });

        Schema::create('competition_payment_claims', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('competition_registration_id')->constrained()->restrictOnDelete();
            $table->foreignId('edition_payment_method_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('receipt_submission_id');
            $table->foreign(['receipt_submission_id', 'competition_registration_id'], 'comp_claim_receipt_fk')
                ->references(['id', 'competition_registration_id'])->on('competition_submissions')->restrictOnDelete();
            $table->string('submitted_reference');
            $table->string('normalized_reference')->index();
            $table->unsignedBigInteger('submitted_amount_centavos');
            $table->timestampTz('reported_paid_at')->nullable();
            $table->enum('status', ['pending', 'on_hold', 'verified', 'rejected', 'superseded'])->default('pending');
            $table->unsignedBigInteger('previous_claim_id')->nullable();
            $table->unique(['id', 'competition_registration_id'], 'comp_claim_entry_unique');
            $table->foreign(['previous_claim_id', 'competition_registration_id'], 'comp_claim_previous_fk')
                ->references(['id', 'competition_registration_id'])->on('competition_payment_claims')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestampTz('submitted_at');
            $table->timestampsTz();
            $table->index(['competition_registration_id', 'status'], 'comp_claim_entry_status_idx');
        });

        // Reuse the verified financial transaction ledger across both modules.
        Schema::create('competition_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_transaction_id');
            $table->unsignedBigInteger('competition_registration_id');
            $table->foreignId('congress_edition_id')->constrained()->restrictOnDelete();
            $table->foreign(['payment_transaction_id', 'congress_edition_id'], 'comp_allocation_transaction_fk')
                ->references(['id', 'congress_edition_id'])->on('payment_transactions')->restrictOnDelete();
            $table->foreign(['competition_registration_id', 'congress_edition_id'], 'comp_allocation_entry_fk')
                ->references(['id', 'congress_edition_id'])->on('competition_registrations')->restrictOnDelete();
            $table->unsignedBigInteger('competition_payment_claim_id')->nullable();
            $table->foreign(['competition_payment_claim_id', 'competition_registration_id'], 'comp_allocation_claim_fk')
                ->references(['id', 'competition_registration_id'])->on('competition_payment_claims')->restrictOnDelete();
            $table->unsignedBigInteger('amount_centavos');
            $table->foreignId('allocated_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('allocated_at');
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestampsTz();
            $table->index(['payment_transaction_id', 'reversed_at'], 'comp_allocation_transaction_idx');
            $table->index(['competition_registration_id', 'reversed_at'], 'comp_allocation_entry_idx');
        });

        Schema::create('competition_policy_acknowledgments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('competition_registration_id');
            $table->unsignedBigInteger('competition_version_id');
            $table->foreign(['competition_registration_id', 'competition_version_id'], 'comp_ack_version_fk')
                ->references(['id', 'competition_version_id'])->on('competition_registrations')->restrictOnDelete();
            $table->enum('policy_type', ['registration_terms', 'no_refund']);
            $table->char('policy_content_hash', 64);
            $table->string('acknowledged_by_name');
            $table->enum('signer_capacity', ['participant', 'authorized_representative', 'guardian']);
            $table->enum('method', ['online', 'documented']);
            $table->unsignedBigInteger('evidence_submission_id')->nullable();
            $table->foreign(['evidence_submission_id', 'competition_registration_id'], 'comp_ack_evidence_fk')
                ->references(['id', 'competition_registration_id'])->on('competition_submissions')->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('acknowledged_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['competition_registration_id', 'policy_type'], 'comp_ack_policy_unique');
        });

        foreach ([
            'CREATE UNIQUE INDEX comp_one_published_version ON competition_versions (competition_id) WHERE status = \'published\'',
            'CREATE UNIQUE INDEX comp_one_active_member ON competition_members (competition_registration_id, participant_id) WHERE removed_at IS NULL',
            'CREATE UNIQUE INDEX comp_one_active_position ON competition_members (competition_registration_id, member_role, position) WHERE removed_at IS NULL',
            'CREATE UNIQUE INDEX comp_one_active_submission ON competition_submissions (competition_registration_id, field_key) WHERE superseded_at IS NULL',
            'CREATE UNIQUE INDEX comp_one_active_allocation ON competition_payment_allocations (payment_transaction_id, competition_registration_id) WHERE reversed_at IS NULL',
        ] as $sql) {
            DB::statement($sql);
        }

        if (DB::getDriverName() === 'pgsql') {
            $checks = [
                'competition_versions' => [
                    'comp_version_positive' => 'version > 0',
                    'comp_version_member_limits' => "min_members >= 1 AND max_members >= min_members AND (format <> 'individual' OR (min_members = 1 AND max_members = 1 AND coach_mode <> 'counted')) AND (coach_mode <> 'none' OR NOT coach_required) AND (coach_mode <> 'counted' OR max_members >= 2)",
                    'comp_version_fee_capacity' => '(fee_centavos IS NULL OR fee_centavos >= 0) AND (entry_capacity IS NULL OR entry_capacity > 0)',
                    'comp_version_registration_period' => 'registration_opens_at IS NULL OR registration_closes_at IS NULL OR registration_closes_at >= registration_opens_at',
                    'comp_version_event_period' => 'starts_at IS NULL OR ends_at IS NULL OR ends_at >= starts_at',
                    'comp_version_publication' => "status = 'draft' OR (published_at IS NOT NULL AND published_by IS NOT NULL AND fee_centavos IS NOT NULL)",
                ],
                'competition_registrations' => [
                    'comp_entry_amount' => "currency = 'PHP' AND amount_due_centavos >= 0",
                    'comp_entry_internal_evidence' => "source = 'public' OR (encoded_by IS NOT NULL AND internal_reason IS NOT NULL AND length(trim(internal_reason)) > 0)",
                    'comp_entry_review' => "status NOT IN ('approved', 'rejected', 'on_hold') OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)",
                    'comp_entry_approval' => "status <> 'approved' OR approved_at IS NOT NULL",
                ],
                'competition_members' => [
                    'comp_member_positive' => 'occupant_version > 0 AND position > 0',
                    'comp_member_removal' => '(removed_at IS NULL AND removed_by IS NULL AND removal_reason IS NULL) OR (removed_at >= added_at AND removed_at IS NOT NULL AND removed_by IS NOT NULL AND removal_reason IS NOT NULL AND length(trim(removal_reason)) > 0)',
                ],
                'competition_submissions' => [
                    'comp_submission_revision' => 'revision > 0',
                    'comp_submission_payload' => "(kind = 'drive_video' AND external_url IS NOT NULL AND disk IS NULL AND storage_path IS NULL AND size_bytes IS NULL AND sha256 IS NULL AND sharing_confirmed_at IS NOT NULL AND permissions_confirmed_at IS NOT NULL) OR (kind <> 'drive_video' AND external_url IS NULL AND disk IS NOT NULL AND storage_path IS NOT NULL AND original_name IS NOT NULL AND mime_type IS NOT NULL AND size_bytes IS NOT NULL AND size_bytes > 0 AND sha256 IS NOT NULL AND sharing_confirmed_at IS NULL AND permissions_confirmed_at IS NULL)",
                    'comp_submission_review' => "review_status = 'pending' OR (reviewed_at IS NOT NULL AND reviewed_by IS NOT NULL)",
                ],
                'competition_payment_claims' => [
                    'comp_claim_positive' => 'submitted_amount_centavos > 0',
                ],
                'competition_payment_allocations' => [
                    'comp_allocation_positive' => 'amount_centavos > 0',
                    'comp_allocation_reversal' => '(reversed_at IS NULL AND reversed_by IS NULL AND reversal_reason IS NULL) OR (reversed_at IS NOT NULL AND reversed_at >= allocated_at AND reversed_by IS NOT NULL AND reversal_reason IS NOT NULL AND length(trim(reversal_reason)) > 0)',
                ],
                'competition_policy_acknowledgments' => [
                    'comp_ack_documented_evidence' => "method = 'online' OR (evidence_submission_id IS NOT NULL AND recorded_by IS NOT NULL)",
                ],
            ];
            foreach ($checks as $table => $constraints) {
                foreach ($constraints as $name => $condition) {
                    DB::statement("ALTER TABLE public.{$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
                }
            }

            foreach ([
                'competitions', 'competition_versions', 'competition_registrations',
                'competition_members', 'competition_submissions', 'competition_payment_claims',
                'competition_payment_allocations', 'competition_policy_acknowledgments',
            ] as $table) {
                DB::statement("ALTER TABLE public.{$table} ENABLE ROW LEVEL SECURITY");
            }

            // Reuse the append-only history trigger from the registration migration.
            DB::unprepared('CREATE TRIGGER comp_policy_ack_append_only BEFORE UPDATE OR DELETE ON public.competition_policy_acknowledgments FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_registration_history()');
        }
    }

    public function down(): void
    {
        foreach ([
            'competition_policy_acknowledgments', 'competition_payment_allocations',
            'competition_payment_claims', 'competition_submissions', 'competition_members',
            'competition_registrations', 'competition_versions', 'competitions',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
