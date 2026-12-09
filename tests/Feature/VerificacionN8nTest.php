<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\Integraciones\Models\VerificacionN8n;
use App\Modulos\Integraciones\Services\ReservarCitaN8n;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosProfesionales\Models\HorarioProfesional;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class VerificacionN8nTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/integraciones/n8n';

    private const CANAL = 'telegram:1568110530';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.n8n.token' => 'token-de-prueba',
            'services.n8n.otp_recipient_restriction_enabled' => false,
        ]);
    }

    public function test_exige_el_bearer_anterior_a_cualquier_operacion(): void
    {
        $this->getJson(self::API.'/ping')->assertUnauthorized();
        $this->withToken('incorrecto')->getJson(self::API.'/servicios')->assertUnauthorized();
        $this->withToken('incorrecto')->postJson(self::API.'/verificacion/solicitar')->assertUnauthorized();
        $this->withToken('token-de-prueba')->getJson(self::API.'/ping')->assertOk();
        $this->withToken('token-de-prueba')->getJson(self::API.'/mascotas')->assertUnauthorized();
    }

    public function test_admite_telegram_y_whatsapp_y_rechaza_canales_no_canonicos(): void
    {
        $datos = $this->datos($this->propietario());
        $this->withToken('token-de-prueba');
        $this->postJson(self::API.'/verificacion/solicitar', $datos)->assertAccepted();
        $this->postJson(self::API.'/verificacion/solicitar', array_replace($datos, [
            'canal_id' => 'whatsapp:59170000001',
        ]))->assertAccepted();

        foreach (['telegram:-1568110530', 'telegram:01568110530', 'whatsapp:+59170000001', 'otro:1568110530'] as $canal) {
            $this->postJson(self::API.'/verificacion/solicitar', array_replace($datos, ['canal_id' => $canal]))
                ->assertUnprocessable()->assertJsonValidationErrors('canal_id');
        }

        $this->assertDatabaseHas('n8n_verificaciones', ['canal_id' => self::CANAL]);
    }

    public function test_consulta_servicios_activos_y_precios(): void
    {
        $activo = Servicio::factory()->create(['estado' => 'ACTIVO', 'precio_base' => 45.50]);
        Servicio::factory()->create(['estado' => 'INACTIVO']);

        $respuesta = $this->withToken('token-de-prueba')->getJson(self::API.'/servicios')
            ->assertOk()->assertJsonCount(1, 'servicios')
            ->assertJsonPath('servicios.0.id_servicio', $activo->getKey());

        $this->assertSame(45.50, (float) $respuesta->json('servicios.0.precio_base'));
    }

    public function test_solicitud_es_generica_y_el_reenvio_respeta_la_espera(): void
    {
        $propietario = $this->propietario();
        $datos = $this->datos($propietario);
        $this->withToken('token-de-prueba');

        $conocido = $this->postJson(self::API.'/verificacion/solicitar', $datos)->assertAccepted();
        $desconocido = $this->postJson(self::API.'/verificacion/solicitar', array_replace($datos, [
            'documento' => 'no-registrado',
            'canal_id' => 'telegram:1568110531',
        ]))->assertAccepted();

        $this->assertSame($conocido->json(), $desconocido->json());
        $this->assertCount(1, $this->correos());
        $enviado = $this->correos()->sole()->getOriginalMessage();
        $this->assertSame($propietario->persona->email, $enviado->getTo()[0]->getAddress());
        $this->assertStringNotContainsString($this->codigo(), $conocido->getContent());
        $this->assertNotSame($this->codigo(), VerificacionN8n::sole()->codigo_hash);

        $this->postJson(self::API.'/verificacion/solicitar', $datos)->assertAccepted();
        $this->postJson(self::API.'/verificacion/solicitar', array_replace($datos, ['canal_id' => 'telegram:1568110531']))->assertAccepted();
        $this->assertCount(1, $this->correos());

        $this->travel(61)->seconds();
        $this->postJson(self::API.'/verificacion/solicitar', $datos)->assertAccepted();
        $this->assertCount(2, $this->correos());
    }

    public function test_limita_las_solicitudes_acumuladas_del_mismo_documento_a_traves_de_canales(): void
    {
        $propietario = $this->propietario();
        $this->withToken('token-de-prueba');

        foreach (range(1, 6) as $numero) {
            $this->postJson(self::API.'/verificacion/solicitar', array_replace($this->datos($propietario), [
                'canal_id' => 'whatsapp:'.$numero,
            ]))->assertAccepted();
            $this->travel(61)->seconds();
        }

        $this->assertCount(5, $this->correos());
        $this->assertDatabaseCount('n8n_verificaciones', 5);
    }

    public function test_bloquea_el_codigo_despues_de_tres_intentos(): void
    {
        $datos = $this->solicitar();
        $incorrecto = $this->codigo() === '000000' ? '000001' : '000000';

        foreach (range(1, 3) as $intento) {
            $this->postJson(self::API.'/verificacion/confirmar', $datos + ['codigo' => $incorrecto])->assertUnauthorized();
            $this->assertSame($intento, VerificacionN8n::sole()->intentos);
        }

        $this->postJson(self::API.'/verificacion/confirmar', $datos + ['codigo' => $this->codigo()])->assertUnauthorized();
        $this->assertNull(VerificacionN8n::sole()->sesion_hash);
    }

    public function test_rechaza_un_codigo_expirado(): void
    {
        $datos = $this->solicitar();
        $this->travel(5)->minutes();

        $this->postJson(self::API.'/verificacion/confirmar', $datos + ['codigo' => $this->codigo()])->assertUnauthorized();
    }

    public function test_sesion_es_de_un_solo_canal_y_solo_expone_mascotas_del_propietario(): void
    {
        $propietario = $this->propietario();
        $propia = Paciente::factory()->create(['id_propietario' => $propietario->getKey()]);
        $ajena = Paciente::factory()->create();
        $datos = $this->solicitar($propietario) + ['codigo' => $this->codigo()];

        $token = $this->postJson(self::API.'/verificacion/confirmar', $datos)
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('token_sesion');
        $this->assertSame(hash('sha256', $token), VerificacionN8n::sole()->sesion_hash);
        $this->postJson(self::API.'/verificacion/confirmar', $datos)->assertUnauthorized();

        $this->withHeaders(['X-Petdiatria-Sesion' => $token, 'X-Petdiatria-Canal' => 'whatsapp:1568110530'])
            ->getJson(self::API.'/mascotas')->assertUnauthorized();
        $this->withHeader('X-Petdiatria-Canal', self::CANAL)
            ->getJson(self::API.'/mascotas?id_propietario='.$ajena->id_propietario)->assertOk()
            ->assertJsonCount(1, 'mascotas')->assertJsonPath('mascotas.0.id_paciente', $propia->getKey());
        $this->getJson(self::API.'/mascotas/'.$ajena->getKey())->assertNotFound();
        $this->getJson(self::API.'/mascotas/'.$propia->getKey())->assertOk()
            ->assertJsonMissingPath('mascota.id_propietario');

        $this->travel(30)->minutes();
        $this->getJson(self::API.'/mascotas')->assertUnauthorized();
    }

    public function test_disponibilidad_respeta_el_turno_y_calcula_duracion_para_la_mascota(): void
    {
        $this->travelTo(now()->setDate(2030, 1, 7)->setTime(9, 10));
        $propietario = $this->propietario();
        $paciente = Paciente::factory()->create(['id_propietario' => $propietario->getKey()]);
        $ajeno = Paciente::factory()->create();
        $servicio = Servicio::factory()->create(['categoria' => 'VETERINARIA']);
        TiempoEstimado::factory()->create([
            'id_servicio' => $servicio->getKey(),
            'id_especie' => $paciente->raza->id_especie,
            'peso_min' => null,
            'peso_max' => null,
            'duracion_minutos' => 25,
        ]);
        $profesional = Profesional::factory()->create();
        $profesional->servicios()->attach($servicio);
        HorarioProfesional::factory()->create([
            'id_profesional' => $profesional->getKey(),
            'dia_semana' => now()->dayOfWeekIso,
            'hora_inicio' => '09:00:00',
            'hora_fin' => '10:00:00',
        ]);
        $incompatible = Profesional::factory()->create();
        HorarioProfesional::factory()->create([
            'id_profesional' => $incompatible->getKey(),
            'dia_semana' => now()->dayOfWeekIso,
            'hora_inicio' => '09:00:00',
            'hora_fin' => '10:00:00',
        ]);

        $datos = $this->solicitar($propietario) + ['codigo' => $this->codigo()];
        $token = $this->postJson(self::API.'/verificacion/confirmar', $datos)->assertOk()->json('token_sesion');
        $this->withHeaders(['X-Petdiatria-Sesion' => $token, 'X-Petdiatria-Canal' => self::CANAL]);
        $consulta = [
            'fecha' => now()->toDateString(),
            'servicios' => [$servicio->getKey()],
            'id_paciente' => $paciente->getKey(),
        ];

        $this->postJson(self::API.'/disponibilidad', $consulta)
            ->assertOk()
            ->assertJsonPath('duracion_minutos', 25)
            ->assertJsonCount(1, 'profesionales')
            ->assertJsonPath('profesionales.0.id_profesional', $profesional->getKey())
            ->assertJsonCount(2, 'profesionales.0.slots')
            ->assertJsonPath('profesionales.0.slots.0.hora', '09:15')
            ->assertJsonPath('profesionales.0.slots.0.hora_fin', '09:40');

        $this->postJson(self::API.'/disponibilidad', array_replace($consulta, ['id_paciente' => $ajeno->getKey()]))
            ->assertNotFound();
        $this->postJson(self::API.'/disponibilidad', $consulta + ['duracion_minutos' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors('duracion_minutos');
    }

    public function test_alta_crea_propietario_solo_despues_de_verificar_el_correo_y_los_mismos_datos(): void
    {
        $datos = [
            'canal_id' => self::CANAL,
            'documento' => 'CI-00123',
            'nombre' => 'Ana',
            'apellido1' => 'Prueba',
            'email' => 'alta@example.test',
        ];
        $this->withToken('token-de-prueba')->postJson(self::API.'/propietarios/alta/solicitar', $datos)->assertAccepted();
        $this->assertDatabaseMissing('personas', ['documento' => $datos['documento']]);
        $this->assertSame($datos['email'], $this->correos()->sole()->getOriginalMessage()->getTo()[0]->getAddress());

        $confirmacion = $datos + ['codigo' => $this->codigo()];
        $this->postJson(self::API.'/propietarios/alta/confirmar', array_replace($confirmacion, ['email' => 'otro@example.test']))
            ->assertUnauthorized();
        $this->postJson(self::API.'/propietarios/alta/confirmar', array_replace($confirmacion, ['canal_id' => 'whatsapp:1568110530']))
            ->assertUnauthorized();
        $this->postJson(self::API.'/propietarios/alta/confirmar', $confirmacion)->assertCreated();

        $persona = Persona::where('documento', $datos['documento'])->sole();
        $this->assertSame($datos['email'], $persona->email);
        $this->assertNotNull($persona->propietario->cuenta);
        $this->postJson(self::API.'/propietarios/alta/confirmar', $confirmacion)->assertUnauthorized();
    }

    public function test_alta_rechaza_el_enlace_de_correo_sin_generar_codigo_e_indica_el_campo(): void
    {
        $this->withToken('token-de-prueba')->postJson(self::API.'/propietarios/alta/solicitar', [
            'canal_id' => self::CANAL,
            'documento' => 'CI-00123',
            'nombre' => 'Ana',
            'apellido1' => 'Prueba',
            'email' => '[ana@example.test](mailto:ana@example.test)',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'email' => 'Escribe una dirección de correo válida, por ejemplo ana@example.com.',
        ]);

        $this->assertDatabaseCount('n8n_altas_propietario', 0);
        $this->assertDatabaseCount('n8n_limites_verificacion', 0);
        $this->assertCount(0, $this->correos());
    }

    public function test_alta_no_envia_codigo_para_un_documento_existente(): void
    {
        $propietario = $this->propietario();
        $datos = $this->datos($propietario) + [
            'nombre' => 'Ana',
            'apellido1' => 'Prueba',
            'email' => 'distinto@example.test',
        ];
        $this->withToken('token-de-prueba')->postJson(self::API.'/propietarios/alta/solicitar', $datos)->assertAccepted();
        $this->assertCount(0, $this->correos());
        $this->assertDatabaseCount('n8n_altas_propietario', 0);
        $this->assertSame('prueba@example.test', $propietario->persona->fresh()->email);
    }

    public function test_restriccion_de_verificacion_no_revela_propietarios_ni_emite_codigos_a_otros_correos(): void
    {
        config([
            'services.n8n.otp_recipient_restriction_enabled' => true,
            'services.n8n.otp_allowed_email' => 'demo@example.test',
        ]);
        $propietario = $this->propietario();
        $datos = $this->datos($propietario);
        $this->withToken('token-de-prueba');

        $existente = $this->postJson(self::API.'/verificacion/solicitar', $datos)->assertAccepted();
        $inexistente = $this->postJson(self::API.'/verificacion/solicitar', [
            'documento' => 'no-registrado',
            'canal_id' => 'telegram:1568110531',
        ])->assertAccepted();

        $this->assertSame($existente->json(), $inexistente->json());
        $this->assertDatabaseCount('n8n_verificaciones', 0);
        $this->assertCount(0, $this->correos());
        $this->assertSame('prueba@example.test', $propietario->persona->fresh()->email);
    }

    public function test_restriccion_de_verificacion_bloquea_codigos_emitidos_antes_de_activarse(): void
    {
        $propietario = $this->propietario();
        $datos = $this->solicitar($propietario);
        $codigo = $this->codigo();
        config([
            'services.n8n.otp_recipient_restriction_enabled' => true,
            'services.n8n.otp_allowed_email' => 'demo@example.test',
        ]);

        $this->postJson(self::API.'/verificacion/confirmar', $datos + ['codigo' => $codigo])->assertUnauthorized();
        $this->assertNull(VerificacionN8n::sole()->sesion_hash);
    }

    public function test_restriccion_de_alta_no_redirige_ni_crea_altas_para_otros_correos(): void
    {
        config([
            'services.n8n.otp_recipient_restriction_enabled' => true,
            'services.n8n.otp_allowed_email' => 'demo@example.test',
        ]);
        $datos = [
            'canal_id' => self::CANAL,
            'documento' => 'CI-RESTRINGIDO',
            'nombre' => 'Ana',
            'apellido1' => 'Prueba',
            'email' => 'otro@example.test',
        ];

        $this->withToken('token-de-prueba')
            ->postJson(self::API.'/propietarios/alta/solicitar', $datos)->assertAccepted();

        $this->assertDatabaseCount('n8n_altas_propietario', 0);
        $this->assertCount(0, $this->correos());
        $this->assertDatabaseMissing('personas', ['documento' => $datos['documento']]);
    }

    public function test_restriccion_admite_el_correo_autorizado_en_verificacion_y_alta(): void
    {
        config([
            'services.n8n.otp_recipient_restriction_enabled' => true,
            'services.n8n.otp_allowed_email' => 'PRUEBA@EXAMPLE.TEST',
        ]);
        $propietario = $this->propietario();
        $this->withToken('token-de-prueba')->postJson(self::API.'/verificacion/solicitar', $this->datos($propietario))
            ->assertAccepted();
        $this->postJson(self::API.'/propietarios/alta/solicitar', [
            'canal_id' => 'telegram:1568110531',
            'documento' => 'CI-AUTORIZADO',
            'nombre' => 'Ana',
            'apellido1' => 'Prueba',
            'email' => 'prueba@example.test',
        ])->assertAccepted();

        $this->assertCount(2, $this->correos());
        foreach ($this->correos() as $correo) {
            $this->assertSame('prueba@example.test', strtolower($correo->getOriginalMessage()->getTo()[0]->getAddress()));
        }
    }

    public function test_restriccion_de_alta_impide_confirmar_un_codigo_emitido_para_otro_destinatario(): void
    {
        $datos = [
            'canal_id' => self::CANAL,
            'documento' => 'CI-RESTRINGIDO',
            'nombre' => 'Ana',
            'apellido1' => 'Prueba',
            'email' => 'alta@example.test',
        ];
        $this->withToken('token-de-prueba')->postJson(self::API.'/propietarios/alta/solicitar', $datos)->assertAccepted();
        $codigo = $this->codigo();
        config([
            'services.n8n.otp_recipient_restriction_enabled' => true,
            'services.n8n.otp_allowed_email' => 'demo@example.test',
        ]);

        $this->postJson(self::API.'/propietarios/alta/confirmar', $datos + ['codigo' => $codigo])->assertUnauthorized();
        $this->assertDatabaseMissing('personas', ['documento' => $datos['documento']]);
    }

    public function test_otp_no_utiliza_el_transporte_log_en_produccion(): void
    {
        $this->app->instance('env', 'production');
        config(['services.n8n.otp_email_enabled' => true, 'mail.default' => 'log']);

        $this->withToken('token-de-prueba')->postJson(self::API.'/verificacion/solicitar', $this->datos($this->propietario()))
            ->assertAccepted();
        $this->assertDatabaseCount('n8n_verificaciones', 0);
    }

    public function test_solicitud_pendiente_no_ocupa_agenda_y_aprobacion_revalida_antes_de_confirmar(): void
    {
        [$datos, $mascota, $servicio, $profesional] = $this->agendaParaPropietario();
        $primera = $this->postJson(self::API.'/citas', $datos)->assertAccepted()
            ->assertJsonPath('estado', 'PENDIENTE')->assertJsonPath('id_cita', null)->json('id_solicitud');
        $this->postJson(self::API.'/citas', $datos)->assertAccepted()->assertJsonPath('id_solicitud', $primera);
        $this->postJson(self::API.'/citas', array_replace($datos, ['inicio' => '2030-01-07 09:30']))->assertConflict();
        $this->assertDatabaseCount('citas', 0);
        $this->assertDatabaseCount('n8n_solicitudes_cita', 1);

        $this->postJson(self::API.'/disponibilidad', [
            'id_paciente' => $mascota->getKey(),
            'servicios' => [$servicio->getKey()],
            'fecha' => '2030-01-07',
        ])->assertOk()->assertJsonPath('profesionales.0.slots.0.hora', '09:00');

        $segunda = $this->postJson(self::API.'/citas', array_replace($datos, ['clave' => 'segundo-intento']))
            ->assertAccepted()->json('id_solicitud');
        $reservar = app(ReservarCitaN8n::class);
        $confirmada = $reservar->aprobar($primera);
        $this->assertSame('CONFIRMADA', $confirmada->estado);
        $this->assertSame($confirmada->id_cita, $reservar->aprobar($primera)->id_cita);

        $this->getJson(self::API.'/citas')->assertOk()
            ->assertJsonPath('citas.0.id_cita', $confirmada->id_cita)
            ->assertJsonPath('solicitudes.0.id_solicitud', $segunda);
        try {
            $reservar->aprobar($segunda);
            $this->fail('No se puede confirmar una segunda cita en el mismo horario.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('citas', 1);
        $this->assertDatabaseHas('n8n_solicitudes_cita', ['id_solicitud' => $segunda, 'estado' => 'PENDIENTE']);
    }

    public function test_modalidad_automatica_reprograma_y_cancela_con_pertenencia(): void
    {
        [$datos, $mascota, $servicio] = $this->agendaParaPropietario();
        $servicio->modalidad_reserva_n8n = 'AUTOMATICA';
        $servicio->save();
        $id = $this->postJson(self::API.'/citas', $datos)->assertOk()->assertJsonPath('estado', 'CONFIRMADA')->json('id_cita');
        $this->postJson(self::API."/citas/{$id}/reprogramar", array_replace($datos, [
            'inicio' => '2030-01-07 10:00', 'clave' => 'nuevo-horario',
        ]))->assertOk()->assertJsonPath('id_cita', $id);
        $this->assertDatabaseCount('citas', 1);
        $this->assertSame('10:00', Cita::findOrFail($id)->fecha_hora_inicio->format('H:i'));
        $ajena = Cita::factory()->create();
        $this->postJson(self::API.'/citas/'.$ajena->getKey().'/cancelar', ['motivo' => 'Prueba'])->assertNotFound();
        $this->postJson(self::API."/citas/{$id}/cancelar", ['motivo' => 'Prueba'])->assertOk()->assertJsonPath('estado', 'CANCELADA');
        $this->postJson(self::API."/citas/{$id}/cancelar", ['motivo' => 'Reintento'])->assertOk();
        $this->assertSame('Prueba', Cita::findOrFail($id)->motivo_cancelacion);
    }

    public function test_registro_provisional_se_consolida_sobre_el_mismo_paciente_y_el_reintento_no_duplica(): void
    {
        $propietario = $this->propietario();
        $ajeno = Propietario::factory()->create();
        $raza = Raza::factory()->create();
        $otra = Raza::factory()->create();
        $this->autenticarPropietario($propietario);
        $datos = [
            'id_propietario' => $ajeno->getKey(), 'id_especie' => $raza->id_especie,
            'nombre' => 'Luna', 'clave' => 'registro-1',
        ];
        $this->getJson(self::API.'/especies')->assertOk()->assertJsonFragment(['id_especie' => $raza->id_especie]);
        $this->postJson(self::API.'/mascotas', array_replace($datos, ['id_especie' => 999999]))
            ->assertUnprocessable()->assertJsonValidationErrors('id_especie');
        $id = $this->postJson(self::API.'/mascotas', $datos)->assertCreated()
            ->assertJsonPath('mascota.pendiente_validacion', true)->json('mascota.id_paciente');
        $this->postJson(self::API.'/mascotas', $datos)->assertOk()->assertJsonPath('mascota.id_paciente', $id);
        $this->postJson(self::API.'/mascotas', array_replace($datos, ['nombre' => 'Maya']))->assertConflict();
        $this->assertDatabaseHas('pacientes', [
            'id_paciente' => $id, 'id_propietario' => $propietario->getKey(),
            'id_especie_sin_raza' => $raza->id_especie, 'id_raza' => null, 'sexo' => null, 'estado' => 'ACTIVO',
        ]);

        $reservaExistente = Cita::factory()->create(['id_paciente' => $id]);
        $personal = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $personal->roles()->attach(Rol::firstOrCreate(['nombre' => 'SUPER_ADMIN'], ['estado' => 'ACTIVO']));
        $this->actingAs($personal)->withSession(['auth_password_hash' => $personal->password_hash]);
        $this->get(route('mascotas.show', $id))->assertOk()->assertSee('Pendiente de validación');

        $ficha = [
            'nombre' => 'Luna corregido', 'estado' => 'ACTIVO', 'id_especie' => $raza->id_especie,
            'id_propietario' => $ajeno->getKey(), 'validar_ficha' => true,
        ];
        $this->putJson(route('mascotas.update', $id), $ficha + ['id_raza' => $otra->getKey()])
            ->assertUnprocessable()->assertJsonValidationErrors('id_raza');
        $this->put(route('mascotas.update', $id), $ficha + ['id_raza' => $raza->getKey()])
            ->assertRedirect()->assertSessionHas('success', 'Ficha de la mascota validada.');
        $this->assertDatabaseHas('pacientes', [
            'id_paciente' => $id, 'id_propietario' => $propietario->getKey(), 'nombre' => 'Luna corregido',
            'id_especie_sin_raza' => null, 'id_raza' => $raza->getKey(), 'pendiente_validacion' => false,
        ]);
        $this->assertSame($id, $reservaExistente->fresh()->id_paciente);
        $this->postJson(self::API.'/mascotas', $datos)->assertOk()->assertJsonPath('mascota.id_paciente', $id);
        $this->assertDatabaseCount('pacientes', 1);
    }

    public function test_paciente_provisional_reserva_con_una_regla_general_y_deriva_si_falta_peso(): void
    {
        [$datos, $mascota, $servicio] = $this->agendaParaPropietario();
        $mascota->id_especie_sin_raza = $mascota->id_especie;
        $mascota->id_raza = null;
        $mascota->pendiente_validacion = true;
        $mascota->save();

        $consulta = [
            'id_paciente' => $mascota->getKey(), 'servicios' => [$servicio->getKey()], 'fecha' => '2030-01-07',
        ];
        $this->postJson(self::API.'/disponibilidad', $consulta)->assertOk()
            ->assertJsonPath('duracion_minutos', 30)->assertJsonPath('profesionales.0.slots.0.hora', '09:00');
        $this->postJson(self::API.'/citas', $datos)->assertAccepted()->assertJsonPath('estado', 'PENDIENTE');
        $this->assertDatabaseCount('citas', 0);

        TiempoEstimado::where('id_servicio', $servicio->getKey())->update(['peso_min' => 1]);
        $this->postJson(self::API.'/disponibilidad', $consulta)->assertAccepted()
            ->assertJsonPath('estado', 'REVISION_RECEPCION')->assertJsonMissingPath('profesionales');
        $this->postJson(self::API.'/citas', array_replace($datos, ['clave' => 'otro-intento']))
            ->assertAccepted()->assertJsonPath('estado', 'REVISION_RECEPCION');
        $this->assertDatabaseCount('citas', 0);
        $this->assertDatabaseCount('n8n_solicitudes_cita', 1);
        $this->assertDatabaseCount('n8n_contactos_recepcion', 1);
        $this->assertDatabaseHas('n8n_contactos_recepcion', [
            'id_paciente' => $mascota->getKey(), 'id_servicio' => $servicio->getKey(), 'fecha_preferida' => '2030-01-07',
        ]);
    }

    public function test_estado_conversacional_cifrado_no_se_abre_en_otro_canal(): void
    {
        $estado = json_encode(['documento' => 'ficticio', 'token' => 'no-es-credencial']);
        $this->withToken('token-de-prueba');
        $cifrado = $this->postJson(self::API.'/estado/sellar', [
            'canal_id' => self::CANAL, 'estado' => $estado, 'vence' => now()->addMinute()->toIso8601String(),
        ])->assertOk()->json('estado');
        $this->assertStringNotContainsString('ficticio', $cifrado);
        $this->postJson(self::API.'/estado/abrir', ['canal_id' => 'telegram:1568110531', 'estado' => $cifrado])
            ->assertOk()->assertJsonPath('estado', null);
        $this->postJson(self::API.'/estado/abrir', ['canal_id' => self::CANAL, 'estado' => $cifrado])
            ->assertOk()->assertJsonPath('estado', $estado);
        $this->travel(2)->minutes();
        $this->postJson(self::API.'/estado/abrir', ['canal_id' => self::CANAL, 'estado' => $cifrado])
            ->assertOk()->assertJsonPath('estado', null);
    }

    public function test_recepcion_muestra_contactos_al_personal_y_no_duplica_reintentos(): void
    {
        $propietario = $this->propietario();
        $this->autenticarPropietario($propietario);
        $datos = ['motivo' => 'Me ayudan con un horario', 'clave' => 'contacto-123'];
        $this->postJson(self::API.'/recepcion', $datos)->assertAccepted();
        $this->postJson(self::API.'/recepcion', $datos)->assertAccepted();
        $this->assertDatabaseCount('n8n_contactos_recepcion', 1);

        $externo = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $this->actingAs($externo)->getJson('/api/integraciones/recepcion/solicitudes')->assertForbidden();
        $recepcion = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $recepcion->roles()->attach(Rol::firstOrCreate(['nombre' => 'SUPER_ADMIN'], ['estado' => 'ACTIVO']));
        $this->actingAs($recepcion)->withSession(['auth_password_hash' => $recepcion->password_hash])
            ->get(route('citas.solicitudes-n8n'))->assertOk()->assertSee('Me ayudan con un horario');
    }

    public function test_suscripciones_y_recordatorios_se_limitan_a_las_mascotas_del_propietario(): void
    {
        $propietario = $this->propietario();
        $paciente = Paciente::factory()->create(['id_propietario' => $propietario->getKey()]);
        $this->autenticarPropietario($propietario);
        Suscripcion::factory()->create(['id_paciente' => $paciente->getKey(), 'estado' => 'ACTIVA']);
        Suscripcion::factory()->create(['estado' => 'ACTIVA']);
        Recordatorio::factory()->create(['id_paciente' => $paciente->getKey(), 'estado' => 'PENDIENTE', 'fecha_hora_programada' => now()->addDay()]);
        Recordatorio::factory()->create(['estado' => 'PENDIENTE', 'fecha_hora_programada' => now()->addDay()]);

        $this->getJson(self::API.'/suscripciones')->assertOk()->assertJsonCount(1, 'suscripciones')
            ->assertJsonPath('suscripciones.0.id_paciente', $paciente->getKey());
        $this->getJson(self::API.'/recordatorios')->assertOk()->assertJsonCount(1, 'recordatorios')
            ->assertJsonPath('recordatorios.0.id_paciente', $paciente->getKey());
    }

    public function test_recordatorios_programados_requieren_consentimiento_y_no_se_reclaman_dos_veces(): void
    {
        $propietario = $this->propietario();
        $mascota = Paciente::factory()->create(['id_propietario' => $propietario->getKey()]);
        Recordatorio::factory()->create([
            'id_paciente' => $mascota->getKey(),
            'estado' => 'PENDIENTE',
            'fecha_hora_programada' => now()->addHours(2),
        ]);
        Recordatorio::factory()->create([
            'estado' => 'PENDIENTE',
            'fecha_hora_programada' => now()->addHours(2),
        ]);
        $this->autenticarPropietario($propietario);
        $reclamar = self::API.'/recordatorios/entregas/reclamar';
        config(['services.n8n.recordatorios_activos' => true]);
        $this->postJson($reclamar)->assertOk()->assertJsonCount(0, 'entregas');
        $this->putJson(self::API.'/recordatorios/preferencia', ['activo' => true])->assertOk();
        config(['services.n8n.recordatorios_activos' => false]);
        $this->postJson($reclamar)->assertOk()->assertJsonCount(0, 'entregas');
        config(['services.n8n.recordatorios_activos' => true]);
        $id = $this->postJson($reclamar)->assertOk()->assertJsonCount(1, 'entregas')
            ->assertJsonPath('entregas.0.chat_id', '1568110530')->json('entregas.0.id_entrega');

        $this->postJson($reclamar)->assertOk()->assertJsonCount(0, 'entregas');
        $this->postJson(self::API."/recordatorios/entregas/{$id}/resultado", ['enviado' => true])->assertOk();
        $this->assertDatabaseHas('n8n_entregas_recordatorio', ['id_entrega' => $id, 'estado' => 'ENVIADO']);
    }

    public function test_cerrar_sesion_revoca_el_token_en_laravel(): void
    {
        $this->autenticarPropietario($this->propietario());
        $this->getJson(self::API.'/mascotas')->assertOk();
        $this->postJson(self::API.'/sesion/cerrar')->assertOk();
        $this->getJson(self::API.'/mascotas')->assertUnauthorized();
        $this->assertNull(VerificacionN8n::sole()->sesion_hash);
    }

    public function test_reserva_pide_solo_peso_y_raza_si_las_reglas_lo_requieren_y_conserva_ficha_provisional(): void
    {
        [$datos, $mascota, $servicio] = $this->agendaParaPropietario();
        $raza = $mascota->raza;
        $mascota->id_especie_sin_raza = $raza->id_especie;
        $mascota->id_raza = null;
        $mascota->pendiente_validacion = true;
        $mascota->save();

        $seleccion = ['id_paciente' => $mascota->getKey(), 'id_servicio' => $servicio->getKey()];
        $ruta = self::API.'/agenda/preparar';
        $this->postJson($ruta, $seleccion)->assertOk()->assertJsonPath('estado', 'LISTA')->assertJsonPath('duracion_minutos', 30);

        $regla = TiempoEstimado::where('id_servicio', $servicio->getKey())->sole();
        $regla->update(['peso_min' => 1, 'peso_max' => 20]);
        $regla->ajustesTiempoRaza()->create(['id_raza' => $raza->getKey(), 'duracion_minutos' => 45]);
        $this->postJson($ruta, $seleccion)->assertOk()->assertJsonPath('dato', 'peso_kg');
        $this->postJson($ruta, $seleccion + ['peso_kg' => '10.5'])->assertOk()
            ->assertJsonPath('dato', 'id_raza')->assertJsonFragment(['id_raza' => $raza->getKey()]);
        $this->postJson($ruta, $seleccion + ['id_raza' => Raza::factory()->create()->getKey()])
            ->assertUnprocessable()->assertJsonValidationErrors('id_raza');
        $this->postJson($ruta, $seleccion + ['id_raza' => $raza->getKey()])->assertOk()
            ->assertJsonPath('estado', 'LISTA')->assertJsonPath('duracion_minutos', 45);
        $this->postJson($ruta, $seleccion)->assertOk()->assertJsonPath('duracion_minutos', 45);

        $this->postJson(self::API.'/disponibilidad', [
            'id_paciente' => $mascota->getKey(), 'servicios' => [$servicio->getKey()], 'fecha' => '2030-01-07',
        ])->assertOk()->assertJsonPath('duracion_minutos', 45)->assertJsonPath('profesionales.0.slots.0.hora_fin', '09:45');
        $solicitud = $this->postJson(self::API.'/citas', $datos + ['duracion_esperada' => 45])->assertAccepted()
            ->assertJsonPath('estado', 'PENDIENTE')->json('id_solicitud');
        $this->assertDatabaseCount('citas', 0);
        $cita = app(ReservarCitaN8n::class)->aprobar($solicitud)->id_cita;
        $this->assertSame('09:45', Cita::findOrFail($cita)->fecha_hora_fin->format('H:i'));
        $this->assertDatabaseHas('pacientes', ['id_paciente' => $mascota->getKey(), 'id_raza' => null, 'pendiente_validacion' => true]);
        $this->assertDatabaseHas('datos_reserva_pacientes', ['id_paciente' => $mascota->getKey(), 'id_raza' => $raza->getKey(), 'peso_kg' => 10.5]);
        $this->assertDatabaseCount('registro_signos_vitales', 0);
    }

    public function test_fecha_local_interpreta_formatos_y_no_adivina_un_anio_para_fechas_pasadas(): void
    {
        $this->travelTo(now()->setDate(2028, 2, 28)->setTime(15, 0));
        $this->autenticarPropietario($this->propietario());
        $ruta = self::API.'/agenda/fecha';
        foreach (['29/02', '29/02/28', '29/02/2028', '2028-02-29'] as $fecha) {
            $this->postJson($ruta, ['fecha' => $fecha])->assertOk()->assertJsonPath('fecha', '2028-02-29');
        }
        $this->postJson($ruta, ['fecha' => '29/02/29'])->assertUnprocessable()->assertJsonValidationErrors(['fecha' => 'Esa fecha no existe.']);
        $this->postJson($ruta, ['fecha' => '27/02'])->assertUnprocessable()->assertJsonValidationErrors(['fecha' => 'Esa fecha ya pasó.']);
        $this->postJson($ruta, ['fecha' => '31/04/28'])->assertUnprocessable()->assertJsonValidationErrors('fecha');
    }

    public function test_si_desconoce_un_dato_solicita_recepcion_sin_reservar_y_sin_duplicados(): void
    {
        [, $mascota, $servicio] = $this->agendaParaPropietario();
        $seleccion = ['id_paciente' => $mascota->getKey(), 'id_servicio' => $servicio->getKey(), 'fecha' => '2030-01-07'];
        $ruta = self::API.'/agenda/recepcion';
        $ids = $this->postJson($ruta, $seleccion)->assertAccepted()->json('id_contactos');
        $this->postJson($ruta, $seleccion)->assertAccepted()->assertJsonPath('id_contactos', $ids);
        $this->assertDatabaseHas('n8n_contactos_recepcion', [
            'id_paciente' => $mascota->getKey(), 'id_servicio' => $servicio->getKey(), 'fecha_preferida' => '2030-01-07',
        ]);
        $this->assertDatabaseCount('n8n_contactos_recepcion', 1);
        $this->assertDatabaseCount('citas', 0);
    }

    private function autenticarPropietario(Propietario $propietario): void
    {
        $datos = $this->solicitar($propietario) + ['codigo' => $this->codigo()];
        $token = $this->postJson(self::API.'/verificacion/confirmar', $datos)->assertOk()->json('token_sesion');
        $this->withHeaders(['X-Petdiatria-Sesion' => $token, 'X-Petdiatria-Canal' => self::CANAL]);
    }

    private function agendaParaPropietario(): array
    {
        $this->travelTo(now()->setDate(2030, 1, 7)->setTime(8, 0));
        $propietario = $this->propietario();
        $mascota = Paciente::factory()->create(['id_propietario' => $propietario->getKey()]);
        $servicio = Servicio::factory()->create(['categoria' => 'VETERINARIA']);
        TiempoEstimado::factory()->create([
            'id_especie' => $mascota->raza->id_especie, 'id_servicio' => $servicio->getKey(),
            'peso_min' => null, 'peso_max' => null, 'duracion_minutos' => 30,
        ]);
        $profesional = Profesional::factory()->create();
        $profesional->servicios()->attach($servicio);
        HorarioProfesional::factory()->create([
            'id_profesional' => $profesional->getKey(), 'dia_semana' => now()->dayOfWeekIso,
            'hora_inicio' => '09:00:00', 'hora_fin' => '11:00:00',
        ]);
        $this->autenticarPropietario($propietario);

        return [[
            'id_paciente' => $mascota->getKey(), 'id_servicio' => $servicio->getKey(),
            'id_profesional' => $profesional->getKey(), 'inicio' => '2030-01-07 09:00', 'clave' => 'solicitud-1',
        ], $mascota, $servicio, $profesional];
    }

    private function propietario(): Propietario
    {
        return Propietario::factory()->for(Persona::factory()->state(['email' => 'prueba@example.test']), 'persona')->create();
    }

    private function datos(Propietario $propietario): array
    {
        return ['documento' => $propietario->persona->documento, 'canal_id' => self::CANAL];
    }

    private function solicitar(?Propietario $propietario = null): array
    {
        $datos = $this->datos($propietario ?? $this->propietario());
        $this->withToken('token-de-prueba')->postJson(self::API.'/verificacion/solicitar', $datos)->assertAccepted();

        return $datos;
    }

    private function correos(): Collection
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages();
    }

    private function codigo(): string
    {
        preg_match('/\b[0-9]{6}\b/', $this->correos()->last()->getOriginalMessage()->getTextBody(), $coincidencias);

        return $coincidencias[0];
    }
}
