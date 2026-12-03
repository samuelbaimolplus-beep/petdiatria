<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Services\CierrePeriodo;
use App\Modulos\ClientesMascotas\Http\Controllers\Web\ClienteWebController;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ServiciosProfesionales\Models\HorarioProfesional;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OnceConcurrenciaPostgresTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('pdo_pgsql')) {
            $this->markTestSkipped('PHP local no dispone de pdo_pgsql; no se acredita concurrencia PostgreSQL.');
        }
        $nombre = getenv('TEST_PG_DATABASE');
        if (! is_string($nombre) || ! str_starts_with($nombre, 'petdiatria_revision11_')) {
            $this->markTestSkipped('Configure TEST_PG_DATABASE con prefijo petdiatria_revision11_ en una base desechable.');
        }
        config(['database.default' => 'pgsql', 'database.connections.pgsql.host' => getenv('TEST_PG_HOST') ?: '127.0.0.1', 'database.connections.pgsql.port' => getenv('TEST_PG_PORT') ?: 55439, 'database.connections.pgsql.database' => $nombre, 'database.connections.pgsql.username' => getenv('TEST_PG_USER') ?: 'revision11', 'database.connections.pgsql.password' => getenv('TEST_PG_PASSWORD') ?: '']);
        DB::purge('pgsql');
        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    private function pareja(string $tipoA, array $a, string $tipoB, array $b, string $tabla, int $id, string $clave): array
    {
        $c = config('database.connections.pgsql');
        $env = ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => $c['host'], 'DB_PORT' => (string) $c['port'], 'DB_DATABASE' => $c['database'], 'DB_USERNAME' => $c['username'], 'DB_PASSWORD' => $c['password'], 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array'];
        DB::beginTransaction();
        DB::table($tabla)->where($clave, $id)->lockForUpdate()->first();
        $procesos = [];
        try {
            foreach ([[$tipoA, $a], [$tipoB, $b]] as [$tipo,$datos]) {
                $p = new Process([PHP_BINARY, base_path('tests/Support/ConcurrentWorker.php'), $tipo, json_encode($datos)], base_path(), $env, null, 20);
                $p->start();
                $procesos[] = $p;
            }
            usleep(400000);
            DB::commit();
            $resultados = [];
            foreach ($procesos as $p) {
                $p->wait();
                $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());
                $resultados[] = json_decode($p->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            }

            return $resultados;
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }foreach ($procesos as $p) {
                if ($p->isRunning()) {
                    $p->stop();
                }
            }
        }
    }

    public function test_registro_concurrente_del_mismo_documento_preserva_el_primer_propietario(): void
    {
        $usuario = Usuario::factory()->create();
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => 'RECEPCION'], ['estado' => 'ACTIVO']));
        $this->actingAs($usuario);
        $datos = ['documento' => 'CI-CONCURRENTE', 'nombre' => 'Primero', 'apellido1' => 'Prueba'];

        $c = config('database.connections.pgsql');
        $env = [
            'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $c['host'], 'DB_PORT' => (string) $c['port'], 'DB_DATABASE' => $c['database'],
            'DB_USERNAME' => $c['username'], 'DB_PASSWORD' => $c['password'], 'SESSION_DRIVER' => 'array',
        ];
        $segundo = new Process([PHP_BINARY, base_path('tests/Support/ConcurrentWorker.php'), 'registrar_propietario',
            json_encode(['usuario' => $usuario->getKey(), 'datos' => array_replace($datos, ['nombre' => 'Segundo'])])],
            base_path(), $env, null, 20);

        DB::beginTransaction();
        try {
            app(ClienteWebController::class)->store(Request::create('/clientes', 'POST', $datos));
            $segundo->start();
            $limite = microtime(true) + 8;
            do {
                DB::statement('SELECT pg_stat_clear_snapshot()');
                $espera = DB::selectOne("SELECT count(*) AS total FROM pg_stat_activity
                    WHERE datname = current_database() AND wait_event_type = 'Lock'
                    AND query LIKE 'insert into \"personas\"%'")->total;
                if ($espera > 0) {
                    break;
                }
                usleep(25_000);
            } while ($segundo->isRunning() && microtime(true) < $limite);
            $this->assertEquals(1, $espera, 'La segunda inserción debe alcanzar el índice antes del primer commit.');
            DB::commit();

            $segundo->wait();
            $this->assertTrue($segundo->isSuccessful(), $segundo->getErrorOutput());
            $resultado = json_decode($segundo->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertFalse($resultado['ok']);
            $this->assertSame(['Ya existe una persona registrada con ese documento de identidad.'], $resultado['errores']['documento']);
            $propietario = Persona::where('documento', $datos['documento'])->sole();
            $this->assertSame('Primero', $propietario->nombre);
            $this->assertDatabaseCount('propietarios', 1);
            $this->assertDatabaseCount('cuentas', 1);
            $this->assertDatabaseHas('cuentas', ['id_propietario' => $propietario->getKey()]);
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            if ($segundo->isRunning()) {
                $segundo->stop();
            }
        }
    }

    private function datosAgenda(): array
    {
        $p = Paciente::factory()->create();
        $prof = Profesional::factory()->create();
        $inicio = now()->addDay()->startOfDay()->addHours(9);
        HorarioProfesional::create(['id_profesional' => $prof->id_persona, 'dia_semana' => $inicio->dayOfWeekIso, 'hora_inicio' => '08:00', 'hora_fin' => '18:00', 'estado' => 'ACTIVO']);

        return ['prof' => $prof->id_persona, 'pac' => $p->id_paciente, 'inicio' => $inicio->toDateTimeString(), 'fin' => $inicio->copy()->addMinutes(30)->toDateTimeString()];
    }

    public function test_dos_reservas_simultaneas_solo_confirman_una(): void
    {
        $d = $this->datosAgenda();
        $r = $this->pareja('reserva', $d, 'reserva', $d, 'profesionales', $d['prof'], 'id_persona');
        $this->assertSame(1, Cita::count());
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])));
    }

    public function test_reserva_y_bloqueo_simultaneos_no_coexisten(): void
    {
        $d = $this->datosAgenda();
        $r = $this->pareja('reserva', $d, 'bloqueo', $d, 'profesionales', $d['prof'], 'id_persona');
        $this->assertSame(1, DB::table('citas')->count() + DB::table('bloqueo_agendas')->count());
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])));
    }

    private function datosCaja(): array
    {
        $u = Usuario::factory()->create();
        $rol = Rol::create(['nombre' => 'ADMIN', 'estado' => 'ACTIVO']);
        $u->roles()->attach($rol->id_rol);
        $this->actingAs($u);
        $a = Atencion::factory()->create(['id_cita' => null, 'total_final' => 100]);
        $m = MetodoPago::create(['nombre' => 'EFECTIVO', 'estado' => 'ACTIVO']);
        $this->post('/caja/cobro', ['id_atencion' => $a->id_atencion, 'id_metodo_pago' => $m->id_metodo_pago, 'monto' => '40.00'])->assertRedirect();
        DB::table('pagos')->update(['fecha_hora' => now()->subHour()]);
        $p = ['desde' => now()->subHours(2)->toDateTimeString(), 'hasta' => now()->toDateTimeString(), 'efectivo_contado' => '40.00', 'usuario' => $u->id_usuario];
        $p['huella'] = app(CierrePeriodo::class)->resumen($p)['huella'];

        return $p;
    }

    public function test_dos_cierres_simultaneos_solo_consolidan_uno(): void
    {
        $d = $this->datosCaja();
        $r = $this->pareja('cierre', $d, 'cierre', $d, 'control_caja', 1, 'id');
        $this->assertSame(1, DB::table('cierre_cajas')->count());
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])));
    }

    public function test_anulacion_contra_cierre_nunca_deja_pago_anulado_consolidado(): void
    {
        $d = $this->datosCaja();
        $pago = DB::table('pagos')->value('id_pago');
        $this->pareja('cierre', $d, 'anular', ['usuario' => $d['usuario'], 'pago' => $pago], 'control_caja', 1, 'id');
        $this->assertSame(0, DB::table('pagos')->where('estado', 'ANULADO')->whereNotNull('id_cierre')->count());
        $this->assertTrue(DB::table('cierre_cajas')->count() === 1 || DB::table('pagos')->where('estado', 'ANULADO')->count() === 1);
    }
}
