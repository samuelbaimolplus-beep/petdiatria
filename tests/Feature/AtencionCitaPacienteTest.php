<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Http\Controllers\Web\AtencionWebController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class AtencionCitaPacienteTest extends TestCase
{
    public function test_rechaza_cita_de_otra_mascota_sin_crear_atencion_ni_cambiar_citas(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('pacientes', fn (Blueprint $table) => $table->id('id_paciente'));
        Schema::create('profesionales', fn (Blueprint $table) => $table->id('id_persona'));
        Schema::create('citas', function (Blueprint $table) {
            $table->id('id_cita');
            $table->unsignedBigInteger('id_paciente');
            $table->string('estado');
        });
        Schema::create('atenciones', fn (Blueprint $table) => $table->id('id_atencion'));
        DB::table('pacientes')->insert([['id_paciente' => 1], ['id_paciente' => 2]]);
        DB::table('profesionales')->insert(['id_persona' => 1]);
        DB::table('citas')->insert([
            ['id_cita' => 1, 'id_paciente' => 1, 'estado' => 'CONFIRMADA'],
            ['id_cita' => 2, 'id_paciente' => 2, 'estado' => 'CONFIRMADA'],
        ]);

        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('canAccessModule')->with('atenciones')->andReturn(true);
        $usuario->shouldReceive('canWriteClinical')->andReturn(true);
        Auth::shouldReceive('user')->andReturn($usuario);
        $request = Request::create('/', 'POST', [
            'id_paciente' => 1,
            'id_cita' => 2,
            'id_profesional' => 1,
            'tipo_atencion' => 'VETERINARIA',
            'motivo_consulta' => 'Control preventivo',
            'fecha_hora_inicio' => '2026-10-30 10:00:00',
            'estado' => 'EN_CURSO',
        ]);

        try {
            app(AtencionWebController::class)->store($request);
            $this->fail('Debe rechazar una cita de otra mascota.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('id_cita', $exception->errors());
        }

        $this->assertSame(0, DB::table('atenciones')->count());
        $this->assertDatabaseHas('citas', ['id_cita' => 1, 'estado' => 'CONFIRMADA']);
        $this->assertDatabaseHas('citas', ['id_cita' => 2, 'estado' => 'CONFIRMADA']);
    }
}
