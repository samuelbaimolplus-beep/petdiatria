<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Tests\TestCase;
use Throwable;

class ProductionResendConfigTest extends TestCase
{
    public function test_production_cli_can_boot_without_a_resend_key(): void
    {
        $this->app->instance('env', 'production');
        config([
            'mail.default' => 'resend',
            'resend.api_key' => null,
            'services.resend.key' => null,
        ]);

        (new AppServiceProvider($this->app))->boot();

        $this->assertTrue(true);
    }

    public function test_production_send_without_a_resend_key_fails_with_a_clear_error(): void
    {
        $this->app->instance('env', 'production');
        config([
            'mail.default' => 'resend',
            'resend.api_key' => null,
            'services.resend.key' => null,
        ]);

        try {
            Mail::raw('Build check', function ($message): void {
                $message->to('test@example.test')->subject('Build check');
            });
            $this->fail('The production mailer must reject a missing Resend key.');
        } catch (Throwable $exception) {
            $this->assertStringContainsString('RESEND_API_KEY', $exception->getMessage());
        }
    }

    public function test_production_send_with_an_empty_resend_key_fails_before_network_access(): void
    {
        $this->app->instance('env', 'production');
        config([
            'mail.default' => 'resend',
            'resend.api_key' => '',
            'services.resend.key' => null,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Production email delivery requires RESEND_API_KEY.');

        Mail::raw('Build check', function ($message): void {
            $message->to('test@example.test')->subject('Build check');
        });
    }

    public function test_production_send_rejects_the_log_mailer(): void
    {
        $this->app->instance('env', 'production');
        config([
            'mail.default' => 'log',
            'resend.api_key' => null,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Production email delivery requires MAIL_MAILER=resend.');

        Mail::raw('Build check', function ($message): void {
            $message->to('test@example.test')->subject('Build check');
        });
    }
}
