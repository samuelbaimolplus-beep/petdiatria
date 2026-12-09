<?php

namespace Tests\Feature;

use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\CancelarCita;
use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AgendaCorreccionesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('profesionales', fn (Blueprint $t) => $t->integer('id_persona')->primary());
        Schema::create('horario_profesionales', function (Blueprint $t) { $t->id('id_horario'); $t->integer('id_profesional'); $t->integer('dia_semana'); $t->string('hora_inicio'); $t->string('hora_fin'); $t->string('estado')->nullable(); });
        Schema::create('citas', function (Blueprint $t) { $t->id('id_cita'); $t->integer('id_profesional')->nullable(); $t->dateTime('fecha_hora_inicio'); $t->dateTime('fecha_hora_fin'); $t->string('estado'); $t->string('motivo_cancelacion')->nullable(); });
        Schema::create('servicio_domicilios', function (Blueprint $t) { $t->id('id_servicio_domicilio'); $t->integer('id_cita'); $t->string('estado'); });
        Schema::create('bloqueo_agendas', function (Blueprint $t) { $t->id('id_bloqueo'); $t->integer('id_profesional'); $t->dateTime('fecha_hora_inicio'); $t->dateTime('fecha_hora_fin'); });
        DB::table('profesionales')->insert(['id_persona' => 1]);
        DB::table('horario_profesionales')->insert(['id_profesional' => 1, 'dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '18:00', 'estado' => 'ACTIVO']);
    }

    public function test_valida_turnos_intervalos_bloqueos_y_cancelacion(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 09:00', AgendaCitas::ZONA));
        $agenda = app(AgendaCitas::class);
        $profesional = Profesional::findOrFail(1);
        $inicio = Carbon::parse('2026-11-02 10:00');
        $fin = $inicio->copy()->addMinutes(45);
        $cita = $agenda->reservar(1, $inicio, $fin, null, fn () => Cita::create(['id_profesional' => 1, 'fecha_hora_inicio' => $inicio, 'fecha_hora_fin' => $fin, 'estado' => 'CONFIRMADA']));
        $this->assertFalse($agenda->disponible($profesional, $inicio, $fin));
        $this->assertTrue($agenda->disponible($profesional, $inicio, $fin, $cita->id_cita));
        $this->assertTrue($agenda->disponible($profesional, $fin, $fin->copy()->addMinutes(15)));
        $this->assertFalse($agenda->disponible($profesional, Carbon::parse('2026-11-02 17:45'), Carbon::parse('2026-11-02 18:15')));
        DB::table('bloqueo_agendas')->insert(['id_profesional' => 1, 'fecha_hora_inicio' => '2026-11-02 11:00', 'fecha_hora_fin' => '2026-11-02 11:30']);
        $this->assertFalse($agenda->disponible($profesional, Carbon::parse('2026-11-02 11:15'), Carbon::parse('2026-11-02 11:45')));
        DB::table('servicio_domicilios')->insert(['id_cita' => $cita->id_cita, 'estado' => 'PENDIENTE']);
        $cancelar = app(CancelarCita::class);
        $this->assertTrue($cancelar->ejecutar($cita, 'Motivo original'));
        $this->assertFalse($cancelar->ejecutar($cita, 'Otro motivo'));
        $this->assertSame('Motivo original', $cita->motivo_cancelacion);
        $this->assertTrue($agenda->disponible($profesional, $inicio, $fin));
        $this->assertDatabaseHas('citas', ['id_cita' => $cita->id_cita, 'estado' => 'CANCELADA']);
        $this->assertDatabaseHas('servicio_domicilios', ['id_cita' => $cita->id_cita, 'estado' => 'CANCELADO']);
    }

    public function test_reconoce_inasistencias_historicas_y_cita_que_cruza_medianoche(): void
    {
        DB::table('horario_profesionales')->insert(['id_profesional' => 1, 'dia_semana' => 7, 'hora_inicio' => '22:00', 'hora_fin' => '02:00', 'estado' => 'ACTIVO']);
        DB::table('citas')->insert(['id_profesional' => 1, 'fecha_hora_inicio' => '2026-11-01 23:45', 'fecha_hora_fin' => '2026-11-02 00:15', 'estado' => 'CONFIRMADA']);
        $agenda = app(AgendaCitas::class);
        $p = Profesional::findOrFail(1);
        $a = Carbon::parse('2026-11-02 00:00');
        $b = Carbon::parse('2026-11-02 00:30');
        $this->assertFalse($agenda->disponible($p, $a, $b));
        DB::table('citas')->update(['estado' => 'NO_ASISTIO']);
        $this->assertTrue($agenda->disponible($p, $a, $b));
        DB::table('citas')->update(['estado' => 'INASISTENCIA']);
        $this->assertTrue($agenda->disponible($p, $a, $b));
    }

    public function test_suma_duraciones_aplica_raza_y_rechaza_falta_de_configuracion(): void
    {
        Schema::create('especies', fn (Blueprint $t) => $t->id('id_especie'));
        Schema::create('servicios', function (Blueprint $t): void {
            $t->id('id_servicio');
            $t->string('categoria');
        });
        DB::table('especies')->insert(['id_especie' => 2]);
        DB::table('servicios')->insert([
            ['id_servicio' => 1, 'categoria' => 'VETERINARIA'],
            ['id_servicio' => 2, 'categoria' => 'VETERINARIA'],
        ]);
        Schema::create('razas', function (Blueprint $t) { $t->id('id_raza'); $t->integer('id_especie'); });
        Schema::create('pacientes', function (Blueprint $t) { $t->id('id_paciente'); $t->integer('id_raza'); });
        Schema::create('atenciones', function (Blueprint $t) { $t->id('id_atencion'); $t->integer('id_paciente'); });
        Schema::create('registro_signos_vitales', function (Blueprint $t) { $t->id('id_registro_signos'); $t->integer('id_atencion'); $t->dateTime('fecha_hora')->nullable(); $t->decimal('peso')->nullable(); });
        Schema::create('tiempos_estimados', function (Blueprint $t) { $t->id('id_tiempo_estimado'); $t->integer('id_servicio'); $t->integer('id_especie'); $t->decimal('peso_min')->nullable(); $t->decimal('peso_max')->nullable(); $t->integer('duracion_minutos')->nullable(); });
        Schema::create('ajustes_tiempo_razas', function (Blueprint $t) { $t->id('id_ajuste'); $t->integer('id_tiempo_estimado'); $t->integer('id_raza'); $t->integer('duracion_minutos')->nullable(); });
        DB::table('razas')->insert(['id_raza' => 1, 'id_especie' => 2]);
        DB::table('pacientes')->insert(['id_paciente' => 1, 'id_raza' => 1]);
        DB::table('tiempos_estimados')->insert([
            ['id_tiempo_estimado' => 1, 'id_servicio' => 1, 'id_especie' => 2, 'peso_min' => null, 'peso_max' => null, 'duracion_minutos' => 30],
            ['id_tiempo_estimado' => 2, 'id_servicio' => 2, 'id_especie' => 2, 'peso_min' => null, 'peso_max' => null, 'duracion_minutos' => 20],
        ]);
        DB::table('ajustes_tiempo_razas')->insert(['id_tiempo_estimado' => 1, 'id_raza' => 1, 'duracion_minutos' => 45]);
        $calculadas = app(DuracionCita::class)->calcular(1, [1, 2]);
        $this->assertSame([1 => 45, 2 => 20], $calculadas);
        $this->assertSame(65, array_sum($calculadas));
        $this->assertSame('10:45', Carbon::parse('2026-11-02 10:00')->addMinutes($calculadas[1])->format('H:i'));

        DB::table('tiempos_estimados')->insert([
            'id_servicio' => 1, 'id_especie' => 2, 'peso_min' => 5,
            'peso_max' => 10, 'duracion_minutos' => 60,
        ]);
        DB::table('atenciones')->insert(['id_atencion' => 1, 'id_paciente' => 1]);
        $this->assertSame([1 => 45], app(DuracionCita::class)->calcular(1, [1]));
        DB::table('registro_signos_vitales')->insert(['id_atencion' => 1, 'peso' => 7]);
        $this->assertSame([1 => 60], app(DuracionCita::class)->calcular(1, [1]));
        DB::table('registro_signos_vitales')->update(['peso' => 12]);
        $this->assertSame([1 => 45], app(DuracionCita::class)->calcular(1, [1]));

        $this->expectException(ValidationException::class);
        app(DuracionCita::class)->calcular(1, [3]);
    }
}
