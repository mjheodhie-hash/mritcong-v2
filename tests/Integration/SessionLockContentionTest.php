<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Exercise the database cache lock used in production, using two independently guarded local connections. */
final class SessionLockContentionTest extends IntegrationTestCase
{
    public function test_database_session_lock_excludes_another_connection_until_release(): void
    {
        // No transaction wrapper: the second connection must see the first one's committed lock row.
        // Safety::boot already removed alternate connections; clone only the verified local configuration.
        $config=config('database.connections.pgsql');
        config(['database.connections.phase13_peer'=>$config]);
        $first=DB::connection('pgsql');
        $second=DB::connection('phase13_peer');
        Safety::identity($first->getPdo());
        Safety::identity($second->getPdo());
        self::assertNotSame($first->getPdo(),$second->getPdo());
        self::assertSame(0,$first->transactionLevel());
        $name='phase13-session-lock-'.Str::uuid();
        $prefix='phase13-lock-test:';
        $store=['driver'=>'database','table'=>'cache','lock_table'=>'cache_locks','prefix'=>$prefix,'lock_lottery'=>[0,100]];
        config(['cache.stores.phase13_first'=>$store+['connection'=>'pgsql','lock_connection'=>'pgsql'],
            'cache.stores.phase13_peer'=>$store+['connection'=>'phase13_peer','lock_connection'=>'phase13_peer']]);
        $a=Cache::store('phase13_first')->lock($name,60);
        $b=Cache::store('phase13_peer')->lock($name,60);
        try {
            self::assertTrue($a->get());
            self::assertFalse($b->get());
            // A non-owner may not release the first connection's lock.
            self::assertFalse($b->release());
            self::assertFalse($b->get());
            self::assertTrue($a->release());
            self::assertTrue($b->get());
            self::assertFalse($a->get());
        } finally {
            $a->release();
            $b->release();
            // Only this uniquely generated test row may be cleaned up; no general cache flush.
            $first->table('cache_locks')->where('key',$prefix.$name)->delete();
            DB::purge('phase13_peer');
        }
        self::assertFalse($first->table('cache_locks')->where('key',$prefix.$name)->exists());
    }
}
