<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\Integraciones\Models\SolicitudCitaN8n;
use App\Modulos\Integraciones\Models\VerificacionN8n;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosProfesionales\Models\HorarioProfesional;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use App\Support\BaseDatosPruebas;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AgendaHorariosPostgresTest extends TestCase
{
    private const API = '/api/integraciones/n8n';

    private bool $transaccion = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'pgsql') {
            $this->markTestSkipped('Requiere el perfil PostgreSQL de pruebas con su esquema incremental aplicado.');
        }
        BaseDatosPruebas::verificar(DB::connection());
        DB::beginTransaction();
        $this->transaccion = true;
        config(['services.n8n.token' => 'token-local-de-pruebas', 'agenda.anticipacion_minutos' => 0]);
        $this->travelTo(Carbon::parse('2030-01-07 15:00:00', AgendaCitas::ZONA));
    }

    protected function tearDown(): void
    {
        if ($this->transaccion) {
            DB::rollBack();
            $this->travelBack();
        }
        parent::tearDown();
    }

    public function test_agenda_excluye_hora_actual_y_horarios_pasados_y_aplica_anticipacion_a_ambos_canales(): void
    {
        [$reserva, $mascota] = $this->escenario();
        $consulta = ['id_paciente' => $mascota->getKey(), 'servicios' => [$reserva['id_servicio']], 'fecha' => '2030-01-07'];
        $this->postJson(self::API.'/disponibilidad', $consulta)->assertOk()
            ->assertJsonPath('profesionales.0.slots.0.hora', '15:15')
            ->assertJsonPath('profesionales.0.slots.0.texto_visible', '3:15 PM – 4:00 PM')
            ->assertJsonPath('profesionales.0.slots.9.hora', '17:30')
            ->assertJsonMissingPath('profesionales.0.slots.10');
        $slots = collect($this->postJson(self::API.'/disponibilidad', array_replace($consulta, ['fecha' => '2030-01-08']))
            ->assertOk()->json('profesionales.0.slots'))->keyBy('hora');
        $this->assertSame('12:00 AM – 12:45 AM', $slots['00:00']['texto_visible']);
        $this->assertSame('8:00 AM – 8:45 AM', $slots['08:00']['texto_visible']);
        $this->assertSame('12:00 PM – 12:45 PM', $slots['12:00']['texto_visible']);
        $this->assertSame('2:30 PM – 3:15 PM', $slots['14:30']['texto_visible']);

        config(['agenda.anticipacion_minutos' => 30]);
        $this->postJson(self::API.'/disponibilidad', $consulta)->assertOk()
            ->assertJsonPath('profesionales.0.slots.0.hora', '15:30');
        $this->postJson(self::API.'/citas', array_replace($reserva, ['inicio' => '2030-01-07 15:15']))
            ->assertUnprocessable()->assertJsonPath('errors.fecha_hora.0', 'El horario requiere al menos 30 minutos de anticipación. Selecciona un nuevo horario.');
        $this->actuarComoRecepcion();
        $this->getJson(route('citas.disponibilidad', $consulta))->assertOk()
            ->assertJsonPath('profesionales.0.slots.0.hora', '15:30');
        $this->travelTo(now()->setTime(18, 30));
        $this->getJson(route('citas.disponibilidad', $consulta))->assertOk()
            ->assertJsonPath('total_disponibles', 0);
    }

    public function test_rechaza_horarios_vencidos_y_conserva_la_solicitud_y_la_cita_original(): void
    {
        [$reserva, $mascota, $servicio] = $this->escenario();
        $this->postJson(self::API.'/citas', array_replace($reserva, ['inicio' => '2030-01-07 08:00']))
            ->assertUnprocessable()->assertJsonPath('errors.fecha_hora.0', AgendaCitas::HORARIO_VENCIDO);
        $id = $this->postJson(self::API.'/citas', $reserva)->assertAccepted()->json('id_solicitud');
        $this->travelTo(now()->setTime(15, 31));
        $this->postJson(self::API.'/citas', array_replace($reserva, ['clave' => 'otro-evento']))
            ->assertUnprocessable()->assertJsonPath('errors.fecha_hora.0', AgendaCitas::HORARIO_VENCIDO);
        $servicio->forceFill(['modalidad_reserva_n8n' => 'AUTOMATICA'])->save();
        $this->postJson(self::API.'/citas', array_replace($reserva, ['clave' => 'automatico-vencido']))
            ->assertUnprocessable()->assertJsonPath('errors.fecha_hora.0', AgendaCitas::HORARIO_VENCIDO);
        $cita = $this->postJson(self::API.'/citas', array_replace($reserva, ['inicio' => '2030-01-07 16:30', 'clave' => 'automatico-futuro']))
            ->assertOk()->assertJsonPath('estado', 'CONFIRMADA')->assertJsonPath('fin', '2030-01-07 17:15:00')->json('id_cita');
        $this->postJson(self::API."/citas/{$cita}/reprogramar", array_replace($reserva, ['clave' => 'reprogramar-vencido']))
            ->assertUnprocessable()->assertJsonPath('errors.fecha_hora.0', AgendaCitas::HORARIO_VENCIDO);

        $this->actuarComoRecepcion();
        $url = route('citas.solicitudes-n8n');
        $this->from($url)->post(route('citas.solicitudes-n8n.aprobar', $id))
            ->assertRedirect($url)->assertSessionHasErrors(['solicitud' => AgendaCitas::HORARIO_VENCIDO.' Coordina otro horario con el propietario.']);
        $this->get($url)->assertOk()->assertSee(AgendaCitas::HORARIO_VENCIDO)->assertSee('Horario vencido.')->assertSee($mascota->nombre);
        $this->assertDatabaseHas('n8n_solicitudes_cita', ['id_solicitud' => $id, 'estado' => 'PENDIENTE', 'id_cita' => null]);

        $formulario = ['id_profesional' => $reserva['id_profesional'], 'fecha' => '2030-01-07', 'hora' => '15:30'];
        $agenda = route('citas.index');
        $this->from($agenda)->post(route('citas.store'), $formulario + [
            'id_paciente' => $mascota->getKey(), 'id_servicio' => [$servicio->getKey()],
        ])->assertRedirect($agenda)->assertSessionHasErrors(['fecha_hora' => AgendaCitas::HORARIO_VENCIDO]);
        $this->from($agenda)->post(route('citas.reprogramar', $cita), $formulario)
            ->assertRedirect($agenda)->assertSessionHasErrors(['fecha_hora' => AgendaCitas::HORARIO_VENCIDO]);
        $this->assertSame('16:30', Cita::findOrFail($cita)->fecha_hora_inicio->format('H:i'));
        $this->assertSame(1, Cita::where('id_paciente', $mascota->getKey())->count());
    }

    public function test_recepcion_rechaza_un_turno_ocupado_y_puede_confirmar_un_turno_futuro_libre(): void
    {
        [$reserva, $mascota] = $this->escenario();
        $primera = $this->postJson(self::API.'/citas', $reserva)->assertAccepted()->json('id_solicitud');
        $segunda = $this->postJson(self::API.'/citas', array_replace($reserva, ['clave' => 'segunda']))
            ->assertAccepted()->json('id_solicitud');
        $this->actuarComoRecepcion();
        $url = route('citas.solicitudes-n8n');
        $this->from($url)->post(route('citas.solicitudes-n8n.aprobar', $primera))
            ->assertRedirect($url)->assertSessionHas('success', 'Cita confirmada.');
        $this->from($url)->post(route('citas.solicitudes-n8n.aprobar', $segunda))
            ->assertRedirect($url)->assertSessionHasErrors('solicitud');
        $this->assertSame('PENDIENTE', SolicitudCitaN8n::findOrFail($segunda)->estado);
        $this->assertSame(1, Cita::where('id_paciente', $mascota->getKey())->count());
    }

    public function test_avisa_la_aprobacion_sin_sesion_y_reintenta_solo_la_entrega(): void
    {
        $canal = 'telegram:'.random_int(9000010000000, 9000090000000);
        config([
            'mail.default' => 'log',
            'services.n8n.recordatorios_activos' => false,
            'services.n8n.eventos_cita_activos' => true,
            'services.n8n.eventos_cita_canal' => $canal,
        ]);
        [$reserva] = $this->escenario($canal);
        $this->putJson(self::API.'/eventos-cita/preferencia', ['activo' => true])->assertOk();
        $id = $this->postJson(self::API.'/citas', $reserva)->assertAccepted()->json('id_solicitud');
        $this->postJson(self::API.'/sesion/cerrar')->assertOk();
        $this->actuarComoRecepcion();
        $url = route('citas.solicitudes-n8n');
        for ($intento = 0; $intento < 2; $intento++) {
            $this->from($url)->post(route('citas.solicitudes-n8n.aprobar', $id))->assertRedirect($url)
                ->assertSessionHas('success', 'Cita confirmada.');
        }
        $this->postJson(self::API.'/recordatorios/entregas/reclamar')->assertOk()->assertExactJson(['entregas' => []]);

        $reclamar = self::API.'/eventos-cita/entregas/reclamar';
        $entregas = $this->postJson($reclamar)->assertOk()->assertJsonCount(2, 'entregas')
            ->assertJsonPath('entregas.1.chat_id', substr($canal, 9))->json('entregas');
        $confirmacion = $entregas[1];
        $this->assertStringContainsString('07/01/2030 3:30 PM', $confirmacion['texto']);
        $resultado = self::API.'/eventos-cita/entregas/'.$confirmacion['id_entrega'].'/resultado';
        $this->postJson($resultado, ['reclamo' => $confirmacion['reclamo'], 'resultado' => 'REINTENTAR'])->assertOk();
        $this->postJson($reclamar)->assertOk()->assertExactJson(['entregas' => []]);
        $this->assertSame('CONFIRMADA', SolicitudCitaN8n::findOrFail($id)->cita->estado);

        $this->travel(2)->minutes();
        $reintento = $this->postJson($reclamar)->assertOk()->assertJsonCount(1, 'entregas')
            ->assertJsonPath('entregas.0.id_entrega', $confirmacion['id_entrega'])->json('entregas.0');
        $this->assertNotSame($confirmacion['reclamo'], $reintento['reclamo']);
        $this->postJson($resultado, ['reclamo' => $reintento['reclamo'], 'resultado' => 'ENVIADO'])->assertOk();
        $this->postJson($reclamar)->assertOk()->assertExactJson(['entregas' => []]);
    }

    public function test_detalle_de_cita_y_cancelacion_conservan_la_cita(): void
    {
        [$reserva, $mascota, $servicio] = $this->escenario();
        $servicio->forceFill(['modalidad_reserva_n8n' => 'AUTOMATICA'])->save();
        $cita = $this->postJson(self::API.'/citas', $reserva)->assertOk()->json('id_cita');
        $ruta = self::API.'/citas/'.$cita;
        $this->getJson($ruta)->assertOk()->assertJsonPath('mascota', $mascota->nombre)
            ->assertJsonPath('duracion_minutos', 45)->assertJsonPath('servicios.0.area', 'VETERINARIA')
            ->assertJsonPath('id_servicio_reprogramable', $servicio->getKey())->assertJsonPath('puede_cancelar', true);
        $this->postJson($ruta.'/reprogramar', array_replace($reserva, [
            'inicio' => '2030-01-07 16:00', 'clave' => 'reprogramacion-detalle',
        ]))->assertOk()->assertJsonPath('id_cita', $cita);
        $this->postJson($ruta.'/cancelar', [])->assertUnprocessable();
        $this->postJson($ruta.'/cancelar', ['motivo' => 'Cambio de planes'])->assertOk()->assertJsonPath('estado', 'CANCELADA');
        $this->getJson($ruta)->assertOk()->assertJsonPath('estado', 'CANCELADA')->assertJsonPath('puede_cancelar', false);
        [$otra] = $this->escenario();
        $this->getJson($ruta)->assertNotFound();
    }

    public function test_mis_citas_lista_solo_citas_vigentes_y_solicitudes_sin_resolver(): void
    {
        [$reserva, $mascota, $servicio] = $this->escenario();
        $crear = function (string $estado, string $inicio, string $fin) use ($reserva, $mascota, $servicio): Cita {
            $cita = Cita::factory()->create([
                'id_paciente' => $mascota->getKey(), 'id_profesional' => $reserva['id_profesional'],
                'fecha_hora_inicio' => $inicio, 'fecha_hora_fin' => $fin, 'estado' => $estado,
            ]);
            $cita->servicios()->attach($servicio, ['costo_estimado' => '50.00']);

            return $cita;
        };

        $posterior = $crear('CONFIRMADA', '2030-01-08 10:00:00', '2030-01-08 10:45:00');
        $primera = $crear('PROGRAMADA', '2030-01-07 17:00:00', '2030-01-07 17:45:00');
        $enCurso = $crear('EN_ATENCION', '2030-01-07 14:00:00', '2030-01-07 14:45:00');
        $vigente = $crear('PENDIENTE', '2030-01-07 14:45:00', '2030-01-07 15:30:00');
        $historicas = collect(['CANCELADA', 'COMPLETADA', 'ATENDIDA', 'FINALIZADA', 'INASISTENCIA', 'NO_ASISTIO'])
            ->map(fn ($estado, $indice) => $crear($estado, '2030-01-'.(10 + $indice).' 10:00:00', '2030-01-'.(10 + $indice).' 10:45:00'));
        $vencida = $crear('CONFIRMADA', '2030-01-06 16:00:00', '2030-01-06 16:45:00');
        $visitaCerrada = $crear('CONFIRMADA', '2030-01-09 16:00:00', '2030-01-09 16:45:00');
        ServicioDomicilio::factory()->create(['id_cita' => $visitaCerrada->getKey(), 'estado' => 'COMPLETADO']);


        $solicitud = fn (string $estado, string $inicio, string $clave) => SolicitudCitaN8n::create([
            'id_propietario' => $mascota->id_propietario, 'id_paciente' => $mascota->getKey(),
            'id_servicio' => $servicio->getKey(), 'id_profesional' => $reserva['id_profesional'],
            'inicio' => $inicio, 'estado' => $estado, 'clave' => $clave,
        ]);
        $pendienteProxima = $solicitud('PENDIENTE', '2030-01-08 11:00:00', 'pendiente-proxima');
        $pendienteAnterior = $solicitud('PENDIENTE', '2030-01-06 11:00:00', 'pendiente-sin-resolver');
        $solicitud('RECHAZADA', '2030-01-08 12:00:00', 'rechazada');
        $solicitud('CANCELADA', '2030-01-08 13:00:00', 'retirada');

        $datos = $this->getJson(self::API.'/citas')->assertOk()->json();
        $this->assertSame(
            [$enCurso->getKey(), $vigente->getKey(), $primera->getKey(), $posterior->getKey()],
            array_column($datos['citas'], 'id_cita')
        );
        $this->assertSame(
            [$pendienteAnterior->getKey(), $pendienteProxima->getKey()],
            array_column($datos['solicitudes'], 'id_solicitud')
        );
        foreach ($historicas->push($vencida, $vigente, $enCurso, $visitaCerrada) as $cita) {
            $this->getJson(self::API.'/citas/'.$cita->getKey())->assertOk()
                ->assertJsonPath('puede_cancelar', false)->assertJsonPath('id_servicio_reprogramable', null);
        }
        $servicio->forceFill(['modalidad_reserva_n8n' => 'PRESENCIAL'])->save();
        $this->getJson(self::API.'/citas/'.$posterior->getKey())->assertOk()
            ->assertJsonPath('puede_cancelar', true)->assertJsonPath('id_servicio_reprogramable', null);

        $this->assertSame(12, Cita::where('id_paciente', $mascota->getKey())->count());
        $this->escenario();
        $this->getJson(self::API.'/citas')->assertOk()->assertExactJson(['citas' => [], 'solicitudes' => []]);
    }

    public function test_visita_coordina_areas_y_conserva_libre_la_sesion_pendiente(): void
    {
        [$reserva, $mascota, $clinica] = $this->escenario();
        $especie = \App\Modulos\ClientesMascotas\Models\Especie::firstOrCreate(['nombre' => 'Perro']);
        $mascota->raza->update(['id_especie' => $especie->getKey()]);
        $mascota->refresh();
        TiempoEstimado::where('id_servicio', $clinica->getKey())->update(['id_especie' => $especie->getKey()]);
        $estetica = Servicio::factory()->create(['categoria' => 'ESTETICA', 'modalidad_reserva_n8n' => 'AUTOMATICA']);
        $prof = Profesional::factory()->create(['estado' => 'ACTIVO']);
        $prof->servicios()->attach($estetica);
        HorarioProfesional::factory()->create([
            'id_profesional' => $prof->getKey(), 'dia_semana' => 1, 'hora_inicio' => '15:00:00', 'hora_fin' => '17:00:00',
        ]);
        TiempoEstimado::factory()->create([
            'id_especie' => $mascota->id_especie, 'id_servicio' => $estetica->getKey(),
            'peso_min' => null, 'peso_max' => null, 'duracion_minutos' => 25,
        ]);
        $planificador = app(\App\Modulos\AgendaAtencion\Services\ProgramarVisita::class);
        $plan = $planificador->planificar($mascota, [$estetica->getKey(), $clinica->getKey()],
            Carbon::parse('2030-01-07 15:30', AgendaCitas::ZONA));
        $this->assertSame([], $plan['faltantes']);
        $this->assertSame(['ESTETICA', 'VETERINARIA'], array_column($plan['sesiones'], 'area'));
        $this->assertSame('2030-01-07 15:55', $plan['sesiones'][1]['inicio']);
        $this->assertSame(['CONFIRMADA', 'PENDIENTE'], $planificador->confirmar($mascota, $plan));
        $this->assertSame(['CONFIRMADA', 'PENDIENTE'], $planificador->confirmar($mascota, $plan));
        $this->assertSame(1, Cita::where('id_paciente', $mascota->getKey())->count());
        $this->assertSame(1, SolicitudCitaN8n::where('id_paciente', $mascota->getKey())->where('estado', 'PENDIENTE')->count());

        $this->postJson(self::API.'/citas', array_replace($reserva, ['inicio' => '2030-01-07 15:35']))
            ->assertUnprocessable()->assertJsonValidationErrors('fecha_hora');

        $this->actuarComoRecepcion();
        $this->get(route('citas.visita'))->assertOk()->assertSee('Añadir servicios');
        $this->post(route('citas.visita.plan'), [
            'mascota' => $mascota->getKey(), 'primero' => $estetica->getKey(),
            'otros' => [$clinica->getKey()], 'inicio' => '2030-01-07T15:30',
        ])->assertOk()->assertSee('Horario alternativo')->assertSee('Confirmar horarios propuestos');
    }

    public function test_suscripcion_muestra_saldo_y_aisla_al_propietario(): void
    {
        [, $mascota] = $this->escenario();
        $suscripcion = \App\Modulos\ServiciosEspeciales\Models\Suscripcion::factory()->create([
            'id_paciente' => $mascota->getKey(), 'fecha_inicio' => '2030-01-01', 'fecha_fin' => '2030-02-01', 'estado' => 'ACTIVA',
        ]);
        $ruta = self::API.'/suscripciones/'.$suscripcion->getKey();
        $this->getJson($ruta)->assertOk()->assertJsonPath('paciente.nombre', $mascota->nombre)
            ->assertJsonPath('restantes', 1)->assertJsonPath('recuperables', null);
        $suscripcion->update(['estado' => 'VENCIDA']);
        $this->getJson($ruta)->assertOk()->assertJsonPath('restantes', 0);
        $this->escenario();
        $this->getJson($ruta)->assertNotFound();
    }

    public function test_saldo_contractual_distingue_sesiones_perdidas_recuperables_y_programadas(): void
    {
        [$reserva, $mascota, $servicio] = $this->escenario();
        $schema = \Illuminate\Support\Facades\Schema::getFacadeRoot();
        if (! $schema->hasTable('sesiones_suscripcion')) {
            $schema->create('sesiones_suscripcion', function (\Illuminate\Database\Schema\Blueprint $tabla): void {
                $tabla->id('id_sesion');
                foreach (['id_suscripcion', 'id_servicio', 'id_cita', 'id_profesional_propuesto', 'numero_sesion'] as $campo) {
                    $tabla->unsignedBigInteger($campo)->nullable();
                }
                $tabla->timestamp('fecha_programada_original');
                $tabla->date('fecha_limite');
                $tabla->string('estado');
                $tabla->string('responsabilidad')->nullable();
            });
        }
        $suscripcion = \App\Modulos\ServiciosEspeciales\Models\Suscripcion::factory()->create([
            'id_paciente' => $mascota->getKey(), 'estado' => 'ACTIVA',
        ]);
        $suscripcion->forceFill(['arquitectura_imp01' => true, 'renovacion_automatica' => true]);
        foreach (['REALIZADA', 'PERDIDA', 'PENDIENTE_REPROGRAMACION', 'PROGRAMADA', 'PENDIENTE_REPROGRAMACION'] as $i => $estado) {
            DB::table('sesiones_suscripcion')->insert([
                'id_suscripcion' => $suscripcion->getKey(), 'id_servicio' => $servicio->getKey(),
                'numero_sesion' => $i + 1, 'estado' => $estado, 'id_profesional_propuesto' => $reserva['id_profesional'],
                'fecha_programada_original' => '2030-01-08 08:00:00', 'fecha_limite' => $i === 4 ? '2030-01-06' : '2030-01-09',
            ]);
        }
        $detalle = app(\App\Modulos\ServiciosEspeciales\Services\ConsumoSuscripcion::class)->detalle($suscripcion);
        $this->assertSame(5, $detalle['contratadas']);
        $this->assertSame(1, $detalle['utilizadas']);
        $this->assertSame(2, $detalle['restantes']);
        $this->assertSame(1, $detalle['programadas']);
        $this->assertSame(1, $detalle['recuperables']);
        $this->assertSame(1, $detalle['disponibles']);
        $this->assertSame('2030-01-08 08:00:00', $detalle['proxima']['inicio']);
        $this->assertTrue($detalle['renovacion']);
    }

    private function escenario(string $canal = 'telegram:9000000000002'): array
    {
        $mascota = Paciente::factory()->create();
        $servicio = Servicio::factory()->create(['categoria' => 'VETERINARIA', 'modalidad_reserva_n8n' => 'APROBACION']);
        TiempoEstimado::factory()->create([
            'id_especie' => $mascota->raza->id_especie, 'id_servicio' => $servicio->getKey(),
            'peso_min' => null, 'peso_max' => null, 'duracion_minutos' => 45,
        ]);
        $profesional = Profesional::factory()->create(['estado' => 'ACTIVO']);
        $profesional->servicios()->attach($servicio);
        foreach ([1 => '08:00:00', 2 => '00:00:00'] as $dia => $inicio) {
            HorarioProfesional::factory()->create([
                'id_profesional' => $profesional->getKey(), 'dia_semana' => $dia,
                'hora_inicio' => $inicio, 'hora_fin' => '18:15:00', 'estado' => 'ACTIVO',
            ]);
        }
        $token = bin2hex(random_bytes(32));
        VerificacionN8n::create([
            'id_propietario' => $mascota->id_propietario, 'canal_id' => $canal, 'codigo_hash' => str_repeat('0', 64),
            'expira_en' => now(), 'verificado_en' => now(), 'sesion_hash' => hash('sha256', $token), 'sesion_expira_en' => now()->addHours(6),
        ]);
        $this->withToken('token-local-de-pruebas')->withHeaders(['X-Petdiatria-Canal' => $canal, 'X-Petdiatria-Sesion' => $token]);

        return [[
            'id_paciente' => $mascota->getKey(), 'id_servicio' => $servicio->getKey(),
            'id_profesional' => $profesional->getKey(), 'inicio' => '2030-01-07 15:30', 'clave' => 'prueba-horarios',
        ], $mascota, $servicio];
    }

    private function actuarComoRecepcion(): void
    {
        $usuario = Usuario::factory()->create();
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => 'SUPER_ADMIN'], ['estado' => 'ACTIVO']));
        $this->actingAs($usuario);
    }
}
