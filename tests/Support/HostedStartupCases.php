<?php

// Entirely synthetic. No Laravel boot, database, credentials or network needed.
return (static function (): array {
    $now = strtotime('2026-12-15T00:00:00Z');
    $ready = [
        'app.env'=>'production', 'app.debug'=>false, 'session.secure'=>true,
        'database.default'=>'pgsql', 'session.driver'=>'database', 'cache.default'=>'database',
        'queue.default'=>'database', 'mail.default'=>'array', 'mail.mailers.array.transport'=>'array',
        'mail.mailers.brevo.key'=>'TEST-ONLY-KEY', 'mail.operational.not_before'=>'2026-12-05T22:57:28Z',
        'mail.from.address'=>'sender@example.invalid', 'mail.from.name'=>'Test Only',
        'mail.mailers.brevo.transport'=>'brevo', 'mritcong-delivery.enabled'=>true,
        'mritcong-invitations.enabled'=>true, 'mail.operational.daily_attempt_limit'=>300,
        'queue.connections.database.driver'=>'database', 'queue.connections.database.retry_after'=>90,
        'queue.connections.database.connection'=>'pgsql', 'queue.connections.database.table'=>'jobs',
        'hashing.driver'=>'argon2id',
    ];
    $off = array_replace($ready, ['mail.mailers.brevo.key'=>null, 'mail.operational.not_before'=>'',
        'mritcong-delivery.enabled'=>false, 'mritcong-invitations.enabled'=>false]);
    $cases = [];
    $add = static function (string $name, array $config, array $expected = [], string $mode = 'enabled', ?string $expectedMode = 'enabled', bool $argon = true, ?array $env = null) use (&$cases, $now): void {
        $cases[$name] = [$config, $now, $argon, $expectedMode, $env, $mode, $expected];
    };
    $add('complete configuration', $ready);
    $add('disabled configuration', $off, [], 'disabled', 'disabled');
    $add('disabled configuration with empty key', array_replace($off,['mail.mailers.brevo.key'=>'']), [], 'disabled', 'disabled');
    $add('cutoff exactly now', array_replace($ready,['mail.operational.not_before'=>'2026-12-15T00:00:00Z']));
    $add('minimum daily limit', array_replace($ready,['mail.operational.daily_attempt_limit'=>'1']));
    $add('queue default PostgreSQL connection', array_replace($ready,['queue.connections.database.connection'=>null]));
    $add('minimum valid retry interval', array_replace($ready,['queue.connections.database.retry_after'=>61]));
    $add('valid raw environment', $ready, [], 'enabled', 'enabled', true, ['BREVO_API_KEY'=>'TEST-ONLY-KEY','MRITCONG_MAIL_NOT_BEFORE'=>'2026-12-05T22:57:28Z']);
    $add('absent raw environment in disabled mode', $off, [], 'disabled', 'disabled', true, []);
    $add('expected enabled but resolved disabled', $off, ['Startup email mode must match resolved Laravel configuration'], 'disabled');
    $add('expected disabled but resolved enabled', $ready, ['Startup email mode must match resolved Laravel configuration'], 'enabled', 'disabled');
    $add('key lost during configuration loading', $ready, ['BREVO_API_KEY must match the application process environment'], 'enabled', 'enabled', true, ['MRITCONG_MAIL_NOT_BEFORE'=>'2026-12-05T22:57:28Z']);
    $add('cutoff differs from environment', $ready, ['MRITCONG_MAIL_NOT_BEFORE must match the application process environment'], 'enabled', 'enabled', true, ['BREVO_API_KEY'=>'TEST-ONLY-KEY','MRITCONG_MAIL_NOT_BEFORE'=>'2026-12-06T00:00:00Z']);
    $add('both raw settings missing while configuration says enabled', $ready, ['BREVO_API_KEY must match the application process environment','MRITCONG_MAIL_NOT_BEFORE must match the application process environment'], 'enabled', 'enabled', true, []);
    $add('disabled mode with delivery enabled', array_replace($off,['mritcong-delivery.enabled'=>true]), ['Email delivery must be disabled without credentials and cutoff'], 'disabled', 'disabled');
    $add('disabled mode with invitations enabled', array_replace($off,['mritcong-invitations.enabled'=>true]), ['Personnel invitations must be disabled without credentials and cutoff'], 'disabled', 'disabled');
    $add('argon2id runtime unsupported', $ready, ['PHP must support argon2id'], 'enabled', 'enabled', false);
    foreach ([
        ['wrong environment','app.env','local','APP_ENV must be production'],
        ['debug enabled','app.debug',true,'APP_DEBUG must be false'],
        ['insecure cookies','session.secure',false,'SESSION_SECURE_COOKIE must be true'],
        ['wrong database','database.default','sqlite','DB_CONNECTION must be pgsql'],
        ['wrong session','session.driver','file','SESSION_DRIVER must be database'],
        ['wrong cache','cache.default','file','CACHE_STORE must be database'],
        ['wrong default queue','queue.default','sync','QUEUE_CONNECTION must be database'],
        ['wrong default mailer','mail.default','smtp','MAIL_MAILER must be array'],
        ['wrong array transport','mail.mailers.array.transport','smtp','Array mail transport must remain in memory'],
        ['missing key','mail.mailers.brevo.key',null,'BREVO_API_KEY must be nonempty without whitespace or control characters'],
        ['blank key','mail.mailers.brevo.key','   ','BREVO_API_KEY must be nonempty without whitespace or control characters'],
        ['key line break','mail.mailers.brevo.key',"TEST\nONLY",'BREVO_API_KEY must be nonempty without whitespace or control characters'],
        ['key wrong type','mail.mailers.brevo.key',true,'BREVO_API_KEY must be nonempty without whitespace or control characters'],
        ['invalid sender','mail.from.address','not-an-email','MAIL_FROM_ADDRESS must be a valid email address'],
        ['missing sender name','mail.from.name','   ','MAIL_FROM_NAME must be nonempty without control characters'],
        ['sender name newline','mail.from.name',"Test\nOnly",'MAIL_FROM_NAME must be nonempty without control characters'],
        ['wrong transport','mail.mailers.brevo.transport','smtp','Brevo transport must be configured'],
        ['delivery disabled','mritcong-delivery.enabled',false,'Email delivery readiness must be enabled'],
        ['invitations disabled','mritcong-invitations.enabled',false,'Personnel invitation readiness must be enabled'],
        ['wrong queue driver','queue.connections.database.driver','redis','Database queue driver must be database'],
        ['retry equals timeout','queue.connections.database.retry_after',60,'DB_QUEUE_RETRY_AFTER must exceed the 60-second worker timeout'],
        ['retry wrong type','queue.connections.database.retry_after','90','DB_QUEUE_RETRY_AFTER must exceed the 60-second worker timeout'],
        ['wrong queue database','queue.connections.database.connection','sqlite','DB_QUEUE_CONNECTION must be pgsql or absent'],
        ['wrong queue table','queue.connections.database.table','other','DB_QUEUE_TABLE must be jobs'],
        ['wrong hash driver','hashing.driver','bcrypt','HASH_DRIVER must be argon2id'],
    ] as [$label,$field,$value,$message]) $add($label,array_replace($ready,[$field=>$value]),[$message]);
    foreach ([null,'','2026-12-15T00:00:01Z','2026-02-30T00:00:00Z','2026-12-05T22:57:28+00:00','2026-12-05T22:57:28.000Z','2026-12-05T22:57:28Z ',true] as $index=>$value) {
        $add('invalid cutoff '.$index,array_replace($ready,['mail.operational.not_before'=>$value]),['MRITCONG_MAIL_NOT_BEFORE must be a valid UTC timestamp not in the future']);
    }
    foreach ([0,301,-1,'030','1.0','300 ',true,null] as $index=>$value) {
        $add('invalid daily limit '.$index,array_replace($ready,['mail.operational.daily_attempt_limit'=>$value]),['MRITCONG_BREVO_DAILY_ATTEMPT_LIMIT must be an integer from 1 to 300']);
    }
    return $cases;
})();
