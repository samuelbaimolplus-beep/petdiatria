<?php

namespace Tests\Feature;

use App\Support\BaseDatosPruebas;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Mockery;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

class BaseDatosPruebasTest extends TestCase
{
    public function test_el_arranque_normaliza_los_tres_origenes_de_configuracion(): void
    {
        $conexion = DB::connection();
        BaseDatosPruebas::verificar($conexion);
        $base = $conexion->getDatabaseName();

        $this->assertContains($base, [':memory:', BaseDatosPruebas::BASE_POSTGRES]);
        $this->assertSame($base, getenv('DB_DATABASE'));
        $this->assertSame($base, $_ENV['DB_DATABASE']);
        $this->assertSame($base, $_SERVER['DB_DATABASE']);
    }

    public function test_no_intenta_conectar_a_la_base_de_trabajo_para_validarla(): void
    {
        $conexion = Mockery::mock(Connection::class);
        $conexion->shouldReceive('getDriverName')->andReturn('pgsql');
        $conexion->shouldReceive('getDatabaseName')->andReturn('petdiatria_local');
        $conexion->shouldNotReceive('getPdo');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('la conexión efectiva no corresponde');
        BaseDatosPruebas::verificar($conexion);
    }

    public function test_los_comandos_destructivos_se_bloquean_fuera_del_entorno_de_pruebas(): void
    {
        $this->app->instance('env', 'local');

        try {
            foreach (['migrate:fresh', 'migrate:reset', 'migrate:refresh', 'migrate:rollback', 'db:wipe'] as $comando) {
                try {
                    Event::dispatch(new CommandStarting($comando, new ArrayInput([]), new NullOutput));
                    $this->fail("No se bloqueó {$comando}.");
                } catch (RuntimeException $e) {
                    $this->assertStringContainsString('reservado para la base exclusiva de pruebas', $e->getMessage());
                }
            }
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
