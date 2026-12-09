<?php

namespace Tests\Feature;

use Tests\TestCase;

class CheckDeploymentTest extends TestCase
{
    private string $publicTemporal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publicTemporal = sys_get_temp_dir().'/petdiatria-deploy-'.bin2hex(random_bytes(6));
        mkdir($this->publicTemporal.'/build', 0700, true);
        file_put_contents($this->publicTemporal.'/build/manifest.json', '{}');
        $this->app->usePublicPath($this->publicTemporal);
        $this->app->instance('env', 'production');
        config([
            'app.debug' => false, 'app.url' => 'https://petdiatria-prueba.onrender.com',
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)), 'app.force_https' => true,
            'session.secure' => true, 'session.driver' => 'database', 'cache.default' => 'database',
            'queue.default' => 'sync', 'database.default' => 'pgsql', 'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.com', 'mail.mailers.smtp.username' => 'prueba',
            'mail.mailers.smtp.password' => 'secreto-de-prueba', 'mail.from.address' => 'prueba@example.com',
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->publicTemporal)) {
            if (is_file($this->publicTemporal.'/build/manifest.json')) {
                unlink($this->publicTemporal.'/build/manifest.json');
            }
            rmdir($this->publicTemporal.'/build');
            rmdir($this->publicTemporal);
        }
        parent::tearDown();
    }

    public function test_valida_configuracion_sin_conectarse_ni_modificar_la_base(): void
    {
        $this->artisan('deploy:check', ['--sin-bd' => true])
            ->expectsOutputToContain('Configuración y archivos válidos; base de datos sin verificar.')
            ->assertSuccessful();
    }

    public function test_rechaza_debug_dominio_de_ejemplo_y_clave_invalida_sin_mostrar_secretos(): void
    {
        config(['app.debug' => true, 'app.url' => 'https://TU-SERVICIO.onrender.com', 'app.key' => 'clave-privada-invalida']);
        $this->artisan('deploy:check', ['--sin-bd' => true])
            ->expectsOutputToContain('APP_DEBUG debe ser false.')
            ->expectsOutputToContain('APP_URL debe contener el dominio HTTPS real')
            ->expectsOutputToContain('APP_KEY falta o no es válida.')
            ->doesntExpectOutputToContain('clave-privada-invalida')
            ->assertFailed();
    }

    public function test_no_permite_arrancar_sin_recursos_compilados_ni_correo_configurado(): void
    {
        unlink($this->publicTemporal.'/build/manifest.json');
        config(['mail.mailers.smtp.password' => '']);
        $this->artisan('deploy:check', ['--sin-bd' => true])
            ->expectsOutputToContain('Falta configurar MAIL_PASSWORD.')
            ->expectsOutputToContain('Faltan los recursos compilados')
            ->assertFailed();
    }

    public function test_resend_requiere_una_clave_y_un_remitente_validos(): void
    {
        config(['mail.default' => 'resend', 'services.resend.key' => '', 'mail.from.address' => 'direccion-invalida']);
        $this->artisan('deploy:check', ['--sin-bd' => true])
            ->expectsOutputToContain('Falta configurar RESEND_API_KEY.')
            ->expectsOutputToContain('MAIL_FROM_ADDRESS debe ser una dirección válida.')
            ->assertFailed();

        config(['services.resend.key' => 'clave-de-prueba', 'mail.from.address' => 'prueba@example.com']);
        $this->artisan('deploy:check', ['--sin-bd' => true])->assertSuccessful();
    }
}
