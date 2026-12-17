<?php
require __DIR__.'/bootstrap.php';

use Tests\Integration\Safety;
use Tests\Integration\SchemaState;

try {
    $app = Safety::boot();
    SchemaState::check($app);
    $pdo = $app->make('db')->connection('pgsql')->getPdo();
    $seed = file_get_contents(dirname(__DIR__,2).'/database/demo/seed-dashboard.sql');
    if (!is_string($seed) || $seed === '') throw new RuntimeException('Missing demonstration SQL.');
    $pdo->beginTransaction();
    try {
        // Inert administrator belongs only to the rolled-back local verification.
        $pdo->exec("INSERT INTO public.users(name,email,password,account_type,is_active,email_verified_at,created_at,updated_at)
            VALUES ('Local Verification Administrator','dashboard-verification@example.invalid','not-a-login-password','super_admin',true,now(),now(),now())");
        // Preserve real-world edition relationships without touching the actual hosted database.
        $pdo->exec("INSERT INTO public.congress_editions(id,edition_number,year,title,slug,timezone,capacity,status,is_current,congress_date,published_at,archived_at,created_at,updated_at)
            VALUES (2,8,2026,'8th historical sentinel','previous-edition','Asia/Manila',1000,'archived',false,'2026-12-07',now(),now(),now(),now()),
            (3,9,2026,'9th MIMAROPA Regional IT Congress','ninth-edition','Asia/Manila',1000,'published',true,'2026-12-15',now(),NULL,now(),now())");
        $pdo->exec("INSERT INTO public.edition_settings(congress_edition_id,version,regular_fee_centavos,public_individual_enabled,public_bulk_enabled,public_competition_enabled,automatic_registration,status,created_by,published_by,published_at,created_at,updated_at)
            SELECT e.id,2,50000,true,true,true,true,'published',u.id,u.id,now(),now(),now()
            FROM public.congress_editions e CROSS JOIN public.users u");
        $pdo->exec("INSERT INTO public.competitions(id,public_id,congress_edition_id,slug,is_active,created_at,updated_at)
            VALUES(1,gen_random_uuid(),3,'regional-it-quiz-bowl',true,now(),now())");
        $pdo->exec("INSERT INTO public.competition_versions(competition_id,congress_edition_id,version,title,format,min_members,max_members,coach_mode,coach_required,fee_centavos,fee_basis,status,created_by,published_by,published_at,created_at,updated_at)
            SELECT 1,3,1,'Regional IT Quiz Bowl','team',3,3,'separate',true,50000,'per_entry','published',id,id,now(),now(),now() FROM public.users");
        $pdo->exec("INSERT INTO public.institutions(name,abbreviation,type,province,city_municipality,region,is_active,created_at,updated_at)
            VALUES('Divine Word College of Calapan, Inc.','HISTORICAL','college','Oriental Mindoro','Calapan City','MIMAROPA',true,now(),now())");
        $pdo->exec("INSERT INTO public.registration_counters(kind,last_number,created_at,updated_at)
            VALUES('individual',123,now(),now()),('bulk',44,now(),now()),('competition',12,now(),now())");
        $pdo->exec("INSERT INTO public.registrations(public_id,reference_code,congress_edition_id,edition_setting_id,institution_id,institution_name_snapshot,kind,source,status,contact_name,contact_email,contact_number,participant_count,paid_slots,unit_fee_centavos,gross_centavos,amount_due_centavos,pricing_snapshot,submitted_at,created_at,updated_at)
            SELECT gen_random_uuid(),'ATT-IND-000123',2,s.id,i.id,i.name,'individual','public','pending','Historical verification sentinel','historical@example.invalid','00000000000',1,1,50000,50000,50000,'{}'::jsonb,now(),now(),now()
            FROM public.edition_settings s CROSS JOIN public.institutions i WHERE s.congress_edition_id=2");
        $reject = static function (string $point) use ($pdo,$seed): void {
            $pdo->exec("SAVEPOINT seed_rejection");
            try {
                $pdo->exec($seed);
                throw new RuntimeException("Expected seed refusal: ".$point);
            } catch (PDOException $e) {
                if ($e->getCode() !== 'P0001') throw $e;
            } finally {
                $pdo->exec("ROLLBACK TO SAVEPOINT seed_rejection");
                $pdo->exec("RELEASE SAVEPOINT seed_rejection");
            }
        };
        $reject('missing opt-in');
        $pdo->exec("SET LOCAL mritcong.demo_seed_confirmation = 'current-9th-disposable-only'");
        // The exact migration ledger is part of the seed guard. Prove the
        // old Phase 24 inventory fails closed, even with the disposable opt-in.
        $pdo->exec("SAVEPOINT old_seed_schema");
        $pdo->exec("DELETE FROM public.migrations WHERE migration='2026_12_17_200000_add_bulk_member_verification'");
        $reject('old Phase 24 migration ledger');
        $pdo->exec("ROLLBACK TO SAVEPOINT old_seed_schema");
        $pdo->exec("RELEASE SAVEPOINT old_seed_schema");
        $pdo->exec("UPDATE public.congress_editions SET capacity=999 WHERE id=3");
        $reject('changed target configuration');
        $pdo->exec("UPDATE public.congress_editions SET capacity=1000 WHERE id=3");
        $pdo->exec("SAVEPOINT occupied_target");
        $pdo->exec("INSERT INTO public.registrations(public_id,reference_code,congress_edition_id,edition_setting_id,institution_id,institution_name_snapshot,kind,source,status,contact_name,contact_email,contact_number,participant_count,paid_slots,unit_fee_centavos,gross_centavos,amount_due_centavos,pricing_snapshot,submitted_at,created_at,updated_at)
            SELECT gen_random_uuid(),'ATT-IND-000124',3,s.id,i.id,i.name,'individual','public','pending','Occupied target sentinel','occupied@example.invalid','00000000000',1,1,50000,50000,50000,'{}'::jsonb,now(),now(),now()
            FROM public.edition_settings s CROSS JOIN public.institutions i WHERE s.congress_edition_id=3");
        $reject('existing target registration');
        $pdo->exec("ROLLBACK TO SAVEPOINT occupied_target");
        $pdo->exec("RELEASE SAVEPOINT occupied_target");
        $pdo->exec($seed);
        $expected = [
            "SELECT count(*) FROM public.congress_editions WHERE id=3 AND is_current AND title='9th MIMAROPA Regional IT Congress (Demonstration)'" => 1,
            "SELECT count(*) FROM public.registrations WHERE congress_edition_id=3 AND kind='individual'" => 52,
            "SELECT count(*) FROM public.registrations WHERE congress_edition_id=3 AND kind='bulk'" => 20,
            "SELECT count(*) FROM public.registrations WHERE congress_edition_id=3 AND status='approved'" => 42,
            "SELECT count(*) FROM public.registrations WHERE congress_edition_id=3 AND status='pending'" => 15,
            "SELECT count(*) FROM public.registrations WHERE congress_edition_id=3 AND status='on_hold'" => 8,
            "SELECT count(*) FROM public.registrations WHERE congress_edition_id=3 AND status='rejected'" => 7,
            "SELECT count(*) FROM public.participants" => 172,
            "SELECT count(*) FROM public.participants WHERE NOT bulk_verification_required AND bulk_email_verified_at IS NULL AND bulk_email_token_hash IS NULL" => 172,
            "SELECT count(*) FROM public.participants WHERE contact_number ~ '^09[0-9]{9}$'" => 172,
            "SELECT count(*) FROM public.registrations WHERE congress_edition_id=3 AND contact_number ~ '^09[0-9]{9}$'" => 72,
            "SELECT count(*) FROM public.competition_registrations WHERE contact_number ~ '^09[0-9]{9}$'" => 8,
            "SELECT count(*) FROM public.participants p JOIN public.registrations r ON r.id=p.registration_id WHERE p.email=r.contact_email AND p.contact_number<>r.contact_number" => 0,
            "SELECT count(DISTINCT full_name) FROM public.participants" => 172,
            "SELECT count(DISTINCT institution_id) FROM public.registrations" => 8,
            "SELECT count(*) FROM public.attendee_identities" => 106,
            "SELECT count(*) FROM public.attendance_records" => 91,
            "SELECT count(*) FROM pg_catalog.pg_tables WHERE schemaname='public' AND tablename='snack_claims'" => 0,
            "SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='attendance_scan_requests' AND column_name='checkpoint'" => 0,
            "SELECT coalesce(sum(amount_centavos),0) FROM public.payment_allocations" => 5300000,
            "SELECT count(*) FROM public.competitions" => 1,
            "SELECT count(*) FROM public.competition_registrations" => 8,
            "SELECT count(*) FROM public.competition_members" => 32,
            "SELECT count(*) FROM public.competition_attendee_identities" => 20,
            "SELECT count(*) FROM public.registration_email_verifications" => 0,
            "SELECT count(*) FROM public.email_messages" => 0,
            "SELECT count(*) FROM public.jobs" => 0,
            "SELECT count(*) FROM public.registration_files" => 0,
            "SELECT count(*) FROM public.congress_editions WHERE id=2 AND title='8th historical sentinel' AND status='archived'" => 1,
            "SELECT count(*) FROM public.registrations WHERE congress_edition_id=2 AND reference_code='ATT-IND-000123' AND status='pending'" => 1,
            "SELECT count(*) FROM public.institutions WHERE name='Divine Word College of Calapan, Inc.' AND abbreviation='HISTORICAL'" => 1,
            "SELECT count(*) FROM public.edition_settings WHERE congress_edition_id=3 AND version=2 AND regular_fee_centavos=50000 AND automatic_registration" => 1,
            "SELECT last_number FROM public.registration_counters WHERE kind='individual'" => 175,
            "SELECT last_number FROM public.registration_counters WHERE kind='bulk'" => 64,
            "SELECT last_number FROM public.registration_counters WHERE kind='competition'" => 20,
            "SELECT count(*) FROM public.competition_members WHERE member_role='coach'" => 8,
            "SELECT count(*) FROM public.competition_members WHERE member_role='contestant'" => 24,
            "SELECT count(*) FROM public.competition_registrations WHERE status='approved'" => 5,
            "SELECT coalesce(sum(amount_centavos),0) FROM public.competition_payment_allocations" => 250000,
            "SELECT count(*) FROM public.payment_transactions" => 47,
            "SELECT count(*) FROM public.audit_logs WHERE actor_type='system' AND module='demonstration'" => 1,
            "SELECT count(*) FROM public.competition_submissions" => 0,
        ];
        foreach ($expected as $sql => $value) {
            if ((int)$pdo->query($sql)->fetchColumn() !== $value) throw new RuntimeException('Demonstration count mismatch: '.$sql);
        }
        $reject('target already seeded/rerun');
        $repair = file_get_contents(dirname(__DIR__,2).'/database/demo/update-dashboard-mobile-numbers.sql');
        if (!is_string($repair) || $repair === '') throw new RuntimeException('Missing demonstration phone cleanup.');
        $pdo->exec("UPDATE public.registrations SET contact_number='00000000001' WHERE congress_edition_id=3");
        $pdo->exec("UPDATE public.participants SET contact_number='00000000001'");
        $pdo->exec("UPDATE public.competition_registrations SET contact_number='00000000001'");
        $pdo->exec("SET LOCAL mritcong.demo_phone_confirmation = 'current-9th-disposable-only'");
        $pdo->exec($repair);
        $pdo->exec($repair);
        foreach ([
            "SELECT count(*) FROM public.registrations WHERE congress_edition_id=3 AND contact_number ~ '^09[0-9]{9}$'"=>72,
            "SELECT count(*) FROM public.participants WHERE contact_number ~ '^09[0-9]{9}$'"=>172,
            "SELECT count(*) FROM public.competition_registrations WHERE contact_number ~ '^09[0-9]{9}$'"=>8,
            "SELECT count(*) FROM public.registrations WHERE congress_edition_id=2 AND contact_number='00000000000'"=>1,
            "SELECT count(*) FROM public.audit_logs WHERE module='demonstration' AND action='dashboard_phone_cleanup'"=>1,
            "SELECT count(*) FROM public.jobs"=>0,
            "SELECT count(*) FROM public.email_messages"=>0,
        ] as $sql=>$value) {
            if ((int)$pdo->query($sql)->fetchColumn() !== $value) throw new RuntimeException('Demonstration phone repair mismatch: '.$sql);
        }
    } finally {
        $pdo->rollBack();
    }
    SchemaState::check($app);
    echo "Dashboard SQL seed: ".count($expected)." count checks and 5 refusal cases passed; isolated transaction rolled back. No mail or private files.\n";
} catch (Throwable $e) {
    fwrite(STDERR,"Dashboard SQL verification failed: ".get_class($e)."\n");
    // The Safety guard guarantees that subsequent diagnostics concern synthetic isolated data only.
    if ($e instanceof PDOException) fwrite(STDERR,"SQLSTATE: ".$e->getCode()."\n".$e->getMessage()."\n");
    elseif ($e instanceof RuntimeException) fwrite(STDERR,$e->getMessage()."\n");
    exit(1);
}
