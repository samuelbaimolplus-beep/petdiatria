<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProvisionInitialAdminTest extends TestCase
{
    public function test_provisioning_is_blocked_when_the_effective_host_is_not_neon(): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.url' => null,
            'database.connections.pgsql.host' => '127.0.0.1',
        ]);

        $this->artisan('app:provision-initial-admin')
            ->assertFailed();
    }

    public function test_provisioning_uses_the_database_url_host_for_its_neon_safeguard(): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.url' => 'postgresql://localhost/petdiatria',
            'database.connections.pgsql.host' => 'ep-example.neon.tech',
        ]);

        $this->artisan('app:provision-initial-admin')
            ->assertFailed();
    }
}
