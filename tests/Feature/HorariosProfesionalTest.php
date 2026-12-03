<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ServiciosProfesionales\Http\Controllers\Api\HorarioProfesionalController as ApiController;
use App\Modulos\ServiciosProfesionales\Http\Controllers\Web\ProfesionalWebController;
use App\Modulos\ServiciosProfesionales\Models\HorarioProfesional;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class HorariosProfesionalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('profesionales', fn (Blueprint $table) => $table->id('id_persona'));
        Schema::create('citas', function (Blueprint $t) {
            $t->id('id_cita');
            $t->integer('id_profesional');
            $t->dateTime('fecha_hora_inicio');
            $t->dateTime('fecha_hora_fin');
            $t->string('estado');
        });
        Schema::create('horario_profesionales', function (Blueprint $table) {
            $table->id('id_horario');
            $table->unsignedBigInteger('id_profesional');
            $table->integer('dia_semana');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->string('estado')->nullable();
        });
        DB::table('profesionales')->insert(['id_persona' => 1]);
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('canAccessModule')->with('profesionales', 'write')->andReturn(true);
        Auth::shouldReceive('user')->andReturn($usuario);
    }

    public function test_ambas_vias_rechazan_dias_y_rangos_invalidos(): void
    {
        $casos = [
            ['dia_semana' => 'Inventado', 'hora_inicio' => '08:00', 'hora_fin' => '09:00'],
            ['dia_semana' => 8, 'hora_inicio' => '08:00', 'hora_fin' => '09:00'],
            ['dia_semana' => 1, 'hora_inicio' => '25:00', 'hora_fin' => '09:00'],
            ['dia_semana' => 1, 'hora_inicio' => '10:00', 'hora_fin' => '09:00'],
            ['dia_semana' => 1, 'hora_inicio' => '09:00', 'hora_fin' => '09:00'],
        ];
        foreach ($casos as $caso) {
            foreach (['web', 'api'] as $via) {
                $datos = $caso + ['estado' => 'ACTIVO', 'id_profesional' => 1];
                try {
                    $request = Request::create('/', 'POST', $datos);
                    if ($via === 'web') {
                        app(ProfesionalWebController::class)->storeHorario($request, 1);
                    } else {
                        app(ApiController::class)->store($request);
                    }
                    $this->fail("La vía {$via} debe rechazar el horario inválido.");
                } catch (ValidationException $exception) {
                    $this->assertNotEmpty($exception->errors());
                }
            }
        }
        $this->assertSame(0, DB::table('horario_profesionales')->count());
    }

    public function test_api_rechaza_cruces_y_admite_turnos_contiguos_y_actualizacion_propia(): void
    {
        $api = app(ApiController::class);
        $base = ['id_profesional' => 1, 'dia_semana' => 1, 'estado' => 'ACTIVO'];
        $api->store(Request::create('/', 'POST', $base + ['hora_inicio' => '08:00', 'hora_fin' => '09:00']));
        $api->store(Request::create('/', 'POST', $base + ['hora_inicio' => '09:00', 'hora_fin' => '10:00']));
        $this->assertSame(2, HorarioProfesional::count());

        try {
            $api->store(Request::create('/', 'POST', $base + ['hora_inicio' => '08:30', 'hora_fin' => '09:30']));
            $this->fail('Debe rechazar el cruce.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('hora_inicio', $exception->errors());
        }
        $turno = HorarioProfesional::orderBy('id_horario')->firstOrFail();
        $api->update(Request::create('/', 'PUT', ['estado' => 'INACTIVO']), $turno);
        $this->assertSame('INACTIVO', $turno->fresh()->estado);
        $this->assertSame(2, HorarioProfesional::count());
    }
}
