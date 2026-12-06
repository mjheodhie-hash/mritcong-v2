<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('registration_email_verifications',function(Blueprint $t){
            $t->foreignId('participant_id')->nullable()->constrained('participants')->restrictOnDelete();
            $t->unsignedInteger('occupant_version')->nullable();
            $t->index(['participant_id','occupant_version','email'],'evaluation_email_participant_idx');
        });
        DB::statement("ALTER TABLE registration_email_verifications DROP CONSTRAINT registration_email_kind_check, ADD CONSTRAINT registration_email_kind_check CHECK (kind IN ('individual','bulk','competition','evaluation')), ADD CONSTRAINT evaluation_email_occupant_check CHECK ((kind='evaluation' AND participant_id IS NOT NULL AND occupant_version IS NOT NULL AND occupant_version>0) OR (kind<>'evaluation' AND participant_id IS NULL AND occupant_version IS NULL))");
        // Non-unique index deliberately preserves historical duplicates. They must be resolved by authorized staff.
        DB::statement('CREATE INDEX participants_evaluation_email_idx ON participants (lower(btrim(email))) WHERE email IS NOT NULL');
    }
    public function down(): void {
        // Never silently delete real mailbox verification evidence during a rollback.
        if(DB::table('registration_email_verifications')->where('kind','evaluation')->exists())throw new RuntimeException('Evaluation verification records exist; use an approved recovery plan.');
        DB::statement('DROP INDEX participants_evaluation_email_idx');
        DB::statement("ALTER TABLE registration_email_verifications DROP CONSTRAINT evaluation_email_occupant_check, DROP CONSTRAINT registration_email_kind_check, ADD CONSTRAINT registration_email_kind_check CHECK (kind IN ('individual','bulk','competition'))");
        Schema::table('registration_email_verifications',function(Blueprint $t){$t->dropIndex('evaluation_email_participant_idx');$t->dropConstrainedForeignId('participant_id');$t->dropColumn('occupant_version');});
    }
};
