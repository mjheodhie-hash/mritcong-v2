
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Committee Invitations
        |--------------------------------------------------------------------------
        */

        Schema::create('committee_invitations', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();

            $table->string('full_name');
            $table->string('email');

            $table->foreignId('congress_edition_id')
                ->constrained('congress_editions')
                ->restrictOnDelete();

            $table->enum('committee_role', [
                'registration_committee',
                'competition_committee',
            ]);

            $table->char('token_hash', 64)->unique();

            $table->foreignId('invited_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('accepted_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('revoked_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();

            $table->text('revocation_reason')->nullable();

            $table->timestampsTz();

            $table->index([
                'email',
                'congress_edition_id',
            ], 'invitations_email_edition_index');

            $table->index('expires_at');
        });

        /*
        |--------------------------------------------------------------------------
        | Versioned Privacy Policies
        |--------------------------------------------------------------------------
        */

        Schema::create('privacy_policies', function (Blueprint $table) {
            $table->id();

            $table->foreignId('congress_edition_id')
                ->nullable()
                ->constrained('congress_editions')
                ->restrictOnDelete();

            $table->enum('audience', [
                'personnel',
                'participant',
                'representative',
            ]);

            $table->unsignedInteger('version');

            $table->string('title');
            $table->longText('content');
            $table->char('content_hash', 64);

            $table->enum('status', [
                'draft',
                'published',
                'retired',
            ])->default('draft');

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('published_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('retired_at')->nullable();

            $table->timestampsTz();

            $table->index(['audience', 'status']);
        });

        /*
        |--------------------------------------------------------------------------
        | Privacy Acknowledgments
        |--------------------------------------------------------------------------
        */

        Schema::create('privacy_acknowledgments', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();

            $table->foreignId('privacy_policy_id')
                ->constrained('privacy_policies')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->uuid('subject_reference')->nullable();

            $table->foreignId('congress_edition_id')
                ->nullable()
                ->constrained('congress_editions')
                ->restrictOnDelete();

            $table->enum('context', [
                'personnel_login',
                'personnel_invitation',
                'individual_registration',
                'bulk_registration',
                'competition_registration',
                'internal_registration',
            ]);

            $table->enum('method', [
                'online',
                'documented',
            ])->default('online');

            $table->char('policy_content_hash', 64);

            $table->timestampTz('acknowledged_at');

            $table->string('evidence_path', 1024)->nullable();

            $table->foreignId('recorded_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampTz('created_at')->useCurrent();

            $table->index([
                'user_id',
                'privacy_policy_id',
            ], 'privacy_ack_user_policy_index');

            $table->index([
                'subject_reference',
                'privacy_policy_id',
            ], 'privacy_ack_subject_policy_index');

            $table->index([
                'congress_edition_id',
                'acknowledged_at',
            ], 'privacy_ack_edition_date_index');
        });

        /*
        |--------------------------------------------------------------------------
        | Audit Logs
        |--------------------------------------------------------------------------
        */

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();

            $table->foreignId('congress_edition_id')
                ->nullable()
                ->constrained('congress_editions')
                ->restrictOnDelete();

            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->enum('actor_type', [
                'personnel',
                'public',
                'system',
            ]);

            $table->string('actor_role', 100)->nullable();

            $table->string('module', 100);
            $table->string('action', 150);

            $table->string('subject_type', 100)->nullable();
            $table->string('subject_id', 100)->nullable();

            $table->enum('result', [
                'success',
                'failure',
                'blocked',
            ]);

            $table->jsonb('before_values')->nullable();
            $table->jsonb('after_values')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->jsonb('evidence_references')->nullable();

            $table->text('reason')->nullable();

            $table->uuid('request_id')->nullable();
            $table->uuid('batch_id')->nullable();

            $table->timestampTz('occurred_at')->useCurrent();

            $table->index([
                'congress_edition_id',
                'occurred_at',
            ], 'audit_edition_date_index');

            $table->index([
                'actor_user_id',
                'occurred_at',
            ], 'audit_actor_date_index');

            $table->index([
                'module',
                'action',
                'occurred_at',
            ], 'audit_module_action_index');

            $table->index([
                'subject_type',
                'subject_id',
            ], 'audit_subject_index');

            $table->index('request_id');
            $table->index('batch_id');
        });

        /*
        |--------------------------------------------------------------------------
        | Unique Outstanding Committee Invitation
        |--------------------------------------------------------------------------
        |
        | Resending an invitation requires revoking the previous unused
        | invitation before issuing another one.
        |
        */

        DB::statement("
            CREATE UNIQUE INDEX invitations_one_outstanding
            ON committee_invitations (
                lower(email),
                congress_edition_id,
                committee_role
            )
            WHERE accepted_at IS NULL
            AND revoked_at IS NULL
        ");

        /*
        |--------------------------------------------------------------------------
        | Unique Privacy Policy Versions
        |--------------------------------------------------------------------------
        */

        DB::statement("
            CREATE UNIQUE INDEX privacy_global_unique_version
            ON privacy_policies (audience, version)
            WHERE congress_edition_id IS NULL
        ");

        DB::statement("
            CREATE UNIQUE INDEX privacy_edition_unique_version
            ON privacy_policies (
                congress_edition_id,
                audience,
                version
            )
            WHERE congress_edition_id IS NOT NULL
        ");

        /*
        |--------------------------------------------------------------------------
        | One Published Privacy Policy Per Scope and Audience
        |--------------------------------------------------------------------------
        */

        DB::statement("
            CREATE UNIQUE INDEX privacy_global_one_published
            ON privacy_policies (audience)
            WHERE congress_edition_id IS NULL
            AND status = 'published'
        ");

        DB::statement("
            CREATE UNIQUE INDEX privacy_edition_one_published
            ON privacy_policies (
                congress_edition_id,
                audience
            )
            WHERE congress_edition_id IS NOT NULL
            AND status = 'published'
        ");

        /*
        |--------------------------------------------------------------------------
        | PostgreSQL Integrity and Security
        |--------------------------------------------------------------------------
        */

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                ALTER TABLE committee_invitations
                ADD CONSTRAINT invitations_valid_expiration
                CHECK (expires_at > issued_at)
            ");

            DB::statement("
                ALTER TABLE committee_invitations
                ADD CONSTRAINT invitations_valid_acceptance
                CHECK (
                    (accepted_at IS NULL AND accepted_by IS NULL)
                    OR
                    (accepted_at IS NOT NULL
                     AND accepted_by IS NOT NULL
                     AND accepted_at >= issued_at
                     AND accepted_at <= expires_at)
                )
            ");

            DB::statement("
                ALTER TABLE committee_invitations
                ADD CONSTRAINT invitations_valid_revocation
                CHECK (
                    (revoked_at IS NULL AND revoked_by IS NULL)
                    OR
                    (revoked_at IS NOT NULL
                     AND revoked_by IS NOT NULL
                     AND revoked_at >= issued_at)
                )
            ");

            DB::statement("
                ALTER TABLE committee_invitations
                ADD CONSTRAINT invitations_exclusive_outcome
                CHECK (
                    accepted_at IS NULL
                    OR revoked_at IS NULL
                )
            ");

            DB::statement("
                ALTER TABLE privacy_policies
                ADD CONSTRAINT privacy_policies_valid_version
                CHECK (version > 0)
            ");

            DB::statement("
                ALTER TABLE privacy_policies
                ADD CONSTRAINT privacy_policies_valid_publication
                CHECK (
                    status = 'draft'
                    OR
                    (published_at IS NOT NULL
                     AND published_by IS NOT NULL)
                )
            ");

            DB::statement("
                ALTER TABLE privacy_acknowledgments
                ADD CONSTRAINT privacy_acknowledgments_valid_subject
                CHECK (
                    (user_id IS NOT NULL AND subject_reference IS NULL)
                    OR
                    (user_id IS NULL AND subject_reference IS NOT NULL)
                )
            ");

            DB::statement("
                ALTER TABLE privacy_acknowledgments
                ADD CONSTRAINT privacy_acknowledgments_valid_evidence
                CHECK (
                    method = 'online'
                    OR
                    (evidence_path IS NOT NULL
                     AND recorded_by IS NOT NULL)
                )
            ");

            DB::statement("
                ALTER TABLE audit_logs
                ADD CONSTRAINT audit_logs_valid_actor
                CHECK (
                    (actor_type = 'personnel'
                     AND actor_user_id IS NOT NULL)
                    OR
                    (actor_type IN ('public', 'system')
                     AND actor_user_id IS NULL)
                )
            ");

            /*
            | Enable RLS as an additional safeguard.
            | No direct public API access policies are created.
            */

            foreach ([
                'committee_invitations',
                'privacy_policies',
                'privacy_acknowledgments',
                'audit_logs',
            ] as $table) {
                DB::statement(
                    "ALTER TABLE public.{$table}
                    ENABLE ROW LEVEL SECURITY"
                );
            }

            /*
            | Prevent ordinary updates and deletions of audit records.
            */

            DB::unprepared(<<<'SQL'
                CREATE FUNCTION public.mritcong_protect_audit_logs()
                RETURNS trigger
                LANGUAGE plpgsql
                AS $$
                BEGIN
                    RAISE EXCEPTION
                        'MRITCONG audit records cannot be modified or deleted';
                    RETURN NULL;
                END;
                $$;
            SQL);

            DB::unprepared("
                CREATE TRIGGER audit_logs_append_only
                BEFORE UPDATE OR DELETE
                ON public.audit_logs
                FOR EACH ROW
                EXECUTE FUNCTION
                    public.mritcong_protect_audit_logs()
            ");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                DROP TRIGGER IF EXISTS audit_logs_append_only
                ON public.audit_logs
            ");

            DB::statement("
                DROP FUNCTION IF EXISTS
                public.mritcong_protect_audit_logs()
            ");
        }

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('privacy_acknowledgments');
        Schema::dropIfExists('privacy_policies');
        Schema::dropIfExists('committee_invitations');
    }
};
