<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Http\Controllers\Api\ParticipacionAtencionController;
use App\Modulos\AgendaAtencion\Http\Controllers\Web\AtencionWebController;
use App\Modulos\Reportes\Http\Controllers\Web\ReporteWebController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

/** Pruebas de diagnóstico del punto 46; describen resultados observados, no requisitos aprobados. */
class DiagnosticoPunto46Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('personas', function (Blueprint $t) { $t->id('id_persona'); $t->string('nombre'); });
        Schema::create('pacientes', function (Blueprint $t) { $t->id('id_paciente'); $t->integer('id_propietario')->nullable(); });
        Schema::create('tarifas_servicio_especie', function (Blueprint $t) { $t->integer('id_servicio'); $t->integer('id_especie'); $t->decimal('precio', 10, 2); });
        Schema::create('profesionales', function (Blueprint $t) { $t->id('id_persona'); $t->string('estado'); });
        Schema::create('atenciones', function (Blueprint $t) { $t->id('id_atencion'); $t->integer('id_paciente')->nullable(); $t->integer('id_cita')->nullable(); $t->integer('id_promocion')->nullable(); $t->dateTime('fecha_hora_inicio')->nullable(); $t->dateTime('fecha_hora_fin')->nullable(); $t->string('estado'); $t->text('observaciones')->nullable(); $t->text('recomendaciones')->nullable(); $t->decimal('total_final', 10, 2)->nullable(); });
        Schema::create('participacion_atencions', function (Blueprint $t) { $t->id('id_participacion'); $t->integer('id_atencion'); $t->integer('id_profesional'); $t->string('rol_atencion')->nullable(); $t->string('observaciones')->nullable(); });
        Schema::create('servicios', function (Blueprint $t) { $t->id('id_servicio'); $t->string('nombre'); $t->string('estado'); $t->string('categoria')->default('ESTETICA'); $t->decimal('precio_base', 10, 2); });
        Schema::create('atencion_servicios', function (Blueprint $t) { $t->id('id_atencion_servicio'); $t->integer('id_atencion'); $t->integer('id_servicio'); $t->integer('cantidad'); $t->decimal('precio_unitario', 10, 2); $t->decimal('descuento', 10, 2); });
        Schema::create('atencion_esteticas', function (Blueprint $t) { $t->integer('id_atencion')->primary(); $t->string('modalidad')->nullable(); $t->string('estado_pelaje')->nullable(); $t->text('caracteristicas_observadas')->nullable(); });
        Schema::create('atencion_veterinarias', fn (Blueprint $t) => $t->integer('id_atencion')->primary());
        DB::table('pacientes')->insert(['id_paciente' => 1, 'id_propietario' => 1]);
        DB::table('personas')->insert([['id_persona' => 1, 'nombre' => 'Activo'], ['id_persona' => 2, 'nombre' => 'Inactivo']]);
        DB::table('profesionales')->insert([['id_persona' => 1, 'estado' => 'ACTIVO'], ['id_persona' => 2, 'estado' => 'INACTIVO']]);
        DB::table('servicios')->insert([['id_servicio' => 1, 'nombre' => 'Baño', 'estado' => 'ACTIVO', 'precio_base' => 50], ['id_servicio' => 2, 'nombre' => 'Inactivo', 'estado' => 'INACTIVO', 'precio_base' => 30]]);
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('canAccessModule')->with('atenciones')->andReturn(true);
        $usuario->shouldReceive('canAccessModule')->with('reportes')->andReturn(true);
        Auth::shouldReceive('user')->andReturn($usuario);
        session()->start();
    }

    public function test_cu33_web_y_api_difieren_en_profesional_y_atencion(): void
    {
        DB::table('atenciones')->insert([['id_atencion' => 1, 'estado' => 'EN_CURSO'], ['id_atencion' => 2, 'estado' => 'FINALIZADA']]);
        $web = app(AtencionWebController::class);
        $request = fn ($prof) => Request::create('/', 'POST', ['id_profesional' => $prof, 'rol_atencion' => 'ASISTENTE']);
        $web->storeParticipante($request(1), 1);
        $web->storeParticipante($request(2), 1);
        $web->storeParticipante($request(1), 2);
        $this->assertSame(1, DB::table('participacion_atencions')->count());
        $this->assertDatabaseHas('participacion_atencions', ['id_atencion' => 1, 'id_profesional' => 1, 'rol_atencion' => 'ASISTENTE']);
        $api = app(ParticipacionAtencionController::class);
        $api->store(Request::create('/', 'POST', ['id_atencion' => 1, 'id_profesional' => 2, 'rol_atencion' => 'ASISTENTE']));
        $api->store(Request::create('/', 'POST', ['id_atencion' => 2, 'id_profesional' => 1, 'rol_atencion' => 'ASISTENTE']));
        $api->store(Request::create('/', 'POST', ['id_atencion' => 1, 'id_profesional' => 1, 'rol_atencion' => 'VALOR_INVALIDO']));
        $this->assertDatabaseHas('participacion_atencions', ['id_atencion' => 1, 'id_profesional' => 2]);
        $this->assertDatabaseHas('participacion_atencions', ['id_atencion' => 2, 'id_profesional' => 1]);
        $this->assertDatabaseHas('participacion_atencions', ['rol_atencion' => 'VALOR_INVALIDO']);
    }

    public function test_cu35_registra_estetica_pero_el_historial_filtra_solo_atenciones_veterinarias(): void
    {
        $datos = ['id_paciente' => 1, 'id_profesional' => 1, 'tipo_atencion' => 'ESTETICA', 'fecha_hora_inicio' => '2026-10-31 09:00:00', 'estado' => 'EN_CURSO', 'modalidad' => 'BAÑO', 'estado_pelaje' => 'NORMAL', 'caracteristicas_observadas' => 'Prueba', 'servicios' => [['id_servicio' => 1, 'cantidad' => 1]]];
        app(AtencionWebController::class)->store(Request::create('/', 'POST', $datos));
        $this->assertDatabaseHas('atencion_esteticas', ['modalidad' => 'BAÑO', 'estado_pelaje' => 'NORMAL', 'caracteristicas_observadas' => 'Prueba']);
        $this->assertDatabaseHas('atencion_servicios', ['id_servicio' => 1, 'cantidad' => 1]);
        $this->assertSame(0, \App\Modulos\AgendaAtencion\Models\Atencion::where('id_paciente', 1)->has('atencionVeterinaria')->count());
        $datos['servicios'][0]['id_servicio'] = 2;
        try { app(AtencionWebController::class)->store(Request::create('/', 'POST', $datos)); $this->fail('Servicio inactivo debe rechazarse.'); } catch (ValidationException $e) { $this->assertNotEmpty($e->errors()); }
        $this->assertSame(1, DB::table('atencion_esteticas')->count());
    }

    public function test_cu41_exportacion_aplica_el_filtro_de_profesional(): void
    {
        Schema::create('procedimientos', function (Blueprint $t) { $t->id('id_procedimiento'); $t->integer('id_atencion'); $t->dateTime('fecha_hora'); $t->string('descripcion'); });
        Schema::create('propietarios', fn (Blueprint $t) => $t->id('id_persona'));
        Schema::create('vacunaciones', function (Blueprint $t) { $t->integer('id_procedimiento')->primary(); $t->integer('id_uso')->nullable(); $t->date('proxima_dosis')->nullable(); $t->string('sitio_aplicacion')->nullable(); });
        DB::table('atenciones')->insert([
            ['id_atencion' => 1, 'id_paciente' => 1, 'estado' => 'FINALIZADA'],
            ['id_atencion' => 2, 'id_paciente' => 1, 'estado' => 'FINALIZADA'],
            ['id_atencion' => 3, 'id_paciente' => 1, 'estado' => 'FINALIZADA'],
        ]);
        DB::table('atencion_veterinarias')->insert([['id_atencion' => 1], ['id_atencion' => 2], ['id_atencion' => 3]]);
        DB::table('participacion_atencions')->insert([
            ['id_atencion' => 1, 'id_profesional' => 1, 'rol_atencion' => 'PRINCIPAL'],
            ['id_atencion' => 2, 'id_profesional' => 2, 'rol_atencion' => 'PRINCIPAL'],
            ['id_atencion' => 3, 'id_profesional' => 1, 'rol_atencion' => 'PRINCIPAL'],
        ]);
        DB::table('procedimientos')->insert([
            ['id_procedimiento' => 1, 'id_atencion' => 1, 'fecha_hora' => '2026-10-10 09:00:00', 'descripcion' => 'Vacuna A'],
            ['id_procedimiento' => 2, 'id_atencion' => 2, 'fecha_hora' => '2026-10-11 09:00:00', 'descripcion' => 'Vacuna B'],
            ['id_procedimiento' => 3, 'id_atencion' => 3, 'fecha_hora' => '2026-11-01 09:00:00', 'descripcion' => 'Vacuna C'],
        ]);
        DB::table('vacunaciones')->insert([['id_procedimiento' => 1], ['id_procedimiento' => 2], ['id_procedimiento' => 3]]);
        $request = Request::create('/', 'GET', ['desde' => '2026-10-01', 'hasta' => '2026-10-31', 'profesional' => 1]);
        $controller = app(ReporteWebController::class);
        $pantalla = $controller->vacunaciones($request)->getData()['vacunaciones'];
        $this->assertSame([1], $pantalla->pluck('id_procedimiento')->all());
        $response = $controller->exportar($request, 'vacunaciones');
        ob_start(); $response->sendContent(); $csv = ob_get_clean();
        $this->assertStringContainsString('Vacuna A', $csv);
        $this->assertStringNotContainsString('Vacuna B', $csv);
        $this->assertStringNotContainsString('Vacuna C', $csv);
    }
}
