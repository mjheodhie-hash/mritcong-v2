<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Attendance-only cleanup requires PostgreSQL.');
        }

        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement('LOCK TABLE public.attendance_scan_requests, public.snack_claims IN ACCESS EXCLUSIVE MODE');

        // Do not silently delete old records, even when public snack operations are retired.
        if (DB::table('snack_claims')->exists() || DB::table('attendance_scan_requests')->where('checkpoint', '<>', 'entry')->exists()) {
            throw new RuntimeException('Retired snack history exists; refusing removal. Review the historical records first.');
        }

        // Every remaining scan request is an attendance request: its IDs, references,
        // timestamps, fingerprints, result and response metadata remain intact.
        Schema::drop('snack_claims');
        Schema::table('attendance_scan_requests', function (Blueprint $table) {
            $table->dropUnique('scan_request_checkpoint_unique');
            $table->dropColumn('checkpoint');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Attendance-only rollback requires PostgreSQL.');
        }

        // Restore the previous empty optional structure, not any historical data.
        // The original migration is deliberately unchanged.
        $previous = require __DIR__.'/2026_12_13_120000_create_snack_claims.php';
        $previous->up();
    }
};
