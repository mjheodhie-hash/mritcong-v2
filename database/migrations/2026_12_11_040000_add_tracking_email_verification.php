<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('registration_email_verifications',function(Blueprint $t){
            $t->foreignId('tracking_policy_id')->nullable()->constrained('privacy_policies')->restrictOnDelete();
            $t->timestampTz('tracking_acknowledged_at')->nullable();
        });
        DB::statement("ALTER TABLE registration_email_verifications DROP CONSTRAINT registration_email_kind_check, ADD CONSTRAINT registration_email_kind_check CHECK (kind IN ('individual','bulk','competition','evaluation','tracking')), ADD CONSTRAINT tracking_email_privacy_check CHECK ((kind='tracking' AND tracking_policy_id IS NOT NULL AND tracking_acknowledged_at IS NOT NULL AND tracking_acknowledged_at <= requested_at) OR (kind<>'tracking' AND tracking_policy_id IS NULL AND tracking_acknowledged_at IS NULL))");
    }

    public function down(): void
    {
        if (DB::table('registration_email_verifications')->where('kind','tracking')->exists()) {
            throw new RuntimeException('Tracking verification history exists. Use an approved recovery plan.');
        }
        DB::statement("ALTER TABLE registration_email_verifications DROP CONSTRAINT tracking_email_privacy_check, DROP CONSTRAINT registration_email_kind_check, ADD CONSTRAINT registration_email_kind_check CHECK (kind IN ('individual','bulk','competition','evaluation'))");
        Schema::table('registration_email_verifications',function(Blueprint $t){
            $t->dropConstrainedForeignId('tracking_policy_id');
            $t->dropColumn('tracking_acknowledged_at');
        });
    }
};
