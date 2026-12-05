<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') throw new RuntimeException('Single-date migration requires PostgreSQL.');
        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement('LOCK TABLE congress_editions, edition_settings IN ACCESS EXCLUSIVE MODE');
        // Never broaden an active congress's attendance access during an upgrade.
        if (DB::table('congress_editions')->where('is_current', true)->orWhere('status','published')->exists()) {
            throw new RuntimeException('Conclude and archive the current congress before applying the single-date migration.');
        }
        Schema::table('congress_editions', function (Blueprint $table) {
            $table->date('congress_date')->nullable();
            $table->jsonb('legacy_date_range')->nullable();
        });
        DB::statement("UPDATE congress_editions SET congress_date = start_date WHERE start_date = end_date AND EXTRACT(YEAR FROM start_date) = year");
        DB::statement("UPDATE congress_editions SET legacy_date_range = jsonb_build_object('start_date',start_date,'end_date',end_date) WHERE congress_date IS NULL AND (start_date IS NOT NULL OR end_date IS NOT NULL)");
        DB::statement('ALTER TABLE congress_editions DROP CONSTRAINT congress_editions_valid_dates');
        Schema::table('congress_editions', fn (Blueprint $table) => $table->dropColumn(['start_date','end_date']));
        DB::statement("ALTER TABLE congress_editions ADD CONSTRAINT congress_editions_valid_congress_date CHECK ((congress_date IS NULL OR EXTRACT(YEAR FROM congress_date) = year) AND (status <> 'published' OR congress_date IS NOT NULL))");

        Schema::table('edition_settings', fn (Blueprint $table) => $table->jsonb('legacy_attendance_window')->nullable());
        DB::statement("UPDATE edition_settings SET legacy_attendance_window = jsonb_build_object('enabled',attendance_enabled,'opens_at',attendance_opens_at,'closes_at',attendance_closes_at)");
        DB::statement('ALTER TABLE edition_settings DROP CONSTRAINT settings_valid_attendance_period');
        Schema::table('edition_settings', fn (Blueprint $table) => $table->dropColumn(['attendance_enabled','attendance_opens_at','attendance_closes_at']));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') throw new RuntimeException('Single-date rollback requires PostgreSQL.');
        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement('LOCK TABLE congress_editions, edition_settings IN ACCESS EXCLUSIVE MODE');
        if (DB::table('congress_editions')->where('is_current',true)->orWhere('status','published')->exists()) {
            throw new RuntimeException('Refusing date-schema rollback while a congress is published.');
        }
        Schema::table('congress_editions', function (Blueprint $table) {
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
        });
        DB::statement("UPDATE congress_editions SET start_date = COALESCE(congress_date,(legacy_date_range->>'start_date')::date), end_date = COALESCE(congress_date,(legacy_date_range->>'end_date')::date)");
        DB::statement('ALTER TABLE congress_editions DROP CONSTRAINT congress_editions_valid_congress_date');
        Schema::table('congress_editions', fn (Blueprint $table) => $table->dropColumn(['congress_date','legacy_date_range']));
        DB::statement('ALTER TABLE congress_editions ADD CONSTRAINT congress_editions_valid_dates CHECK (end_date IS NULL OR start_date IS NULL OR end_date >= start_date)');
        Schema::table('edition_settings', function (Blueprint $table) {
            $table->boolean('attendance_enabled')->default(false);
            $table->timestampTz('attendance_opens_at')->nullable();
            $table->timestampTz('attendance_closes_at')->nullable();
        });
        DB::statement("UPDATE edition_settings SET attendance_enabled = COALESCE((legacy_attendance_window->>'enabled')::boolean,false), attendance_opens_at = (legacy_attendance_window->>'opens_at')::timestamptz, attendance_closes_at = (legacy_attendance_window->>'closes_at')::timestamptz");
        Schema::table('edition_settings', fn (Blueprint $table) => $table->dropColumn('legacy_attendance_window'));
        DB::statement('ALTER TABLE edition_settings ADD CONSTRAINT settings_valid_attendance_period CHECK (attendance_opens_at IS NULL OR attendance_closes_at IS NULL OR attendance_closes_at >= attendance_opens_at)');
    }
};
