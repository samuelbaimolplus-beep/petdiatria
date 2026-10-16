<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use LogicException;
use Tests\TestCase;

class ProductionResendConfigTest extends TestCase
{
    public function test_production_cli_rejects_the_log_mailer(): void
    {
        $this->app->instance('env', 'production');
        config(['mail.default' => 'log']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Production email delivery requires MAIL_MAILER=resend.');

        (new AppServiceProvider($this->app))->boot();
    }

    public function test_production_cli_rejects_a_missing_resend_key(): void
    {
        $this->app->instance('env', 'production');
        config([
            'mail.default' => 'resend',
            'resend.api_key' => null,
            'services.resend.key' => null,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Production email delivery requires RESEND_API_KEY.');

        (new AppServiceProvider($this->app))->boot();
    }
}
