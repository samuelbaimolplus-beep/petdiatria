<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Tests\TestCase;

class HttpsConfigurationTest extends TestCase
{
    private function configureHttps(bool $force, bool $secureCookie): void
    {
        config([
            'app.env' => 'production',
            'app.url' => 'http://example.test',
            'app.force_https' => $force,
            'session.secure' => $secureCookie,
        ]);
        (new AppServiceProvider($this->app))->boot();
    }

    public function test_http_can_redirect_to_login_and_set_a_session_cookie_in_production(): void
    {
        $this->configureHttps(false, false);

        $response = $this->get('http://example.test/');
        $response->assertRedirect('http://example.test/login');
        $response->assertHeaderMissing('Strict-Transport-Security');
        $cookies = array_filter($response->headers->getCookies(),
            fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertCount(1, $cookies);
        $this->assertFalse(reset($cookies)->isSecure());
    }

    public function test_https_can_be_forced_again(): void
    {
        $this->configureHttps(true, true);

        $response = $this->get('http://example.test/');
        $response->assertRedirect('https://example.test/login');
        $cookies = array_filter($response->headers->getCookies(),
            fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertCount(1, $cookies);
        $this->assertTrue(reset($cookies)->isSecure());
    }

    public function test_https_behind_the_proxy_keeps_https_links_and_hsts(): void
    {
        $this->configureHttps(false, false);

        $response = $this->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('http://example.test/');
        $response->assertRedirect('https://example.test/login');
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
