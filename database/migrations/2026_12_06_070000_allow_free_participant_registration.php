<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement('ALTER TABLE registrations DROP CONSTRAINT registration_valid_slots');
        DB::statement("ALTER TABLE registrations ADD CONSTRAINT registration_valid_slots CHECK (paid_slots >= 0 AND free_slots >= 0 AND participant_count = paid_slots + free_slots AND ((kind = 'individual' AND participant_count = 1 AND (paid_slots = 1 OR (free_slots = 1 AND unit_fee_centavos = 0))) OR (kind = 'bulk' AND participant_count >= 2)))");
    }
    public function down(): void
    {
        DB::statement("SET LOCAL lock_timeout = '5s'");
        if (DB::table('registrations')->where('kind','individual')->where('free_slots',1)->exists()) throw new RuntimeException('Free individual registration history exists; do not roll back this migration.');
        DB::statement('ALTER TABLE registrations DROP CONSTRAINT registration_valid_slots');
        DB::statement("ALTER TABLE registrations ADD CONSTRAINT registration_valid_slots CHECK (paid_slots >= 0 AND free_slots >= 0 AND participant_count = paid_slots + free_slots AND ((kind = 'individual' AND participant_count = 1 AND paid_slots = 1) OR (kind = 'bulk' AND participant_count >= 2)))");
    }
};
