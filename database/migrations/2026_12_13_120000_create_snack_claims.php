<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        // Preserve the existing entry attendance and evaluation foreign keys.
        Schema::table('attendance_scan_requests', function (Blueprint $table) {
            $table->enum('checkpoint', ['entry', 'am_snack', 'pm_snack'])->default('entry');
            $table->unique(['id','congress_edition_id','checkpoint'],'scan_request_checkpoint_unique');
        });
        Schema::create('snack_claims', function (Blueprint $table) {
            $table->id();
            $table->enum('checkpoint', ['am_snack', 'pm_snack']);
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('congress_edition_id');
            $table->unsignedBigInteger('registration_id');
            $table->foreign(['registration_id', 'congress_edition_id'], 'snack_registration_edition_fk')
                ->references(['id', 'congress_edition_id'])->on('registrations')->restrictOnDelete();
            $table->unsignedBigInteger('participant_id');
            $table->foreign(['participant_id', 'registration_id'], 'snack_participant_registration_fk')
                ->references(['id', 'registration_id'])->on('participants')->restrictOnDelete();
            $table->unsignedInteger('occupant_version');
            $table->unsignedBigInteger('qr_credential_id')->nullable();
            $table->foreign(['qr_credential_id', 'registration_id'], 'snack_qr_registration_fk')
                ->references(['id', 'registration_id'])->on('qr_credentials')->restrictOnDelete();
            $table->unsignedBigInteger('scan_request_id');
            $table->foreign(['scan_request_id', 'congress_edition_id','checkpoint'], 'snack_scan_request_edition_fk')
                ->references(['id', 'congress_edition_id','checkpoint'])->on('attendance_scan_requests')->restrictOnDelete();
            $table->enum('source', ['camera', 'qr_image', 'keyboard_scanner', 'manual', 'correction']);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('checked_in_at');
            $table->timestampTz('recorded_at')->useCurrent();
            $table->text('reason')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('void_reason')->nullable();
            $table->index(['congress_edition_id', 'voided_at', 'checked_in_at'], 'snack_edition_active_time_idx');
            $table->index(['registration_id', 'voided_at']);
            $table->index(['participant_id', 'occupant_version']);
            $table->index(['congress_edition_id', 'checkpoint', 'voided_at']);
        });

        DB::statement('CREATE UNIQUE INDEX snack_one_active_slot_checkpoint ON snack_claims (participant_id, checkpoint) WHERE voided_at IS NULL');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE public.snack_claims ADD CONSTRAINT snack_valid_source CHECK (occupant_version > 0 AND ((source IN ('camera', 'qr_image', 'keyboard_scanner') AND qr_credential_id IS NOT NULL) OR (source IN ('manual', 'correction') AND qr_credential_id IS NULL AND nullif(btrim(reason), '') IS NOT NULL)))");
            DB::statement('ALTER TABLE public.snack_claims ADD CONSTRAINT snack_valid_time CHECK (checked_in_at <= recorded_at)');
            DB::statement("ALTER TABLE public.snack_claims ADD CONSTRAINT snack_valid_void CHECK ((voided_at IS NULL AND voided_by IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND voided_by IS NOT NULL AND voided_at >= recorded_at AND nullif(btrim(void_reason), '') IS NOT NULL))");
            DB::statement('ALTER TABLE public.snack_claims ENABLE ROW LEVEL SECURITY');
            DB::unprepared('CREATE TRIGGER snack_record_protection BEFORE UPDATE OR DELETE ON public.snack_claims FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_attendance_record()');
        }
    }
    public function down(): void {
        if (DB::table('snack_claims')->exists() || DB::table('attendance_scan_requests')->where('checkpoint','<>','entry')->exists()) {
            throw new RuntimeException('Snack checkpoint history exists. Refusing destructive rollback.');
        }
        Schema::dropIfExists('snack_claims');
        Schema::table('attendance_scan_requests', function (Blueprint $table) { $table->dropUnique('scan_request_checkpoint_unique'); $table->dropColumn('checkpoint'); });
    }
};
