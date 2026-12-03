<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceFlexibleInterpretationTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $rol = 'RECEPCION'): Usuario
    {
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol])->getKey());
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
        $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00', 'America/La_Paz'));
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        return $usuario;
    }

    private function cita(string $fecha, string $nombre, string $estado = 'CONFIRMADA', array $extra = []): Cita
    {
        $cita = Cita::factory()->create($extra + ['fecha_hora_inicio' => $fecha, 'estado' => $estado]);
        $cita->paciente->update(['nombre' => $nombre]);
        $cita->servicios()->attach(Servicio::factory()->create(['nombre' => 'Consulta general'])->getKey());
        return $cita;
    }

    private function mockOpenAiRespuesta(array $comando): void
    {
        $campos = [
            'accion' => $comando['accion'],
            'destino' => $comando['destino'] ?? null,
            'fuente' => $comando['fuente'] ?? null,
            'texto' => $comando['texto'] ?? null,
            'campo' => $comando['campo'] ?? null,
            'periodo' => $comando['periodo'] ?? null,
            'comparacion' => $comando['comparacion'] ?? null,
            'columnas' => $comando['columnas'] ?? [],
            'agrupar' => $comando['agrupar'] ?? [],
            'formatos' => $comando['formatos'] ?? [],
            'metrica' => $comando['metrica'] ?? null,
            'medida' => $comando['medida'] ?? null,
            'orden' => $comando['orden'] ?? null,
            'direccion' => $comando['direccion'] ?? null,
            'comparar' => $comando['comparar'] ?? null,
            'filtros' => $comando['filtros'] ?? [],
        ];

        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'output' => [
                    [
                        'content' => [
                            [
                                'type' => 'output_text',
                                'text' => json_encode($campos, JSON_THROW_ON_ERROR),
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);
    }

    public function test_autocorreccion_interpreta_frase_completa_con_ia_y_elige_mascotas(): void
    {
        $this->ingresar('RECEPCION');
        config(['services.openai.key' => 'clave-simulada']);

        $this->mockOpenAiRespuesta([
            'accion' => 'navegar',
            'destino' => 'clientes.index',
            'texto' => 'mascotas',
        ]);

        $r = $this->postJson(route('asistente.comando'), [
            'texto' => 'abre clientes… perdón, mascotas',
        ])->assertOk()->json();

        $this->assertSame('navegar', $r['accion']);
        $this->assertSame('clientes.index', $r['destino']);
        $this->assertSame('/clientes', $r['url']);
        $this->assertSame('mascotas', $r['texto']);

        Http::assertSent(function ($request) {
            $datos = json_decode($request['input'], true);
            return $datos['comando'] === 'abre clientes… perdón, mascotas';
        });
    }

    public function test_autocorreccion_con_destino_no_autorizado_se_rechaza_con_403(): void
    {
        $this->ingresar('TRANSPORTE');
        config(['services.openai.key' => 'clave-simulada']);

        $this->mockOpenAiRespuesta([
            'accion' => 'navegar',
            'destino' => 'caja.index',
            'texto' => 'caja',
        ]);

        $this->postJson(route('asistente.comando'), [
            'texto' => 'abre vehículos… perdón, caja',
        ])->assertForbidden();
    }

    public function test_autocorreccion_sin_ia_resuelve_seguro_si_es_inequivoco(): void
    {
        $this->ingresar('RECEPCION');
        config(['services.openai.key' => null]);
        Http::preventStrayRequests();

        $r = $this->postJson(route('asistente.comando'), [
            'texto' => 'abre clientes… perdón, mascotas',
        ])->assertOk()->json();

        $this->assertSame('navegar', $r['accion']);
        $this->assertSame('clientes.index', $r['destino']);
        $this->assertSame('/clientes', $r['url']);

        $r2 = $this->postJson(route('asistente.comando'), [
            'texto' => 'abre citas... perdón, agenda de hoy',
        ])->assertOk()->json();

        $this->assertSame('navegar', $r2['accion']);
        $this->assertSame('citas.index', $r2['destino']);
        $this->assertSame('/citas', $r2['url']);
        $this->assertSame(['2026-11-24', '2026-11-24'], $r2['rango']);
    }

    public function test_correccion_ambigua_o_desconocida_sin_ia_pide_aclaracion(): void
    {
        $this->ingresar('RECEPCION');
        config(['services.openai.key' => null]);
        Http::preventStrayRequests();

        $r = $this->postJson(route('asistente.comando'), [
            'texto' => 'abre clientes… perdón, algo_desconocido_que_no_existe',
        ])->assertOk()->json();

        $this->assertSame('aclarar', $r['accion']);
        $this->assertStringContainsString('No puedo resolver esa frase con seguridad', $r['texto']);

        $r2 = $this->postJson(route('asistente.comando'), [
            'texto' => 'abre clientes… perdón, quiero ver las vacunas',
        ])->assertOk()->json();

        $this->assertSame('aclarar', $r2['accion']);
        $this->assertStringContainsString('vacunaciones o las vacunas de una mascota', $r2['texto']);
    }

    public function test_falla_de_api_openai_activa_fallback_seguro_o_aclaracion(): void
    {
        $this->ingresar('RECEPCION');
        config(['services.openai.key' => 'clave-simulada']);

        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response(['error' => 'server_error'], 500),
        ]);

        $r = $this->postJson(route('asistente.comando'), [
            'texto' => 'abre clientes… perdón, mascotas',
        ])->assertOk()->json();

        $this->assertSame('navegar', $r['accion']);
        $this->assertSame('clientes.index', $r['destino']);
        $this->assertSame('/clientes', $r['url']);

        $r2 = $this->postJson(route('asistente.comando'), [
            'texto' => 'abre clientes… perdón, una_opcion_invalida',
        ])->assertOk()->json();

        $this->assertSame('aclarar', $r2['accion']);
        $this->assertStringContainsString('No puedo resolver esa frase con seguridad', $r2['texto']);
    }

    public function test_muestrame_donde_estan_los_turnos_de_hoy_resuelve_intencion_de_navegacion(): void
    {
        $this->ingresar('RECEPCION');
        config(['services.openai.key' => null]);
        Http::preventStrayRequests();

        $r = $this->postJson(route('asistente.comando'), [
            'texto' => 'Muéstrame dónde están los turnos de hoy',
        ])->assertOk()->json();

        $this->assertSame('navegar', $r['accion']);
        $this->assertSame('citas.index', $r['destino']);
        $this->assertSame('/citas', $r['url']);
        $this->assertSame(['2026-11-24', '2026-11-24'], $r['rango']);
        $this->assertNotSame('responder', $r['accion']);
    }

    public function test_muestrame_donde_estan_los_turnos_de_hoy_con_ia_navega_y_restringe_por_permiso(): void
    {
        $this->ingresar('RECEPCION');
        config(['services.openai.key' => 'clave-simulada']);

        $this->mockOpenAiRespuesta([
            'accion' => 'navegar',
            'destino' => 'citas.index',
            'texto' => 'hoy',
        ]);

        $r = $this->postJson(route('asistente.comando'), [
            'texto' => 'Muéstrame dónde están los turnos de hoy',
        ])->assertOk()->json();

        $this->assertSame('navegar', $r['accion']);
        $this->assertSame('citas.index', $r['destino']);
        $this->assertSame('/citas', $r['url']);
        $this->assertSame(['2026-11-24', '2026-11-24'], $r['rango']);

        $this->ingresar('TRANSPORTE');
        $this->postJson(route('asistente.comando'), [
            'texto' => 'Muéstrame dónde están los turnos de hoy',
        ])->assertForbidden();
    }

    public function test_distincion_entre_abrir_agenda_y_consultar_citas_habladas(): void
    {
        $recepcion = $this->ingresar('RECEPCION');
        config(['services.openai.key' => 'clave-simulada']);
        Http::preventStrayRequests();

        $this->cita('2026-11-24 11:00:00', 'Toby');
        $this->cita('2026-11-24 15:30:00', 'Pelusa');

        $rHablar = $this->postJson(route('asistente.comando'), [
            'texto' => 'Dime qué turnos tengo hoy',
        ])->assertOk()->json();

        $this->assertSame('responder', $rHablar['accion']);
        $this->assertStringContainsString('Toby', $rHablar['texto']);
        $this->assertStringContainsString('Pelusa', $rHablar['texto']);
        $this->assertArrayNotHasKey('url', $rHablar);

        $rNavegar = $this->postJson(route('asistente.comando'), [
            'texto' => 'Muéstrame dónde están los turnos de hoy',
        ])->assertOk()->json();

        $this->assertSame('navegar', $rNavegar['accion']);
        $this->assertSame('/citas', $rNavegar['url']);
        $this->assertSame(['2026-11-24', '2026-11-24'], $rNavegar['rango']);

        Http::assertNothingSent();
    }

    public function test_consultar_citas_por_profesional_limita_al_ambito_propio(): void
    {
        $usuario = $this->ingresar('VETERINARIO');
        Profesional::factory()->create(['id_persona' => $usuario->id_persona]);
        config(['services.openai.key' => 'clave-simulada']);
        Http::preventStrayRequests();

        $this->cita('2026-11-24 10:30:00', 'Mascota Asignada', extra: ['id_profesional' => $usuario->id_persona]);
        $this->cita('2026-11-24 11:30:00', 'Mascota Ajena');

        $r = $this->postJson(route('asistente.comando'), [
            'texto' => 'cuéntame qué turnos tengo hoy',
        ])->assertOk()->json();

        $this->assertSame('responder', $r['accion']);
        $this->assertStringContainsString('Mascota Asignada', $r['texto']);
        $this->assertStringNotContainsString('Mascota Ajena', $r['texto']);
        Http::assertNothingSent();
    }

    public function test_quiero_ver_las_vacunas_pide_precision_por_destinos_razonables_sin_contexto(): void
    {
        $this->ingresar('RECEPCION');
        config(['services.openai.key' => 'clave-simulada']);
        Http::preventStrayRequests();

        foreach (['Quiero ver las vacunas', 'quiero ver vacunas', 'ver las vacunas', 'muéstrame las vacunas', 'abre vacunas'] as $frase) {
            $r = $this->postJson(route('asistente.comando'), ['texto' => $frase])->assertOk()->json();
            $this->assertSame('aclarar', $r['accion']);
            $this->assertStringContainsString('¿Quieres el reporte de vacunaciones o las vacunas de una mascota?', $r['texto']);
        }

        $rLuna = $this->postJson(route('asistente.comando'), ['texto' => 'abre vacunas de Luna'])->assertOk()->json();
        $this->assertSame('buscar', $rLuna['accion']);
        $this->assertSame('Luna', $rLuna['texto']);
        $this->assertSame('vacunas', $rLuna['destino']);

        $rReporte = $this->postJson(route('asistente.comando'), ['texto' => 'abre reporte de vacunaciones'])->assertOk()->json();
        $this->assertSame('navegar', $rReporte['accion']);
        $this->assertSame('reportes.vacunaciones', $rReporte['destino']);

        Http::assertNothingSent();
    }

    public function test_guardar_formulario_requiere_permiso_de_escritura_y_conserva_confirmacion(): void
    {
        $this->ingresar('RECEPCION');
        config(['services.openai.key' => null]);

        $r = $this->postJson(route('asistente.comando'), [
            'texto' => 'guarda el formulario',
        ])->assertOk()->json();

        $this->assertSame('guardar_formulario', $r['accion']);
        $this->assertArrayNotHasKey('url', $r);
    }

    public function test_comandos_inequivocos_locales_permanecen_gratuitos_y_no_llaman_openai(): void
    {
        $this->ingresar('SUPER_ADMIN');
        config(['services.openai.key' => 'clave-simulada']);
        Http::preventStrayRequests();

        foreach ([
            'abre clientes' => '/clientes',
            'abre caja' => '/caja',
            'agenda de hoy' => '/citas',
            'descárgame todos los reportes' => null,
            'nueva consulta' => '/atenciones/crear?tipo=VETERINARIA',
        ] as $comando => $urlEsperada) {
            $res = $this->postJson(route('asistente.comando'), ['texto' => $comando])->assertOk();
            if ($urlEsperada !== null) {
                $res->assertJsonPath('url', $urlEsperada);
            }
        }

        Http::assertNothingSent();
    }

    public function test_minimizacion_de_contexto_enviado_a_openai(): void
    {
        $this->ingresar('RECEPCION');
        config(['services.openai.key' => 'clave-simulada']);

        $this->mockOpenAiRespuesta([
            'accion' => 'navegar',
            'destino' => 'clientes.index',
            'texto' => 'clientes',
        ]);

        $this->postJson(route('asistente.comando'), [
            'texto' => 'por favor llévame a la lista de propietarios registrados',
        ])->assertOk();

        Http::assertSent(function ($request) {
            $datos = json_decode($request['input'], true);
            $contexto = $datos['contexto'];

            $this->assertArrayHasKey('modulos', $contexto);
            $this->assertArrayHasKey('formularios', $contexto);
            $this->assertArrayHasKey('sinonimos_modulos', $contexto);
            $this->assertArrayHasKey('fuentes_reportes', $contexto);
            $this->assertArrayHasKey('formatos', $contexto);

            $this->assertArrayNotHasKey('password', $contexto);
            $this->assertArrayNotHasKey('password_hash', $contexto);
            $this->assertArrayNotHasKey('tablas', $contexto);

            $rawPayload = json_encode($contexto);
            $this->assertStringNotContainsString('join', strtolower($rawPayload));
            $this->assertStringNotContainsString('auditoria_logs.', $rawPayload);

            return true;
        });
    }
}
