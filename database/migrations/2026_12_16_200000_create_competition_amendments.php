<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('competition_amendments', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('competition_registration_id');
            $table->unsignedBigInteger('congress_edition_id');
            $table->foreign(['competition_registration_id','congress_edition_id'],'comp_amend_entry_fk')
                ->references(['id','congress_edition_id'])->on('competition_registrations')->restrictOnDelete();
            $table->char('base_revision',64);
            $table->jsonb('proposal');
            $table->unsignedBigInteger('previous_due');
            $table->unsignedBigInteger('proposed_due');
            $table->unsignedBigInteger('previous_verified');
            $table->unsignedBigInteger('evidence_submission_id');
            $table->foreign(['evidence_submission_id','competition_registration_id'],'comp_amend_evidence_fk')
                ->references(['id','competition_registration_id'])->on('competition_submissions')->restrictOnDelete();
            $table->unsignedBigInteger('supplement_claim_id')->nullable()->unique();
            $table->foreign(['supplement_claim_id','competition_registration_id'],'comp_amend_claim_fk')
                ->references(['id','competition_registration_id'])->on('competition_payment_claims')->restrictOnDelete();
            $table->enum('status',['pending','approved','rejected'])->default('pending');
            $table->enum('settlement_status',['none','required'])->default('none');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->timestampTz('requested_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('decision_reason')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->jsonb('effective_snapshot')->nullable();
            $table->index(['competition_registration_id','id']);
        });
        DB::statement("CREATE UNIQUE INDEX comp_one_pending_amendment ON competition_amendments (competition_registration_id) WHERE status = 'pending'");
        DB::statement("ALTER TABLE competition_amendments ADD CONSTRAINT comp_amend_amounts CHECK (previous_due >= 0 AND previous_verified = previous_due AND proposed_due >= previous_due AND ((proposed_due = previous_due AND supplement_claim_id IS NULL) OR (proposed_due > previous_due AND supplement_claim_id IS NOT NULL)))");
        DB::statement("ALTER TABLE competition_amendments ADD CONSTRAINT comp_amend_decision CHECK ((status = 'pending' AND decided_by IS NULL AND decided_at IS NULL AND decision_reason IS NULL AND effective_snapshot IS NULL AND settlement_status = 'none') OR (status <> 'pending' AND decided_by IS NOT NULL AND decided_at IS NOT NULL AND decided_at >= requested_at AND decision_reason IS NOT NULL AND length(trim(decision_reason)) > 0 AND (proposed_due = previous_due OR decided_by <> requested_by) AND ((status = 'approved' AND effective_snapshot IS NOT NULL AND settlement_status = 'none') OR (status = 'rejected' AND effective_snapshot IS NULL AND ((supplement_claim_id IS NULL AND settlement_status = 'none') OR (supplement_claim_id IS NOT NULL AND settlement_status = 'required'))))))");
        DB::statement('ALTER TABLE public.competition_amendments ENABLE ROW LEVEL SECURITY');
        DB::unprepared(<<<'SQL'
CREATE FUNCTION public.mritcong_protect_competition_amendment() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'pending' THEN RAISE EXCEPTION 'Amendments must begin pending'; END IF;
        RETURN NEW;
    END IF;
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Competition amendment history cannot be deleted'; END IF;
    IF OLD.status <> 'pending' OR NEW.status = 'pending' OR
       (to_jsonb(NEW) - ARRAY['status','settlement_status','decided_by','decision_reason','decided_at','effective_snapshot']) <>
       (to_jsonb(OLD) - ARRAY['status','settlement_status','decided_by','decision_reason','decided_at','effective_snapshot']) THEN
        RAISE EXCEPTION 'Competition amendment history cannot be rewritten';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER comp_amendment_history BEFORE INSERT OR UPDATE OR DELETE ON public.competition_amendments
FOR EACH ROW EXECUTE FUNCTION public.mritcong_protect_competition_amendment();
SQL);
    }
    public function down(): void
    {
        if (DB::table('competition_amendments')->exists()) throw new RuntimeException('Amendment history exists. Use forward recovery, not destructive rollback.');
        Schema::dropIfExists('competition_amendments');
        DB::statement('DROP FUNCTION IF EXISTS public.mritcong_protect_competition_amendment()');
    }
};
