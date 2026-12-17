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
        // old Phase 25 inventory fails closed, even with the disposable opt-in.
        $pdo->exec("SAVEPOINT old_seed_schema");
        $pdo->exec("DELETE FROM public.migrations WHERE migration='2026_12_18_000000_consolidate_retired_tables'");
        $reject('old Phase 25 migration ledger');
        $pdo->exec("ROLLBACK TO SAVEPOINT old_seed_schema");
        $pdo->exec("RELEASE SAVEPOINT old_seed_schema");
        // The ledger alone cannot distinguish the earlier unpublished
        // consolidation from the revised schema. Refuse any retired column.
        foreach ([
            'ALTER TABLE public.competition_versions ADD COLUMN entry_capacity integer',
            'ALTER TABLE public.evaluation_submissions ADD COLUMN evaluation_access_extension_id bigint',
        ] as $staleColumn) {
            $pdo->exec("SAVEPOINT stale_column");
            try {
                $pdo->exec($staleColumn);
                $reject('retired column remains despite correct ledger');
            } finally {
                $pdo->exec("ROLLBACK TO SAVEPOINT stale_column");
                $pdo->exec("RELEASE SAVEPOINT stale_column");
            }
        }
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
        // Upgrade the complete populated Phase 25 fixture in a savepoint, then
        // discard it and run current seed independently. No real data or mail.
        $pdo->exec("SAVEPOINT populated_legacy");
        try {
            $migration=require dirname(__DIR__,2).'/database/migrations/'.SchemaState::TABLE_CONSOLIDATION.'.php';
            $migration->down();
            $pdo->exec("DELETE FROM public.migrations WHERE migration='2026_12_18_000000_consolidate_retired_tables'");
            $legacy=file_get_contents(__DIR__.'/fixtures/phase26/legacy-dashboard.sql');
            if (!is_string($legacy) || $legacy==='') throw new RuntimeException('Missing exact Phase 25 synthetic seed.');
            $pdo->exec($legacy);
            $oldLinks=$pdo->query("SELECT competition_member_id,id,attendee_identity_id,attendee_code,issued_at::text FROM public.competition_attendee_identities ORDER BY competition_member_id")->fetchAll(PDO::FETCH_ASSOC);
            if(count($oldLinks)!==20) throw new RuntimeException('Legacy competition identity fixture count differs.');
            $oldMembers=$pdo->query("SELECT to_jsonb(m)::text FROM public.competition_members m ORDER BY m.id")->fetchAll(PDO::FETCH_COLUMN);
            $oldFacts=$pdo->query("SELECT (SELECT count(*) FROM public.registrations),(SELECT count(*) FROM public.participants),(SELECT count(*) FROM public.attendance_records),(SELECT count(*) FROM public.payment_transactions),(SELECT count(*) FROM public.audit_logs)")->fetch(PDO::FETCH_NUM);
            $pdo->exec("SAVEPOINT occupied_batch");
            try {
                $pdo->exec("INSERT INTO public.job_batches(id,name,total_jobs,pending_jobs,failed_jobs,failed_job_ids,created_at) VALUES('phase26-inert','Synthetic retained batch',1,0,0,'[]',0)");
                $blocked=false;
                try{$migration->up();}catch(RuntimeException $e){$blocked=str_contains($e->getMessage(),'Retired infrastructure has records');}
                if(!$blocked || (int)$pdo->query("SELECT count(*) FROM public.job_batches")->fetchColumn()!==1)throw new RuntimeException('Populated retired table was not protected.');
            } finally {
                $pdo->exec("ROLLBACK TO SAVEPOINT occupied_batch");
                $pdo->exec("RELEASE SAVEPOINT occupied_batch");
            }
            $pdo->exec("SAVEPOINT occupied_attachment");
            try {
                $pdo->exec("INSERT INTO public.email_messages(public_id,idempotency_key,kind,recipient_user_id,recipient_type,recipient_email,sender_email,sender_name,status,payload_purged_at,cancelled_at,created_at,updated_at)
                    SELECT gen_random_uuid(),repeat('a',64),'password_reset',id,'personnel','dashboard-verification@example.invalid','sender@example.invalid','Local verification','cancelled',now(),now(),now(),now() FROM public.users");
                $pdo->exec("INSERT INTO public.email_attachments(email_message_id,kind,disk,storage_path,filename,mime_type,file_sha256,file_size_bytes)
                    SELECT id,'instructions','local','inert-not-a-real-file','inert.txt','text/plain',repeat('b',64),1 FROM public.email_messages");
                $blocked=false;
                try{$migration->up();}catch(RuntimeException $e){$blocked=str_contains($e->getMessage(),'Retired infrastructure has records');}
                if(!$blocked || (int)$pdo->query("SELECT count(*) FROM public.email_attachments")->fetchColumn()!==1)throw new RuntimeException('Populated attachment metadata was not protected.');
            } finally {
                $pdo->exec("ROLLBACK TO SAVEPOINT occupied_attachment");
                $pdo->exec("RELEASE SAVEPOINT occupied_attachment");
            }
            // An inert historical evaluation exception must stop the upgrade,
            // even though the current shared-email workflow never creates it.
            $pdo->exec("SAVEPOINT occupied_extension");
            try {
                $pdo->exec("INSERT INTO public.evaluation_versions(congress_edition_id,version,title,created_by,created_at,updated_at)
                    SELECT 3,1,'Local historical extension fixture',id,now(),now() FROM public.users");
                $pdo->exec("INSERT INTO public.evaluation_access_extensions(congress_edition_id,registration_id,participant_id,occupant_version,evaluation_version_id,granted_by,granted_at,expires_at,reason)
                    SELECT 3,p.registration_id,p.id,p.occupant_version,v.id,u.id,now(),now()+interval '1 day','Inert extension evidence'
                    FROM public.participants p JOIN public.registrations r ON r.id=p.registration_id
                    CROSS JOIN public.evaluation_versions v CROSS JOIN public.users u WHERE r.congress_edition_id=3 LIMIT 1");
                $blocked=false;
                try{$migration->up();}catch(RuntimeException $e){$blocked=str_contains($e->getMessage(),'Retired evaluation extensions have records');}
                if(!$blocked || (int)$pdo->query("SELECT count(*) FROM public.evaluation_access_extensions")->fetchColumn()!==1)throw new RuntimeException('Populated evaluation extension was not protected.');
            } finally {
                $pdo->exec("ROLLBACK TO SAVEPOINT occupied_extension");
                $pdo->exec("RELEASE SAVEPOINT occupied_extension");
            }
            // Preserve a previous non-null configuration limit in append-only audit
            // evidence while deleting its active schema column.
            $pdo->exec("UPDATE public.competition_versions SET entry_capacity=7 WHERE congress_edition_id=3");
            $oldVersion=$pdo->query("SELECT (to_jsonb(v)-'entry_capacity')::text FROM public.competition_versions v WHERE congress_edition_id=3")->fetchColumn();
            $migration->up();
            $newVersion=$pdo->query("SELECT to_jsonb(v)::text FROM public.competition_versions v WHERE congress_edition_id=3")->fetchColumn();
            if($oldVersion!==$newVersion)throw new RuntimeException('Unrelated competition configuration changed.');
            $limitAudit=$pdo->query("SELECT count(*) FROM public.audit_logs WHERE action='competition.entry_limit_retired' AND actor_type='system' AND before_values->>'entry_capacity'='7' AND congress_edition_id=3")->fetchColumn();
            if((int)$limitAudit!==1)throw new RuntimeException('Previous entry limit was not preserved in audit evidence.');
            $newLinks=$pdo->query("SELECT id AS competition_member_id,legacy_competition_identity_id AS id,attendee_identity_id,legacy_competition_code AS attendee_code,identity_linked_at::text AS issued_at FROM public.competition_members WHERE legacy_competition_identity_id IS NOT NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            if($oldLinks!==$newLinks) throw new RuntimeException('Legacy identity ID/code/FK/issue timestamp changed.');
            $newMembers=$pdo->query("SELECT (to_jsonb(m)-ARRAY['attendee_identity_id','identity_linked_at','legacy_competition_identity_id','legacy_competition_code'])::text FROM public.competition_members m ORDER BY m.id")->fetchAll(PDO::FETCH_COLUMN);
            if($oldMembers!==$newMembers)throw new RuntimeException('Existing member fields changed.');
            $newFacts=$pdo->query("SELECT (SELECT count(*) FROM public.registrations),(SELECT count(*) FROM public.participants),(SELECT count(*) FROM public.attendance_records),(SELECT count(*) FROM public.payment_transactions),(SELECT count(*) FROM public.audit_logs)")->fetch(PDO::FETCH_NUM);
            $oldFacts[4]=(string)((int)$oldFacts[4]+1);
            $newFacts[4]=(string)$newFacts[4];
            if($oldFacts!==$newFacts)throw new RuntimeException('Unrelated historical facts changed.');
            $retired=$pdo->query("SELECT CASE WHEN to_regclass('public.competition_attendee_identities') IS NULL AND to_regclass('public.email_attachments') IS NULL AND to_regclass('public.job_batches') IS NULL AND to_regclass('public.evaluation_access_extensions') IS NULL THEN 1 ELSE 0 END")->fetchColumn();
            if((int)$retired!==1 || (int)$pdo->query("SELECT count(*) FROM pg_catalog.pg_tables WHERE schemaname='public'")->fetchColumn()!==55)throw new RuntimeException('Expected exactly four fewer public tables.');
            $remainingColumns=$pdo->query("SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND ((table_name='competition_versions' AND column_name='entry_capacity') OR (table_name='evaluation_submissions' AND column_name='evaluation_access_extension_id'))")->fetchColumn();
            if((int)$remainingColumns!==0)throw new RuntimeException('A retired column remains.');
            // Direct changes to an issued identity must fail even through SQL.
            foreach (["UPDATE public.competition_members SET legacy_competition_code=NULL WHERE legacy_competition_identity_id IS NOT NULL",
                      "UPDATE public.competition_members SET attendee_identity_id=NULL WHERE attendee_identity_id IS NOT NULL",
                      "DELETE FROM public.competition_members WHERE attendee_identity_id IS NOT NULL"] as $sql) {
                $pdo->exec("SAVEPOINT identity_tamper");
                try {
                    $blocked=false;
                    try{$pdo->exec($sql);}catch(PDOException $e){$blocked=$e->getCode()==='P0001';}
                    if(!$blocked)throw new RuntimeException('Issued competition identity could be changed.');
                } finally {
                    $pdo->exec("ROLLBACK TO SAVEPOINT identity_tamper");
                    $pdo->exec("RELEASE SAVEPOINT identity_tamper");
                }
            }
            $blocked=false;
            try{$migration->down();}catch(RuntimeException $e){$blocked=str_contains($e->getMessage(),'history exists');}
            if(!$blocked)throw new RuntimeException('Populated consolidation rollback was not refused.');
            echo "Phase 26: populated Phase 25 identity migration, unchanged historical records, retired-row refusal, immutable link and rollback safeguards passed.\n";
        } finally {
            $pdo->exec("ROLLBACK TO SAVEPOINT populated_legacy");
            $pdo->exec("RELEASE SAVEPOINT populated_legacy");
        }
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
            "SELECT count(*) FROM public.competition_members WHERE attendee_identity_id IS NOT NULL" => 20,
            "SELECT count(*) FROM public.competition_members WHERE legacy_competition_code IS NOT NULL" => 0,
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
