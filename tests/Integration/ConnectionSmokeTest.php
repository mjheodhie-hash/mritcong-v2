<?php

namespace Tests\Integration;

final class ConnectionSmokeTest extends IntegrationTestCase
{
    public function test_connection_is_local_and_mail_is_in_memory(): void
    {
        $identity = Safety::identity($this->app->make('db')->connection()->getPdo());
        $this->assertSame('mritcong_testing', $identity['database_name']);
        $this->assertSame('array', config('mail.default'));
        $this->assertSame(['array'], array_keys(config('mail.mailers')));
        $this->assertSame(['pgsql'], array_keys(config('database.connections')));
        $this->assertFalse(config('mritcong-invitations.enabled'));
    }
}
