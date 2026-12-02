<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Composite keys prevent records from referring to another edition's settings.
        Schema::table('edition_settings', function (Blueprint $table) {
            $table->unique(['id', 'congress_edition_id'], 'settings_id_edition_unique');
        });

        Schema::create('registration_counters', function (Blueprint $table) {
            $table->enum('kind', ['individual', 'bulk', 'competition'])->primary();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestampsTz();
        });

        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('reference_code', 40)->unique();
            $table->foreignId('congress_edition_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('edition_setting_id');
            $table->foreign(['edition_setting_id', 'congress_edition_id'], 'registration_settings_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('edition_settings')->restrictOnDelete();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('institution_name_snapshot');
            $table->enum('kind', ['individual', 'bulk']);
            $table->enum('source', ['public', 'internal', 'walk_in']);
            $table->enum('status', ['pending', 'on_hold', 'approved', 'rejected', 'cancelled'])->default('pending');

            // The submitting attendee or authorized group representative.
            $table->string('contact_name');
            $table->string('contact_email');
            $table->string('contact_number', 40);
            $table->jsonb('additional_fields')->nullable();
            $table->boolean('representative_is_authorized')->default(false);
            $table->unsignedInteger('participant_count');
            $table->unsignedInteger('paid_slots');
            $table->unsignedInteger('free_slots')->default(0);
            $table->enum('faculty_count_mode', ['unknown', 'member_roles', 'count_only'])->default('unknown');
            $table->unsignedInteger('declared_faculty_count')->nullable();

            // Immutable fee quote, in PHP centavos, including any promotion.
            $table->char('currency', 3)->default('PHP');
            $table->unsignedBigInteger('unit_fee_centavos');
            $table->unsignedBigInteger('gross_centavos');
            $table->unsignedBigInteger('discount_centavos')->default(0);
            $table->unsignedBigInteger('amount_due_centavos');
            $table->jsonb('pricing_snapshot');
            $table->foreignId('encoded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('internal_reason')->nullable();
            $table->timestampTz('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'congress_edition_id'], 'registration_id_edition_unique');
            $table->unique(['id', 'edition_setting_id'], 'registration_id_setting_unique');
            $table->index(['congress_edition_id', 'status', 'kind'], 'registration_edition_status_kind_idx');
            $table->index(['congress_edition_id', 'institution_id', 'status'], 'registration_edition_school_idx');
            $table->index(['congress_edition_id', 'submitted_at']);
        });

        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('participant_code', 64)->unique();
            $table->foreignId('registration_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('slot_number');
            $table->unsignedInteger('occupant_version')->default(1);
            $table->string('full_name');
            $table->string('normalized_name');
            $table->string('email')->nullable();
            $table->string('contact_number', 40)->nullable();
            $table->enum('role', ['unknown', 'student', 'faculty', 'professional', 'other'])->default('unknown');
            $table->string('role_detail')->nullable();
            $table->jsonb('additional_fields')->nullable();
            $table->enum('fee_class', ['paid', 'free']);
            $table->unsignedBigInteger('slot_fee_centavos');
            $table->enum('status', ['active', 'withdrawn'])->default('active');
            $table->timestampTz('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('withdrawal_reason')->nullable();
            $table->timestampsTz();
            $table->unique(['registration_id', 'slot_number']);
            $table->unique(['id', 'registration_id'], 'participant_id_registration_unique');
            $table->index(['registration_id', 'status', 'role']);
            $table->index('normalized_name');
        });

        Schema::create('registration_files', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('registration_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['roster', 'receipt', 'replacement_roster', 'authorization', 'privacy_evidence', 'policy_evidence', 'internal_evidence', 'other']);
            $table->string('disk', 50);
            $table->string('storage_path', 1024);
            $table->string('original_name');
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('uploaded_at');
            $table->unique(['disk', 'storage_path']);
            $table->unique(['id', 'registration_id'], 'registration_file_id_registration_unique');
            $table->index(['registration_id', 'kind']);
            $table->index(['kind', 'sha256']);
        });

        Schema::create('participant_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('registration_id');
            $table->foreign(['participant_id', 'registration_id'], 'participant_revision_slot_fk')
                ->references(['id', 'registration_id'])->on('participants')->restrictOnDelete();
            $table->unsignedInteger('revision_number');
            $table->enum('kind', ['correction', 'replacement', 'withdrawal']);
            $table->unsignedInteger('previous_occupant_version');
            $table->unsignedInteger('new_occupant_version');
            $table->jsonb('before_values');
            $table->jsonb('after_values');
            $table->text('reason');
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('evidence_file_id')->nullable();
            $table->foreign(['evidence_file_id', 'registration_id'], 'participant_revision_evidence_fk')
                ->references(['id', 'registration_id'])->on('registration_files')->restrictOnDelete();
            $table->uuid('batch_id')->nullable();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->unique(['participant_id', 'revision_number']);
            $table->index('batch_id');
        });

        Schema::create('payment_claims', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('registration_id')->constrained()->restrictOnDelete();
            $table->foreignId('edition_payment_method_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('receipt_file_id');
            $table->foreign(['receipt_file_id', 'registration_id'], 'payment_claim_receipt_fk')
                ->references(['id', 'registration_id'])->on('registration_files')->restrictOnDelete();
            $table->string('submitted_reference');
            $table->string('normalized_reference')->index();
            $table->unsignedBigInteger('submitted_amount_centavos');
            $table->timestampTz('reported_paid_at')->nullable();
            $table->enum('status', ['pending', 'on_hold', 'verified', 'rejected', 'superseded'])->default('pending');
            $table->unsignedBigInteger('previous_claim_id')->nullable();
            $table->unique(['id', 'registration_id'], 'payment_claim_id_registration_unique');
            $table->foreign(['previous_claim_id', 'registration_id'], 'payment_claim_previous_fk')
                ->references(['id', 'registration_id'])->on('payment_claims')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestampTz('submitted_at');
            $table->timestampsTz();
            $table->index(['registration_id', 'status']);
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('congress_edition_id')->constrained()->restrictOnDelete();
            $table->foreignId('edition_payment_method_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('provider_name');
            // Hash of canonical provider and destination account identifiers, not the settings version.
            $table->char('account_fingerprint', 64);
            $table->string('verified_reference');
            $table->string('normalized_reference');
            $table->char('currency', 3)->default('PHP');
            $table->unsignedBigInteger('verified_amount_centavos');
            $table->timestampTz('paid_at')->nullable();
            $table->foreignId('verified_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('verified_at');
            $table->text('verification_notes');
            $table->jsonb('evidence_references')->nullable();
            $table->enum('status', ['verified', 'voided'])->default('verified');
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestampsTz();
            $table->unique(['account_fingerprint', 'normalized_reference'], 'payment_transaction_reference_unique');
            $table->unique(['id', 'congress_edition_id'], 'payment_transaction_id_edition_unique');
            $table->index(['congress_edition_id', 'status', 'verified_at'], 'payment_transaction_edition_idx');
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_transaction_id');
            $table->unsignedBigInteger('registration_id');
            $table->foreignId('congress_edition_id')->constrained()->restrictOnDelete();
            $table->foreign(['payment_transaction_id', 'congress_edition_id'], 'allocation_transaction_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('payment_transactions')->restrictOnDelete();
            $table->foreign(['registration_id', 'congress_edition_id'], 'allocation_registration_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('registrations')->restrictOnDelete();
            $table->unsignedBigInteger('payment_claim_id')->nullable();
            $table->foreign(['payment_claim_id', 'registration_id'], 'allocation_claim_registration_fk')
                ->references(['id', 'registration_id'])->on('payment_claims')->restrictOnDelete();
            $table->unsignedBigInteger('amount_centavos');
            $table->foreignId('allocated_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('allocated_at');
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestampsTz();
            $table->index(['registration_id', 'reversed_at']);
            $table->index(['payment_transaction_id', 'reversed_at'], 'allocation_transaction_active_idx');
        });

        Schema::create('registration_policy_acknowledgments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('registration_id');
            $table->unsignedBigInteger('edition_setting_id');
            $table->foreign(['registration_id', 'edition_setting_id'], 'registration_ack_setting_fk')
                ->references(['id', 'edition_setting_id'])->on('registrations')->restrictOnDelete();
            $table->enum('policy_type', ['registration_terms', 'no_refund']);
            $table->char('policy_content_hash', 64);
            $table->string('acknowledged_by_name');
            $table->enum('signer_capacity', ['participant', 'authorized_representative', 'guardian']);
            $table->enum('method', ['online', 'documented']);
            $table->unsignedBigInteger('evidence_file_id')->nullable();
            $table->foreign(['evidence_file_id', 'registration_id'], 'registration_ack_evidence_fk')
                ->references(['id', 'registration_id'])->on('registration_files')->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('acknowledged_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['registration_id', 'policy_type'], 'registration_ack_policy_unique');
        });

        DB::statement('CREATE UNIQUE INDEX payment_allocations_one_active ON payment_allocations (payment_transaction_id, registration_id) WHERE reversed_at IS NULL');

        if (DB::getDriverName() === 'pgsql') {
            $checks = [
                'registration_counters' => [
                    'counter_nonnegative' => 'last_number >= 0',
                ],
                'registrations' => [
                    'registration_valid_slots' => "paid_slots >= 0 AND free_slots >= 0 AND participant_count = paid_slots + free_slots AND ((kind = 'individual' AND participant_count = 1 AND paid_slots = 1) OR (kind = 'bulk' AND participant_count >= 2))",
                    'registration_valid_faculty' => "(declared_faculty_count IS NULL OR declared_faculty_count BETWEEN 0 AND participant_count) AND ((faculty_count_mode = 'unknown' AND declared_faculty_count IS NULL) OR (faculty_count_mode = 'count_only' AND declared_faculty_count IS NOT NULL) OR faculty_count_mode = 'member_roles')",
                    'registration_valid_price' => "currency = 'PHP' AND unit_fee_centavos >= 0 AND gross_centavos = participant_count::numeric * unit_fee_centavos AND discount_centavos = free_slots::numeric * unit_fee_centavos AND amount_due_centavos = gross_centavos - discount_centavos AND amount_due_centavos >= 0",
                    'registration_valid_source' => "(source = 'public' AND encoded_by IS NULL) OR (source IN ('internal', 'walk_in') AND encoded_by IS NOT NULL AND nullif(btrim(internal_reason), '') IS NOT NULL)",
                    'registration_valid_representative' => "kind <> 'bulk' OR representative_is_authorized",
                    'registration_valid_review' => "(reviewed_by IS NULL) = (reviewed_at IS NULL) AND (status NOT IN ('approved', 'rejected') OR reviewed_by IS NOT NULL) AND (status <> 'approved' OR approved_at IS NOT NULL) AND (status <> 'rejected' OR nullif(btrim(review_reason), '') IS NOT NULL)",
                ],
                'participants' => [
                    'participant_valid_slot' => "slot_number > 0 AND occupant_version > 0 AND slot_fee_centavos >= 0 AND (fee_class <> 'free' OR slot_fee_centavos = 0)",
                    'participant_valid_withdrawal' => "(status = 'active' AND withdrawn_at IS NULL AND withdrawn_by IS NULL) OR (status = 'withdrawn' AND withdrawn_at IS NOT NULL AND withdrawn_by IS NOT NULL AND nullif(btrim(withdrawal_reason), '') IS NOT NULL)",
                ],
                'registration_files' => [
                    'registration_file_valid_size_hash' => "size_bytes > 0 AND sha256 ~ '^[0-9a-f]{64}$'",
                ],
                'participant_revisions' => [
                    'participant_revision_valid_version' => "revision_number > 0 AND previous_occupant_version > 0 AND ((kind = 'replacement' AND new_occupant_version = previous_occupant_version + 1) OR (kind <> 'replacement' AND new_occupant_version = previous_occupant_version)) AND nullif(btrim(reason), '') IS NOT NULL",
                ],
                'payment_claims' => [
                    'payment_claim_valid_amount' => 'submitted_amount_centavos >= 0',
                    'payment_claim_valid_review' => "(reviewed_by IS NULL) = (reviewed_at IS NULL) AND (status NOT IN ('verified', 'rejected') OR reviewed_by IS NOT NULL) AND (status <> 'rejected' OR nullif(btrim(review_reason), '') IS NOT NULL)",
                ],
                'payment_transactions' => [
                    'payment_transaction_valid_amount' => "currency = 'PHP' AND verified_amount_centavos > 0 AND account_fingerprint ~ '^[0-9a-f]{64}$' AND nullif(btrim(normalized_reference), '') IS NOT NULL",
                    'payment_transaction_valid_void' => "(status = 'verified' AND voided_at IS NULL AND voided_by IS NULL) OR (status = 'voided' AND voided_at IS NOT NULL AND voided_by IS NOT NULL AND nullif(btrim(void_reason), '') IS NOT NULL)",
                ],
                'payment_allocations' => [
                    'payment_allocation_valid_amount' => 'amount_centavos > 0',
                    'payment_allocation_valid_reversal' => "(reversed_at IS NULL AND reversed_by IS NULL) OR (reversed_at IS NOT NULL AND reversed_by IS NOT NULL AND reversed_at >= allocated_at AND nullif(btrim(reversal_reason), '') IS NOT NULL)",
                ],
                'registration_policy_acknowledgments' => [
                    'registration_ack_valid_evidence' => "policy_content_hash ~ '^[0-9a-f]{64}$' AND (method <> 'documented' OR (evidence_file_id IS NOT NULL AND recorded_by IS NOT NULL))",
                ],
            ];

            foreach ($checks as $table => $constraints) {
                foreach ($constraints as $name => $condition) {
                    DB::statement("ALTER TABLE public.{$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
                }
                DB::statement("ALTER TABLE public.{$table} ENABLE ROW LEVEL SECURITY");
            }

            DB::unprepared(<<<'SQL'
                CREATE FUNCTION public.mritcong_protect_registration_history()
                RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'MRITCONG registration history is append-only';
                    RETURN NULL;
                END;
                $$;
            SQL);
            foreach (['participant_revisions', 'registration_policy_acknowledgments'] as $table) {
                DB::unprepared("CREATE TRIGGER {$table}_append_only BEFORE UPDATE OR DELETE ON public.{$table} FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_registration_history()");
            }

            DB::unprepared(<<<'SQL'
                CREATE FUNCTION public.mritcong_protect_participant_slot()
                RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Participant slots must be retained; use the withdrawal workflow';
                    END IF;
                    IF ROW(NEW.id, NEW.public_id, NEW.registration_id, NEW.participant_code, NEW.slot_number, NEW.fee_class, NEW.slot_fee_centavos)
                       IS DISTINCT FROM ROW(OLD.id, OLD.public_id, OLD.registration_id, OLD.participant_code, OLD.slot_number, OLD.fee_class, OLD.slot_fee_centavos) THEN
                        RAISE EXCEPTION 'Permanent participant slot identity and price cannot be changed';
                    END IF;
                    IF NEW.occupant_version < OLD.occupant_version OR NEW.occupant_version > OLD.occupant_version + 1 THEN
                        RAISE EXCEPTION 'Invalid occupant version change';
                    END IF;
                    RETURN NEW;
                END;
                $$;
            SQL);
            DB::unprepared('CREATE TRIGGER participant_slot_protection BEFORE UPDATE OR DELETE ON public.participants FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_participant_slot()');
        }
    }

    public function down(): void
    {
        foreach (['registration_policy_acknowledgments', 'payment_allocations', 'payment_transactions', 'payment_claims', 'participant_revisions', 'registration_files', 'participants', 'registrations', 'registration_counters'] as $table) {
            Schema::dropIfExists($table);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF Ephp -l $migration.FullNameXISTS public.mritcong_protect_participant_slot()');
            DB::statement('DROP FUNCTION IF EXISTS public.mritcong_protect_registration_history()');
        }
        Schema::table('edition_settings', function (Blueprint $table) {
            $table->dropUnique('settings_id_edition_unique');
        });
    }
};
