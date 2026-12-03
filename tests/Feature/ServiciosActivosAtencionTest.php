<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Http\Controllers\Api\AtencionServicioController as ApiController;
use App\Modulos\AgendaAtencion\Http\Controllers\Web\AtencionWebController;
use App\Modulos\AgendaAtencion\Models\AtencionServicio;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class ServiciosActivosAtencionTest extends TestCase
{
    public function test_rechaza_nuevas_asignaciones_inactivas_y_conserva_historial_y_total(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('control_caja', fn (Blueprint $t) => $t->integer('id')->primary());
        DB::table('control_caja')->insert(['id' => 1]);
        Schema::create('pacientes', fn (Blueprint $table) => $table->id('id_paciente'));
        Schema::create('profesionales', fn (Blueprint $table) => $table->id('id_persona'));
        Schema::create('servicios', function (Blueprint $table) {
            $table->id('id_servicio');
            $table->string('estado');
            $table->decimal('precio_base', 10, 2);
        });
        Schema::create('atenciones', function (Blueprint $table) {
            $table->id('id_atencion');
            $table->string('estado');
            $table->decimal('total_final', 10, 2);
        });
        Schema::create('atencion_servicios', function (Blueprint $table) {
            $table->id('id_atencion_servicio');
            $table->unsignedBigInteger('id_atencion');
            $table->unsignedBigInteger('id_servicio');
            $table->integer('cantidad');
            $table->decimal('precio_unitario', 10, 2)->nullable();
            $table->decimal('descuento', 10, 2)->nullable();
        });
        DB::table('pacientes')->insert(['id_paciente' => 1]);
        DB::table('profesionales')->insert(['id_persona' => 1]);
        DB::table('servicios')->insert(['id_servicio' => 1, 'estado' => 'INACTIVO', 'precio_base' => 50]);
        DB::table('atenciones')->insert([
            ['id_atencion' => 1, 'estado' => 'EN_CURSO', 'total_final' => 100],
            ['id_atencion' => 2, 'estado' => 'EN_CURSO', 'total_final' => 0],
        ]);
        DB::table('atencion_servicios')->insert([
            'id_atencion_servicio' => 1, 'id_atencion' => 1, 'id_servicio' => 1,
            'cantidad' => 1, 'precio_unitario' => 100, 'descuento' => 0,
        ]);
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('canAccessModule')->with('atenciones')->andReturn(true);
        $usuario->shouldReceive('canWriteClinical')->andReturn(true);
        Auth::shouldReceive('user')->andReturn($usuario);

        $web = app(AtencionWebController::class);
        $api = app(ApiController::class);
        $intentos = [
            fn () => $web->store(Request::create('/', 'POST', [
                'id_paciente' => 1, 'id_profesional' => 1, 'tipo_atencion' => 'VETERINARIA',
                'fecha_hora_inicio' => '2026-10-30 10:00:00', 'estado' => 'EN_CURSO',
                'servicios' => [['id_servicio' => 1, 'cantidad' => 1]],
            ])),
            fn () => $web->storeServicio(Request::create('/', 'POST', ['id_servicio' => 1, 'cantidad' => 1]), 1),
            fn () => $api->store(Request::create('/', 'POST', ['id_atencion' => 1, 'id_servicio' => 1, 'cantidad' => 1])),
            fn () => $api->update(Request::create('/', 'PUT', ['id_atencion' => 2]), AtencionServicio::findOrFail(1)),
        ];
        foreach ($intentos as $intento) {
            try {
                $intento();
                $this->fail('Debe rechazar una nueva asignación de servicio inactivo.');
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }

        $this->assertSame(2, DB::table('atenciones')->count());
        $this->assertSame(1, DB::table('atencion_servicios')->count());
        $this->assertDatabaseHas('atencion_servicios', ['id_atencion_servicio' => 1, 'id_atencion' => 1, 'id_servicio' => 1]);
        $this->assertEquals(100, DB::table('atenciones')->where('id_atencion', 1)->value('total_final'));
    }
}
