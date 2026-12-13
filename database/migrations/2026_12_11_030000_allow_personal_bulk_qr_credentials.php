<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX qr_one_active_group ON qr_credentials (registration_id) WHERE revoked_at IS NULL AND participant_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX qr_one_active_person ON qr_credentials (participant_id) WHERE revoked_at IS NULL AND participant_id IS NOT NULL');
        DB::statement('DROP INDEX qr_one_active_registration');
    }
    public function down(): void
    {
        // Never destroy credentials to make an old application compatible.
        if (DB::table('qr_credentials')->select('registration_id')->whereNull('revoked_at')->groupBy('registration_id')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Personal tickets exist. Restore a compatible database backup or roll forward; do not discard issued credentials.');
        }
        DB::statement('CREATE UNIQUE INDEX qr_one_active_registration ON qr_credentials (registration_id) WHERE revoked_at IS NULL');
        DB::statement('DROP INDEX qr_one_active_person');
        DB::statement('DROP INDEX qr_one_active_group');
    }
};
