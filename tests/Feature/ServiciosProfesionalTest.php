<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ServiciosProfesionales\Http\Controllers\Web\ProfesionalWebController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class ServiciosProfesionalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('profesionales', fn (Blueprint $table) => $table->id('id_persona'));
        Schema::create('servicios', fn (Blueprint $table) => $table->id('id_servicio'));
        Schema::create('profesional_servicio', function (Blueprint $table) {
            $table->unsignedBigInteger('id_profesional');
            $table->unsignedBigInteger('id_servicio');
            $table->primary(['id_profesional', 'id_servicio']);
        });
        DB::table('profesionales')->insert(['id_persona' => 1]);
        DB::table('servicios')->insert([['id_servicio' => 10], ['id_servicio' => 20]]);
        DB::table('profesional_servicio')->insert(['id_profesional' => 1, 'id_servicio' => 10]);

        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('canAccessModule')->with('profesionales', 'write')->andReturn(true);
        Auth::shouldReceive('user')->andReturn($usuario);
    }

    public function test_rechaza_servicio_inexistente_y_conserva_asignaciones(): void
    {
        try {
            app(ProfesionalWebController::class)->updateServicios(Request::create('/', 'PUT', ['servicios' => [20, 999]]), 1);
            $this->fail('Debe rechazar el identificador inexistente.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('servicios.1', $exception->errors());
        }

        $this->assertEquals([10], DB::table('profesional_servicio')->pluck('id_servicio')->all());
    }

    public function test_actualiza_asignaciones_y_desmarcar_todo_las_retira(): void
    {
        $controller = app(ProfesionalWebController::class);
        $controller->updateServicios(Request::create('/', 'PUT', ['servicios' => [20]]), 1);
        $this->assertEquals([20], DB::table('profesional_servicio')->pluck('id_servicio')->all());

        $controller->updateServicios(Request::create('/', 'PUT'), 1);
        $this->assertSame(0, DB::table('profesional_servicio')->count());
    }

    public function test_rechaza_un_valor_que_no_es_lista(): void
    {
        try {
            app(ProfesionalWebController::class)->updateServicios(Request::create('/', 'PUT', ['servicios' => '20']), 1);
            $this->fail('Debe rechazar un valor que no es lista.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('servicios', $exception->errors());
        }

        $this->assertEquals([10], DB::table('profesional_servicio')->pluck('id_servicio')->all());
    }
}
