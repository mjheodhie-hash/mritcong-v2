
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
        | System and Edition Branding
        |--------------------------------------------------------------------------
        */

        Schema::create('branding_versions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('congress_edition_id')
                ->nullable()
                ->constrained('congress_editions')
                ->restrictOnDelete();

            $table->unsignedInteger('version');

            $table->string('system_name')->default('MRITCONG');
            $table->string('system_short_name')->default('MRITCONG');

            $table->string('logo_path', 1024)->nullable();
            $table->string('favicon_path', 1024)->nullable();

            $table->string('heading_font')->default('Manrope');
            $table->string('body_font')->default('DM Sans');

            $table->string('primary_color', 7)->default('#032902');
            $table->string('secondary_color', 7)->default('#1C8C02');
            $table->string('accent_color', 7)->default('#A4D140');
            $table->string('muted_accent_color', 7)->default('#D4E78E');
            $table->string('background_color', 7)->default('#EDF1FD');

            $table->string('surface_color', 7)->default('#FFFFFF');
            $table->string('text_color', 7)->default('#032902');

            $table->jsonb('component_settings')->nullable();
            $table->jsonb('email_branding')->nullable();
            $table->jsonb('report_branding')->nullable();
            $table->jsonb('public_content')->nullable();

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

            $table->index(['congress_edition_id', 'status']);
        });

        /*
        |--------------------------------------------------------------------------
        | Versioned Congress Edition Settings
        |--------------------------------------------------------------------------
        */

        Schema::create('edition_settings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('congress_edition_id')
                ->constrained('congress_editions')
                ->restrictOnDelete();

            $table->unsignedInteger('version');

            /*
            | Public Registration Controls
            */

            $table->boolean('public_individual_enabled')->default(false);
            $table->boolean('public_bulk_enabled')->default(false);
            $table->boolean('public_competition_enabled')->default(false);

            $table->timestampTz('individual_opens_at')->nullable();
            $table->timestampTz('individual_closes_at')->nullable();

            $table->timestampTz('bulk_opens_at')->nullable();
            $table->timestampTz('bulk_closes_at')->nullable();

            $table->timestampTz('competition_opens_at')->nullable();
            $table->timestampTz('competition_closes_at')->nullable();

            /*
            | Internal Registration Controls
            */

            $table->boolean('internal_participant_enabled')->default(false);
            $table->boolean('internal_competition_enabled')->default(false);
            $table->boolean('walk_in_enabled')->default(false);

            $table->boolean('allow_other_institutions')->default(false);

            /*
            | Registration Fees
            |
            | Monetary values are stored in integer centavos.
            | PHP 500.00 = 50000 centavos.
            */

            $table->char('currency', 3)->default('PHP');

            $table->unsignedBigInteger('regular_fee_centavos')->nullable();

            $table->boolean('early_bird_enabled')->default(false);
            $table->unsignedBigInteger('early_bird_fee_centavos')->nullable();

            $table->timestampTz('early_bird_starts_at')->nullable();
            $table->timestampTz('early_bird_ends_at')->nullable();

            /*
            | Bulk Registration and Promotional Rules
            */

            $table->unsignedInteger('minimum_bulk_size')->default(2);
            $table->unsignedInteger('maximum_bulk_size')->nullable();

            $table->boolean('bulk_promo_enabled')->default(false);

            $table->unsignedInteger('promo_paid_slots')->default(30);
            $table->unsignedInteger('promo_free_slots')->default(1);

            $table->enum('promo_basis', [
                'paying_slots',
                'total_slots',
            ])->default('paying_slots');

            $table->boolean('early_bird_bulk_promo_stackable')
                ->default(false);

            /*
            | Participant Management
            */

            $table->boolean('individual_substitution_enabled')
                ->default(false);

            $table->boolean('bulk_substitution_enabled')
                ->default(false);

            $table->timestampTz('substitution_closes_at')->nullable();

            $table->boolean('payment_resubmission_enabled')
                ->default(false);

            /*
            | Policy Acknowledgments
            */

            $table->longText('registration_terms')->nullable();
            $table->longText('no_refund_policy')->nullable();
            $table->longText('substitution_policy')->nullable();

            /*
            | Attendance
            */

            $table->boolean('attendance_enabled')->default(false);

            $table->timestampTz('attendance_opens_at')->nullable();
            $table->timestampTz('attendance_closes_at')->nullable();

            /*
            | Evaluation
            */

            $table->boolean('evaluation_enabled')->default(false);

            $table->timestampTz('evaluation_opens_at')->nullable();
            $table->timestampTz('evaluation_closes_at')->nullable();

            /*
            | Certificates and Email
            */

            $table->boolean('certificate_generation_enabled')
                ->default(false);

            $table->boolean('certificate_delivery_enabled')
                ->default(false);

            $table->boolean('approval_email_enabled')
                ->default(false);

            /*
            | Upload Limits
            |
            | All limits are stored in bytes.
            */

            $table->unsignedInteger('roster_max_bytes')
                ->default(2097152);

            $table->unsignedInteger('receipt_max_bytes')
                ->default(5242880);

            $table->unsignedInteger('supporting_document_max_bytes')
                ->default(10485760);

            $table->unsignedInteger('image_max_bytes')
                ->default(5242880);

            $table->unsignedInteger('roster_max_rows')
                ->default(500);

            /*
            | Configurable Form Fields and Module Options
            */

            $table->jsonb('participant_fields')->nullable();
            $table->jsonb('bulk_registration_options')->nullable();
            $table->jsonb('competition_options')->nullable();
            $table->jsonb('attendance_options')->nullable();
            $table->jsonb('evaluation_options')->nullable();
            $table->jsonb('certificate_options')->nullable();
            $table->jsonb('email_options')->nullable();

            /*
            | Version Publication
            */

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

            $table->unique([
                'congress_edition_id',
                'version',
            ], 'edition_settings_unique_version');

            $table->index(['congress_edition_id', 'status']);
        });

        /*
        |--------------------------------------------------------------------------
        | Payment Methods
        |--------------------------------------------------------------------------
        */

        Schema::create('edition_payment_methods', function (Blueprint $table) {
            $table->id();

            $table->foreignId('edition_setting_id')
                ->constrained('edition_settings')
                ->restrictOnDelete();

            $table->enum('method_type', [
                'bank_transfer',
                'e_wallet',
                'cash',
                'other',
            ]);

            $table->string('provider_name');
            $table->string('account_name')->nullable();
            $table->string('account_number')->nullable();

            $table->string('payment_qr_path', 1024)->nullable();

            $table->text('instructions')->nullable();

            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestampsTz();

            $table->index([
                'edition_setting_id',
                'is_active',
            ], 'payment_methods_settings_active_index');
        });

        /*
        |--------------------------------------------------------------------------
        | Congress Schedule
        |--------------------------------------------------------------------------
        */

        Schema::create('edition_schedule_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('edition_setting_id')
                ->constrained('edition_settings')
                ->restrictOnDelete();

            $table->string('title');
            $table->text('description')->nullable();

            $table->string('speaker_name')->nullable();
            $table->string('speaker_designation')->nullable();

            $table->string('venue')->nullable();

            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();

            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(false);

            $table->timestampsTz();

            $table->index([
                'edition_setting_id',
                'starts_at',
            ], 'schedule_settings_start_index');
        });

        /*
        |--------------------------------------------------------------------------
        | Edition-Specific Eligible Institutions
        |--------------------------------------------------------------------------
        */

        Schema::create('edition_institutions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('edition_setting_id')
                ->constrained('edition_settings')
                ->restrictOnDelete();

            $table->foreignId('institution_id')
                ->constrained('institutions')
                ->restrictOnDelete();

            $table->boolean('is_eligible')->default(true);

            $table->timestampsTz();

            $table->unique([
                'edition_setting_id',
                'institution_id',
            ], 'edition_institutions_unique_assignment');
        });

        /*
        |--------------------------------------------------------------------------
        | Branding Version Constraints
        |--------------------------------------------------------------------------
        */

        DB::statement("
            CREATE UNIQUE INDEX branding_global_unique_version
            ON branding_versions (version)
            WHERE congress_edition_id IS NULL
        ");

        DB::statement("
            CREATE UNIQUE INDEX branding_edition_unique_version
            ON branding_versions (
                congress_edition_id,
                version
            )
            WHERE congress_edition_id IS NOT NULL
        ");

        DB::statement("
            CREATE UNIQUE INDEX branding_global_one_published
            ON branding_versions (status)
            WHERE congress_edition_id IS NULL
            AND status = 'published'
        ");

        DB::statement("
            CREATE UNIQUE INDEX branding_edition_one_published
            ON branding_versions (congress_edition_id)
            WHERE congress_edition_id IS NOT NULL
            AND status = 'published'
        ");

        DB::statement("
            CREATE UNIQUE INDEX edition_settings_one_published
            ON edition_settings (congress_edition_id)
            WHERE status = 'published'
        ");

        /*
        |--------------------------------------------------------------------------
        | PostgreSQL Integrity Constraints
        |--------------------------------------------------------------------------
        */

        if (DB::getDriverName() === 'pgsql') {

            foreach ([
                'branding_versions',
                'edition_settings',
            ] as $table) {
                DB::statement("
                    ALTER TABLE {$table}
                    ADD CONSTRAINT {$table}_valid_version
                    CHECK (version > 0)
                ");

                DB::statement("
                    ALTER TABLE {$table}
                    ADD CONSTRAINT {$table}_valid_publication
                    CHECK (
                        status = 'draft'
                        OR (
                            published_at IS NOT NULL
                            AND published_by IS NOT NULL
                        )
                    )
                ");
            }

            DB::statement("
                ALTER TABLE edition_settings
                ADD CONSTRAINT settings_valid_fees
                CHECK (
                    currency = 'PHP'
                    AND (
                        regular_fee_centavos IS NULL
                        OR regular_fee_centavos >= 0
                    )
                    AND (
                        early_bird_fee_centavos IS NULL
                        OR early_bird_fee_centavos >= 0
                    )
                    AND (
                        NOT early_bird_enabled
                        OR (
                            regular_fee_centavos IS NOT NULL
                            AND early_bird_fee_centavos IS NOT NULL
                            AND early_bird_fee_centavos
                                <= regular_fee_centavos
                            AND early_bird_ends_at IS NOT NULL
                        )
                    )
                )
            ");

            DB::statement("
                ALTER TABLE edition_settings
                ADD CONSTRAINT settings_valid_bulk_size
                CHECK (
                    minimum_bulk_size >= 2
                    AND (
                        maximum_bulk_size IS NULL
                        OR maximum_bulk_size >= minimum_bulk_size
                    )
                    AND (
                        maximum_bulk_size IS NULL
                        OR maximum_bulk_size <= roster_max_rows
                    )
                    AND minimum_bulk_size <= roster_max_rows
                )
            ");

            DB::statement("
                ALTER TABLE edition_settings
                ADD CONSTRAINT settings_valid_promotion
                CHECK (
                    promo_paid_slots > 0
                    AND promo_free_slots > 0
                    AND (
                        promo_basis != 'total_slots'
                        OR promo_free_slots < promo_paid_slots
                    )
                )
            ");

            DB::statement("
                ALTER TABLE edition_settings
                ADD CONSTRAINT settings_valid_upload_limits
                CHECK (
                    roster_max_bytes > 0
                    AND receipt_max_bytes > 0
                    AND supporting_document_max_bytes > 0
                    AND image_max_bytes > 0
                    AND roster_max_rows >= 2
                )
            ");

            /*
            | Validate all configured opening and closing periods.
            */

            $periods = [
                'individual' => [
                    'individual_opens_at',
                    'individual_closes_at',
                ],
                'bulk' => [
                    'bulk_opens_at',
                    'bulk_closes_at',
                ],
                'competition' => [
                    'competition_opens_at',
                    'competition_closes_at',
                ],
                'early_bird' => [
                    'early_bird_starts_at',
                    'early_bird_ends_at',
                ],
                'attendance' => [
                    'attendance_opens_at',
                    'attendance_closes_at',
                ],
                'evaluation' => [
                    'evaluation_opens_at',
                    'evaluation_closes_at',
                ],
            ];

            foreach ($periods as $name => [$start, $end]) {
                DB::statement("
                    ALTER TABLE edition_settings
                    ADD CONSTRAINT settings_valid_{$name}_period
                    CHECK (
                        {$start} IS NULL
                        OR {$end} IS NULL
                        OR {$end} >= {$start}
                    )
                ");
            }

            DB::statement("
                ALTER TABLE edition_schedule_items
                ADD CONSTRAINT schedule_valid_period
                CHECK (
                    ends_at IS NULL
                    OR ends_at >= starts_at
                )
            ");

            foreach ([
                'primary_color',
                'secondary_color',
                'accent_color',
                'muted_accent_color',
                'background_color',
                'surface_color',
                'text_color',
            ] as $column) {
                DB::statement("
                    ALTER TABLE branding_versions
                    ADD CONSTRAINT branding_valid_{$column}
                    CHECK ({$column} ~ '^#[0-9A-Fa-f]{6}$')
                ");
            }

            /*
            | Prevent direct public API access through RLS.
            */

            foreach ([
                'branding_versions',
                'edition_settings',
                'edition_payment_methods',
                'edition_schedule_items',
                'edition_institutions',
            ] as $table) {
                DB::statement("
                    ALTER TABLE public.{$table}
                    ENABLE ROW LEVEL SECURITY
                ");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('edition_institutions');
        Schema::dropIfExists('edition_schedule_items');
        Schema::dropIfExists('edition_payment_methods');
        Schema::dropIfExists('edition_settings');
        Schema::dropIfExists('branding_versions');
    }
};
