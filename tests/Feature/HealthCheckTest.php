<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_checks_do_not_require_a_session_store(): void
    {
        $this->withoutExceptionHandling();
        // Base efímera sin tabla de sesiones: cualquier lectura o escritura fallaría.
        config([
            'session.driver' => 'database',
            'session.connection' => 'sqlite',
            'session.table' => 'missing_healthcheck_sessions',
        ]);

        $this->get('/health')->assertOk()->assertSeeText('OK')->assertCookieMissing(config('session.cookie'));
        $this->get('/up')->assertOk()->assertCookieMissing(config('session.cookie'));
    }
}
