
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
        | Personnel Accounts
        |--------------------------------------------------------------------------
        */

        Schema::table('users', function (Blueprint $table) {
            $table->enum('account_type', [
                'super_admin',
                'committee',
            ])->default('committee');

            $table->boolean('is_active')->default(false);

            $table->timestampTz('last_login_at')->nullable();
            $table->timestampTz('deactivated_at')->nullable();

            $table->index(['account_type', 'is_active']);
        });

        /*
        |--------------------------------------------------------------------------
        | Single Active Super Administrator
        |--------------------------------------------------------------------------
        */

        DB::statement("
            CREATE UNIQUE INDEX users_one_active_super_admin
            ON users (account_type)
            WHERE account_type = 'super_admin'
            AND is_active = true
        ");

        /*
        |--------------------------------------------------------------------------
        | Congress Editions
        |--------------------------------------------------------------------------
        */

        Schema::create('congress_editions', function (Blueprint $table) {
            $table->id();

            $table->unsignedSmallInteger('edition_number')->unique();
            $table->unsignedSmallInteger('year');

            $table->string('title');
            $table->string('slug')->unique();

            $table->string('theme')->nullable();
            $table->string('tagline')->nullable();
            $table->text('description')->nullable();

            $table->string('host_institution')->nullable();
            $table->string('venue')->nullable();
            $table->text('venue_address')->nullable();

            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();

            $table->string('timezone')->default('Asia/Manila');
            $table->unsignedInteger('capacity')->nullable();

            $table->enum('status', [
                'draft',
                'published',
                'archived',
            ])->default('draft');

            $table->boolean('is_current')->default(false);

            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('archived_at')->nullable();

            $table->timestampsTz();

            $table->index(['year', 'status']);
        });

        /*
        |--------------------------------------------------------------------------
        | Single Current Congress Edition
        |--------------------------------------------------------------------------
        */

        DB::statement("
            CREATE UNIQUE INDEX congress_editions_one_current
            ON congress_editions (is_current)
            WHERE is_current = true
        ");

        /*
        |--------------------------------------------------------------------------
        | Institutions
        |--------------------------------------------------------------------------
        */

        Schema::create('institutions', function (Blueprint $table) {
            $table->id();

            $table->string('name')->unique();
            $table->string('abbreviation', 50)->nullable();

            $table->enum('type', [
                'college',
                'university',
                'school',
                'organization',
                'other',
            ])->nullable();

            $table->string('province')->nullable();
            $table->string('city_municipality')->nullable();
            $table->string('region')->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestampsTz();

            $table->index(['province', 'is_active']);
            $table->index('abbreviation');
        });

        /*
        |--------------------------------------------------------------------------
        | Edition-Specific Committee Memberships
        |--------------------------------------------------------------------------
        */

        Schema::create('edition_memberships', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('congress_edition_id')
                ->constrained('congress_editions')
                ->restrictOnDelete();

            $table->enum('committee_role', [
                'registration_committee',
                'competition_committee',
            ]);

            $table->boolean('is_active')->default(false);

            $table->foreignId('assigned_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampTz('activated_at')->nullable();
            $table->timestampTz('deactivated_at')->nullable();

            $table->timestampsTz();

            $table->unique([
                'user_id',
                'congress_edition_id',
                'committee_role',
            ], 'edition_memberships_unique_assignment');

            $table->index([
                'congress_edition_id',
                'committee_role',
                'is_active',
            ], 'edition_memberships_access_index');
        });

        /*
        |--------------------------------------------------------------------------
        | Additional PostgreSQL Integrity Constraints
        |--------------------------------------------------------------------------
        */

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                ALTER TABLE congress_editions
                ADD CONSTRAINT congress_editions_valid_dates
                CHECK (
                    end_date IS NULL
                    OR start_date IS NULL
                    OR end_date >= start_date
                )
            ");

            DB::statement("
                ALTER TABLE congress_editions
                ADD CONSTRAINT congress_editions_valid_capacity
                CHECK (capacity IS NULL OR capacity > 0)
            ");

            DB::statement("
                ALTER TABLE congress_editions
                ADD CONSTRAINT congress_editions_current_published
                CHECK (NOT is_current OR status = 'published')
            ");

            DB::statement("
                ALTER TABLE congress_editions
                ADD CONSTRAINT congress_editions_valid_number
                CHECK (edition_number > 0)
            ");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('edition_memberships');
        Schema::dropIfExists('institutions');
        Schema::dropIfExists('congress_editions');

        DB::statement("
            DROP INDEX IF EXISTS users_one_active_super_admin
        ");

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['account_type', 'is_active']);

            $table->dropColumn([
                'account_type',
                'is_active',
                'last_login_at',
                'deactivated_at',
            ]);
        });
    }
};
