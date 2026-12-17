<?php

// Standalone guarded integration gate (not an HTTP server or a Pest test).
require __DIR__.'/bootstrap.php';

use App\Services\IndividualRegistration;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Tests\Integration\Safety;
use Tests\Integration\SchemaState;

function demand(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function syntheticPayload(int $person, int $institution, ?string $email = null): array
{
    return [
        'final_agreement'=>true, 'full_name'=>'TEST ONLY Phase21 Person '.$person,
        'email'=>$email ?? 'phase21-person-'.$person.'@example.invalid',
        'contact_number'=>'09170000000', 'institution_id'=>$institution,
        'institution_address'=>'TEST ONLY institution address', 'role'=>'student',
        'role_detail'=>'TEST ONLY course', 'education_level'=>'undergraduate',
        'program'=>'BS Information Technology', 'year_level'=>'1st Year',
    ];
}

// Children do not create or delete fixtures. The same guarded preflight, isolated
// database identity and application configuration are mandatory in EVERY process.
function worker($app): void
{
    $job = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
    demand(is_array($job) && isset($job['data'], $job['ticket'], $job['edition']), 'Malformed worker input.');
    $db = $app->make('db')->connection('pgsql');
    $edition = $db->table('congress_editions')->where('id', (int)$job['edition'])->sole();
    demand($edition->slug === 'test-only-phase21-parallel' && $edition->title === 'TEST ONLY Phase21 congress', 'Unexpected fixture edition.');
    $data = $job['data'];
    demand(is_array($data) && preg_match('/\ATEST ONLY Phase21 Person [0-9]+\z/D', (string)($data['full_name'] ?? '')) === 1
        && preg_match('/\Aphase21-person-[0-9]+@example\.invalid\z/iD', (string)($data['email'] ?? '')) === 1,
        'Worker requires synthetic identities.');
    // Reconstruct the payload rather than accepting arbitrary payment, file or actor input.
    $institution = $db->table('institutions')->where('id', (int)$data['institution_id'])->sole();
    demand($institution->name === 'TEST ONLY Phase21 institution', 'Unexpected worker institution.');
    $person = (int)substr($data['full_name'], strlen('TEST ONLY Phase21 Person '));
    $data = syntheticPayload($person, (int)$institution->id, $data['email']);
    Mail::fake();
    Queue::fake();
    $db->statement("SET lock_timeout = '70s'");
    $db->statement("SET statement_timeout = '90s'");
    $pid = (int)$db->selectOne('SELECT pg_backend_pid() AS pid')->pid;
    echo 'READY '.$pid.PHP_EOL;
    flush();
    try {
        $result = $app->make(IndividualRegistration::class)->submit($data, $job['ticket'], null);
        $out = ['kind'=>'accepted', 'id'=>(int)$result->id, 'reference'=>$result->reference_code];
    } catch (ValidationException $e) {
        $out = ['kind'=>'refused', 'fields'=>array_keys($e->errors())];
    }
    Mail::assertNothingSent();
    Queue::assertNothingPushed();
    echo 'RESULT '.json_encode($out, JSON_THROW_ON_ERROR).PHP_EOL;
}

// Hold the real current-edition row lock while independent PHP/PostgreSQL
// processes enter IndividualRegistration::submit. A race is not considered
// demonstrated merely because two processes were scheduled: every distinct
// backend must be seen blocked by PostgreSQL before the parent releases it.
function contend($db, int $edition, array $jobs): array
{
    demand(count($jobs) >= 2 && count($jobs) <= 4, 'Unexpected concurrency batch size.');
    $processes = [];
    $db->beginTransaction();
    try {
        $db->table('congress_editions')->where('id', $edition)->lockForUpdate()->sole();
        $parentPid = (int)$db->selectOne('SELECT pg_backend_pid() AS pid')->pid;
        foreach ($jobs as $job) {
            $p = new Process([PHP_BINARY, __FILE__, '--worker'], dirname(__DIR__, 2));
            $p->setTimeout(120);
            $p->setInput(json_encode($job + ['edition'=>$edition], JSON_THROW_ON_ERROR));
            $processes[] = $p;
            $p->start();
        }
        $deadline = hrtime(true) + 50_000_000_000;
        $confirmed = false;
        do {
            $pids = [];
            foreach ($processes as $p) {
                demand($p->isRunning(), 'A worker ended before lock contention was observed.');
                if (preg_match('/^READY ([0-9]+)\r?$/m', $p->getOutput(), $match) === 1) {
                    $pids[] = (int)$match[1];
                }
            }
            if (count($pids) === count($processes)) {
                demand(count(array_unique($pids)) === count($pids) && !in_array($parentPid, $pids, true),
                    'Workers must have distinct PostgreSQL backends.');
                // PostgreSQL caches statistics snapshots within a transaction.
                $db->selectOne('SELECT pg_stat_clear_snapshot()');
                $waiting = $db->table('pg_stat_activity')->whereIn('pid', $pids)
                    ->where('datname', 'mritcong_testing')->where('wait_event_type', 'Lock')
                    ->whereRaw('cardinality(pg_blocking_pids(pid)) > 0')->count();
                $confirmed = $waiting === count($pids);
            }
            if (!$confirmed) {
                usleep(50_000);
            }
        } while (!$confirmed && hrtime(true) < $deadline);
        demand($confirmed, 'Timed out observing all workers waiting on database locks.');
        $db->commit();

        $results = [];
        foreach ($processes as $p) {
            $p->wait();
            demand($p->isSuccessful(), 'A parallel worker exited unsuccessfully.');
            demand(preg_match('/^RESULT (\{[^\r\n]+\})\r?$/m', $p->getOutput(), $match) === 1,
                'Missing worker result.');
            $result = json_decode($match[1], true, 8, JSON_THROW_ON_ERROR);
            demand(is_array($result) && in_array($result['kind'] ?? null, ['accepted','refused'], true),
                'Unexpected worker result.');
            $results[] = $result;
        }
        echo 'Observed '.count($processes).' distinct waiting PostgreSQL workers; all exited.'.PHP_EOL;
        return $results;
    } finally {
        // Stop children before releasing a failed gate's lock. Never leave a
        // child running while fixture cleanup or the original schema restoration starts.
        foreach ($processes as $p) {
            if ($p->isRunning()) {
                $p->stop(1);
            }
        }
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
    }
}

function fixture($db): array
{
    return $db->transaction(function () use ($db) {
        $now = now();
        $stamp = ['created_at'=>$now, 'updated_at'=>$now];
        $admin = $db->table('users')->insertGetId([
            'name'=>'TEST ONLY Phase21 admin', 'email'=>'phase21-admin@example.invalid',
            'password'=>Hash::make('Integration-only!42'), 'email_verified_at'=>$now,
            'account_type'=>'super_admin', 'is_active'=>true,
        ]+$stamp);
        $edition = $db->table('congress_editions')->insertGetId([
            'edition_number'=>502, 'year'=>\Carbon\CarbonImmutable::now('Asia/Manila')->year,
            'title'=>'TEST ONLY Phase21 congress', 'slug'=>'test-only-phase21-parallel',
            'congress_date'=>\Carbon\CarbonImmutable::now('Asia/Manila')->addDay()->toDateString(),
            'capacity'=>3, 'status'=>'published', 'is_current'=>true, 'published_at'=>$now,
        ]+$stamp);
        $setting = $db->table('edition_settings')->insertGetId([
            'congress_edition_id'=>$edition, 'version'=>1, 'status'=>'published',
            'created_by'=>$admin, 'published_by'=>$admin, 'published_at'=>$now,
            'public_individual_enabled'=>true, 'individual_opens_at'=>$now->copy()->subHour(),
            'individual_closes_at'=>$now->copy()->addHours(3), 'regular_fee_centavos'=>0,
            'registration_terms'=>'TEST ONLY terms', 'no_refund_policy'=>'TEST ONLY refund policy',
        ]+$stamp);
        $content = 'TEST ONLY Phase21 unified registration notice.';
        $policy = $db->table('privacy_policies')->insertGetId([
            'audience'=>'participant', 'version'=>1, 'title'=>\App\Services\RegistrationPrivacy::TITLE,
            'content'=>$content, 'content_hash'=>hash('sha256',$content), 'status'=>'published',
            'created_by'=>$admin, 'published_by'=>$admin, 'published_at'=>$now,
        ]+$stamp);
        $institution = $db->table('institutions')->insertGetId([
            'name'=>'TEST ONLY Phase21 institution', 'is_active'=>true,
        ]+$stamp);
        $link = $db->table('edition_institutions')->insertGetId([
            'edition_setting_id'=>$setting, 'institution_id'=>$institution, 'is_eligible'=>true,
        ]+$stamp);
        return compact('admin','edition','setting','policy','institution','link');
    });
}

/** Read-only inspection of the complete, known synthetic fixture under table locks. */
function inspectFixture($db, array $tables, ?array $expected, bool $recovery): array
{
    $allowed = [
        'users','congress_editions','edition_settings','institutions','edition_institutions',
        'privacy_policies','registrations','participants','privacy_acknowledgments',
        'registration_policy_acknowledgments','audit_logs','registration_counters',
    ];
    demand(count($tables) === 55 && !array_diff(array_merge(['migrations'],$allowed),$tables)
        && $db->table('migrations')->orderBy('migration')->pluck('migration')->all() === SchemaState::expectedMigrations(),
        'Recovery requires the exact 30-migration isolated schema.');
    foreach ($tables as $table) {
        if ($table !== 'migrations' && !in_array($table,$allowed,true)) {
            demand(!$db->table($table)->exists(),'Unexpected retained table; recovery refused: '.$table);
        }
    }
    $admin = $db->table('users')->sole();
    $edition = $db->table('congress_editions')->sole();
    $setting = $db->table('edition_settings')->sole();
    $policy = $db->table('privacy_policies')->sole();
    $institution = $db->table('institutions')->sole();
    $link = $db->table('edition_institutions')->sole();
    demand($admin->name === 'TEST ONLY Phase21 admin' && $admin->email === 'phase21-admin@example.invalid'
        && $admin->account_type === 'super_admin' && $admin->is_active && $admin->email_verified_at !== null,
        'Unexpected synthetic administrator.');
    demand($edition->slug === 'test-only-phase21-parallel' && $edition->title === 'TEST ONLY Phase21 congress'
        && (int)$edition->edition_number === 502 && (int)$edition->capacity === 3
        && $edition->status === 'published' && $edition->is_current,
        'Unexpected synthetic edition.');
    demand((int)$setting->congress_edition_id === (int)$edition->id && (int)$setting->created_by === (int)$admin->id
        && (int)$setting->published_by === (int)$admin->id && (int)$setting->version === 1
        && $setting->status === 'published' && (int)$setting->regular_fee_centavos === 0
        && $setting->registration_terms === 'TEST ONLY terms' && $setting->no_refund_policy === 'TEST ONLY refund policy',
        'Unexpected synthetic edition configuration.');
    $content = 'TEST ONLY Phase21 unified registration notice.';
    demand($policy->audience === 'participant' && $policy->status === 'published' && (int)$policy->version === 1
        && $policy->congress_edition_id === null && $policy->title === \App\Services\RegistrationPrivacy::TITLE
        && $policy->content === $content && $policy->content_hash === hash('sha256',$content)
        && (int)$policy->created_by === (int)$admin->id && (int)$policy->published_by === (int)$admin->id,
        'Unexpected synthetic privacy policy.');
    demand($institution->name === 'TEST ONLY Phase21 institution' && $institution->is_active
        && (int)$link->institution_id === (int)$institution->id && (int)$link->edition_setting_id === (int)$setting->id
        && $link->is_eligible,'Unexpected synthetic institution.');
    $f = ['admin'=>$admin->id,'edition'=>$edition->id,'setting'=>$setting->id,'policy'=>$policy->id,
        'institution'=>$institution->id,'link'=>$link->id];
    if ($expected !== null) {
        demand($f == $expected, 'Synthetic fixture IDs changed.');
    }

    $n = $db->table('registrations')->count();
    demand($n >= 0 && $n <= 3 && (!$recovery || $n === 3), 'Unexpected number of retained registrations.');
    foreach (['participants'=>$n,'privacy_acknowledgments'=>$n,'registration_policy_acknowledgments'=>2*$n,
        'audit_logs'=>$n,'registration_counters'=>$n > 0 ? 1 : 0] as $table=>$count) {
        demand($db->table($table)->count() === $count, 'Unexpected fixture row count: '.$table);
    }
    if ($n > 0) {
        $counter = $db->table('registration_counters')->sole();
        demand($counter->kind === 'individual' && (int)$counter->last_number === $n, 'Unexpected synthetic counter.');
    }
    $registrations = $db->table('registrations')->orderBy('reference_code')->get();
    $names = [];
    $emails = [];
    foreach ($registrations as $index=>$r) {
        $reference = 'ATT-IND-'.str_pad((string)($index+1),6,'0',STR_PAD_LEFT);
        demand((int)$r->congress_edition_id === (int)$edition->id && (int)$r->edition_setting_id === (int)$setting->id
            && (int)$r->institution_id === (int)$institution->id && $r->institution_name_snapshot === $institution->name
            && $r->reference_code === $reference && $r->kind === 'individual' && $r->source === 'public'
            && $r->status === 'pending' && $r->encoded_by === null && $r->reviewed_by === null
            && $r->approved_at === null && (int)$r->participant_count === 1 && (int)$r->amount_due_centavos === 0
            && (int)$r->unit_fee_centavos === 0 && $r->contact_number === '09170000000'
            && preg_match('/\ATEST ONLY Phase21 Person [1-7]\z/D',$r->contact_name) === 1
            && preg_match('/\Aphase21-person-[1-7]@example\.invalid\z/D',$r->contact_email) === 1,
            'Unexpected registration; no recovery changes made.');
        $names[] = $r->contact_name;
        $emails[] = $r->contact_email;
        $p = $db->table('participants')->where('registration_id',$r->id)->sole();
        demand($p->full_name === $r->contact_name && $p->normalized_name === IndividualRegistration::normalize($r->contact_name)
            && $p->participant_code === $reference.'-01' && $p->email === $r->contact_email
            && $p->contact_number === '09170000000' && $p->status === 'active' && $p->role === 'student'
            && (int)$p->slot_number === 1 && (int)$p->occupant_version === 1 && (int)$p->slot_fee_centavos === 0,
            'Unexpected synthetic participant.');
        $a = $db->table('privacy_acknowledgments')->where('subject_reference',$r->public_id)->sole();
        demand((int)$a->privacy_policy_id === (int)$policy->id && (int)$a->congress_edition_id === (int)$edition->id
            && $a->method === 'online' && $a->context === 'individual_registration'
            && $a->policy_content_hash === $policy->content_hash && $a->user_id === null && $a->recorded_by === null
            && $a->evidence_path === null, 'Unexpected synthetic privacy acknowledgment.');
        foreach (['registration_terms'=>'TEST ONLY terms','no_refund'=>'TEST ONLY refund policy'] as $type=>$text) {
            $a = $db->table('registration_policy_acknowledgments')->where('registration_id',$r->id)->where('policy_type',$type)->sole();
            demand((int)$a->edition_setting_id === (int)$setting->id && $a->policy_content_hash === hash('sha256',$text)
                && $a->acknowledged_by_name === $r->contact_name && $a->method === 'online' && $a->signer_capacity === 'participant'
                && $a->recorded_by === null && $a->evidence_file_id === null,'Unexpected synthetic registration acknowledgment.');
        }
        $audit = $db->table('audit_logs')->where('subject_id',(string)$r->id)->sole();
        demand((int)$audit->congress_edition_id === (int)$edition->id && $audit->subject_type === 'registration'
            && $audit->action === 'registration.submitted' && $audit->module === 'registration'
            && $audit->actor_type === 'public' && $audit->actor_user_id === null && $audit->result === 'success',
            'Unexpected synthetic audit row.');
    }
    demand(count(array_unique($emails)) === $n && count(array_unique($names)) === $n, 'Unexpected duplicate synthetic identity.');
    if ($recovery) {
        demand(in_array('TEST ONLY Phase21 Person 1',$names,true) && in_array('phase21-person-1@example.invalid',$emails,true)
            && in_array('phase21-person-2@example.invalid',$emails,true), 'Retained fixture does not match the reported race scenarios.');
    }
    return [$f,$registrations];
}

/** Snapshot actual trigger definitions and enable states, including FK triggers. */
function triggerInventory($db): array
{
    return $db->select("SELECT c.relname AS table_name,t.tgname AS trigger_name,t.tgenabled AS enabled,
        CASE WHEN t.tgisinternal THEN 1 ELSE 0 END AS internal,p.proname AS function_name,
        pg_get_triggerdef(t.oid) AS definition
        FROM pg_catalog.pg_trigger t JOIN pg_catalog.pg_class c ON c.oid=t.tgrelid
        JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
        JOIN pg_catalog.pg_proc p ON p.oid=t.tgfoid
        WHERE n.nspname='public' ORDER BY c.relname,t.tgname");
}

/**
 * Recovery is restricted to the verified disposable database and fully matched
 * fixture, in one transaction holding exclusive locks on all public tables.
 * The three named append-only triggers are temporarily suspended solely for
 * test-fixture removal; FK enforcement and other triggers stay active.
 * Transactional ALTER TABLE ensures any failure rolls back trigger states and deletes.
 */
function cleanup($app, $db, ?array $f, bool $recovery = false): void
{
    Safety::identity($db->getPdo());
    $db->transaction(function () use ($app,$db,$f,$recovery) {
        $db->statement("SET LOCAL lock_timeout = '5s'");
        $tables = SchemaState::tables($app);
        demand(count($tables) === 55, 'Unexpected cleanup table inventory.');
        foreach ($tables as $name) {
            demand(preg_match('/\A[a-z][a-z0-9_]*\z/D',$name) === 1, 'Unsafe cleanup table name.');
        }
        $db->statement('LOCK TABLE '.implode(', ', array_map(fn($name)=>'"public"."'.$name.'"',$tables)).' IN ACCESS EXCLUSIVE MODE');
        [$f,$registrations] = inspectFixture($db,$tables,$f,$recovery);
        demand($db->selectOne('SHOW session_replication_role')->session_replication_role === 'origin', 'Unexpected replication role.');
        $before = triggerInventory($db);
        foreach ($before as $state) {
            demand(in_array($state->enabled,['O','A'],true),'Unexpected inactive application or foreign-key trigger.');
        }
        $protected = [
            'registration_policy_acknowledgments'=>['registration_policy_acknowledgments_append_only','mritcong_protect_registration_history'],
            'audit_logs'=>['audit_logs_append_only','mritcong_protect_audit_logs'],
            'participants'=>['participant_slot_protection','mritcong_protect_participant_slot'],
        ];
        foreach ($protected as $table=>[$trigger,$function]) {
            $matches = array_values(array_filter($before,fn($t)=>$t->table_name === $table && $t->trigger_name === $trigger));
            demand(count($matches) === 1 && $matches[0]->enabled === 'O' && (int)$matches[0]->internal === 0
                && $matches[0]->function_name === $function,'Unexpected original protected trigger; recovery refused.');
        }
        echo 'Verified exact synthetic fixture: '.count($registrations).' registrations; no unrelated application rows.'.PHP_EOL;
        // Explicit single named triggers only; never ALTER ... DISABLE TRIGGER ALL.
        foreach ($protected as $table=>[$trigger,$function]) {
            $db->statement('ALTER TABLE "public"."'.$table.'" DISABLE TRIGGER "'.$trigger.'"');
        }
        $ids = $registrations->pluck('id')->all();
        $keys = $registrations->pluck('public_id')->all();
        $db->table('registration_policy_acknowledgments')->whereIn('registration_id',$ids)->where('edition_setting_id',$f['setting'])->delete();
        $db->table('privacy_acknowledgments')->where('privacy_policy_id',$f['policy'])
            ->where('congress_edition_id',$f['edition'])->whereIn('subject_reference',$keys)->delete();
        $db->table('audit_logs')->where('congress_edition_id',$f['edition'])->where('action','registration.submitted')
            ->where('subject_type','registration')->whereIn('subject_id',array_map('strval',$ids))->delete();
        $db->table('participants')->whereIn('registration_id',$ids)->delete();
        $db->table('registrations')->whereIn('id',$ids)->where('congress_edition_id',$f['edition'])->delete();
        $db->table('registration_counters')->where('kind','individual')->delete();
        $db->table('edition_institutions')->where('id',$f['link'])->where('edition_setting_id',$f['setting'])->delete();
        $db->table('privacy_policies')->where('id',$f['policy'])->where('created_by',$f['admin'])->delete();
        $db->table('edition_settings')->where('id',$f['setting'])->where('congress_edition_id',$f['edition'])->delete();
        $db->table('institutions')->where('id',$f['institution'])->where('name','TEST ONLY Phase21 institution')->delete();
        $db->table('congress_editions')->where('id',$f['edition'])->where('slug','test-only-phase21-parallel')->delete();
        $db->table('users')->where('id',$f['admin'])->where('email','phase21-admin@example.invalid')->delete();
        foreach ($protected as $table=>[$trigger,$function]) {
            $db->statement('ALTER TABLE "public"."'.$table.'" ENABLE TRIGGER "'.$trigger.'"');
        }
        demand(json_encode(triggerInventory($db),JSON_THROW_ON_ERROR) === json_encode($before,JSON_THROW_ON_ERROR),
            'Trigger inventory changed; all cleanup changes rolled back.');
        // Any unexpected retained row or schema difference causes a rollback.
        SchemaState::check($app);
    });
    SchemaState::check($app);
    echo "PASS: Synthetic fixture removed; all original trigger definitions and enable states restored.\n";
}

function recover($app): void
{
    $db = $app->make('db')->connection('pgsql');
    $lock = $db->selectOne('SELECT CASE WHEN pg_try_advisory_lock(21, 502) THEN 1 ELSE 0 END AS acquired');
    demand((int)$lock->acquired === 1, 'Another Phase21 probe or recovery is running.');
    try {
        $tables = SchemaState::tables($app);
        if ($db->table('migrations')->orderBy('migration')->pluck('migration')->all() === SchemaState::expectedMigrations(true)) {
            SchemaState::check($app,true);
            echo "Original empty isolated baseline already present; no fixture cleanup needed.\n";
            return;
        }
        demand(count($tables) === 55, 'Unexpected recovery table inventory.');
        // If recovery was previously completed but schema rollback was interrupted,
        // verify the empty 30-migration schema and let the original runner restore it.
        $occupied = false;
        foreach ($tables as $table) {
            if ($table !== 'migrations' && $db->table($table)->exists()) {
                $occupied = true;
                break;
            }
        }
        if (!$occupied) {
            SchemaState::check($app);
            echo "Temporary isolated schema already empty; no fixture cleanup needed.\n";
            return;
        }
        cleanup($app,$db,null,true);
        echo "PASS: Retained Phase21 fixtures recovered; original schema restoration may proceed.\n";
    } finally {
        $db->selectOne('SELECT pg_advisory_unlock(21, 502)');
    }
}

function probe($app): void
{
    $db = $app->make('db')->connection('pgsql');
    $lock = $db->selectOne('SELECT CASE WHEN pg_try_advisory_lock(21, 502) THEN 1 ELSE 0 END AS acquired');
    demand((int)$lock->acquired === 1, 'Another Phase21 probe is running.');
    $f = null;
    try {
        SchemaState::check($app);
        $f = fixture($db);
        $service = $app->make(IndividualRegistration::class);
        $config = $service->configuration();
        demand(is_array($config) && (int)$config['edition']->id === (int)$f['edition'] && (int)$config['fee'] === 0,
            'Expected free synthetic configuration.');
        $job = fn(int $n, ?string $email = null, ?array $ticket = null)=>[
            'data'=>syntheticPayload($n,(int)$f['institution'],$email),
            'ticket'=>$ticket ?? $service->ticket($config),
        ];

        // 1. Same ticket in two distinct processes: idempotent replay.
        $ticket = $service->ticket($config);
        $same = contend($db,(int)$f['edition'],[$job(1,null,$ticket),$job(1,null,$ticket)]);
        demand($same[0]['kind'] === 'accepted' && $same[1]['kind'] === 'accepted'
            && $same[0]['id'] === $same[1]['id'] && $same[0]['reference'] === $same[1]['reference']
            && $db->table('registrations')->count() === 1, 'Concurrent replay was not idempotent.');
        echo "PASS: Same-ticket replay creates exactly one registration.\n";

        // 2. Distinct tickets, different names, same normalized email: enough
        // capacity remains to prove the duplicate check instead of a capacity refusal.
        $duplicate = contend($db,(int)$f['edition'],[$job(2),$job(3,'PHASE21-PERSON-2@EXAMPLE.INVALID')]);
        $accepted = array_values(array_filter($duplicate,fn($r)=>$r['kind']==='accepted'));
        $refused = array_values(array_filter($duplicate,fn($r)=>$r['kind']==='refused'));
        demand(count($accepted) === 1 && count($refused) === 1 && $refused[0]['fields'] === ['email']
            && $db->table('registrations')->count() === 2, 'Concurrent duplicate email guard failed.');
        echo "PASS: One normalized email wins; the other is refused.\n";

        // 3. Four distinct requests compete for the final one of three places.
        $last = contend($db,(int)$f['edition'],[$job(4),$job(5),$job(6),$job(7)]);
        $accepted = array_values(array_filter($last,fn($r)=>$r['kind']==='accepted'));
        $refused = array_values(array_filter($last,fn($r)=>$r['kind']==='refused'));
        demand(count($accepted) === 1 && count($refused) === 3, 'Concurrent capacity guard failed.');
        foreach ($refused as $r) {
            demand($r['fields'] === ['registration'], 'Unexpected capacity refusal field.');
        }
        demand($db->table('registrations')->count() === 3
            && $db->table('registrations')->where('status','pending')->where('amount_due_centavos',0)->count() === 3
            && (int)$db->table('registrations')->sum('participant_count') === 3
            && $db->table('participants')->count() === 3
            && $db->table('participants')->distinct()->count('email') === 3
            && $db->table('registrations')->distinct()->count('reference_code') === 3
            && (int)$db->table('registration_counters')->where('kind','individual')->value('last_number') === 3
            && $db->table('privacy_acknowledgments')->count() === 3
            && $db->table('registration_policy_acknowledgments')->count() === 6
            && $db->table('audit_logs')->where('action','registration.submitted')->count() === 3,
            'Committed capacity, references, participants or acknowledgment inventory differs.');
        foreach (['registration_files','payment_claims','payment_transactions','qr_credentials','email_messages','jobs'] as $table) {
            demand(!$db->table($table)->exists(), 'Unexpected side effect: '.$table);
        }
        echo "PASS: Last-place contention preserves exact committed counts and produces no mail, payment, QR or file side effects.\n";
    } finally {
        try {
            if ($f !== null) {
                cleanup($app,$db,$f);
            }
        } finally {
            $db->selectOne('SELECT pg_advisory_unlock(21, 502)');
        }
    }
    echo "Phase 21 concurrent service gate passed: 3 batches, 8 independently guarded workers, empty isolated schema verified.\n";
}

try {
    demand(in_array($argv[1] ?? '', ['--probe','--worker','--recover-phase21'], true) && count($argv) === 2,
        'Use the guarded Phase21 runner.');
    $app = Safety::boot();
    if ($argv[1] === '--worker') {
        worker($app);
    } elseif ($argv[1] === '--recover-phase21') {
        recover($app);
    } else {
        probe($app);
    }
} catch (Throwable $e) {
    // No arbitrary exception context, SQL bindings, connection strings or credentials.
    fwrite(STDERR, 'Phase21 failed: '.get_class($e).PHP_EOL);
    if ($e instanceof \Illuminate\Database\QueryException) {
        $state = (string)($e->errorInfo[0] ?? 'unknown');
        fwrite(STDERR, 'SQLSTATE: '.(preg_match('/\A[A-Z0-9]{5}\z/D',$state) ? $state : 'unknown').PHP_EOL);
    } elseif (get_class($e) === RuntimeException::class) {
        fwrite(STDERR, $e->getMessage().PHP_EOL);
    }
    exit(1);
}
