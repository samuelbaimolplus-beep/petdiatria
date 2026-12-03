<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\Reportes\Services\GeneradorReportesService;
use App\Services\VoiceCommandAIService;
use App\Services\VoiceVocabulary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VoiceCoverageTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $rol = 'SUPER_ADMIN'): Usuario
    {
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol])->getKey());
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
        config(['services.openai.key' => null]);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        return $usuario;
    }

    public function test_todos_los_modulos_y_accesos_secundarios_tienen_navegacion_determinista(): void
    {
        $this->ingresar();
        foreach (VoiceVocabulary::MODULOS as $ruta => $alias) {
            $this->postJson(route('asistente.comando'), ['texto' => 'abre '.($ruta === 'reportes.vacunaciones' ? 'vacunaciones' : end($alias))])
                ->assertOk()->assertJsonPath('accion', 'navegar')->assertJsonPath('url', route($ruta, $ruta === 'usuarios.index' ? ['tab' => 'roles'] : [], false));
        }
    }

    public function test_descarga_general_ignora_fuente_actual_y_no_llama_openai(): void
    {
        $usuario = $this->ingresar('RECEPCION');
        config(['services.openai.key' => 'solo-prueba']);
        Http::preventStrayRequests();
        $fuentes = array_keys(app(GeneradorReportesService::class)->catalogo($usuario));
        foreach (['descárgame reportes', 'descárgame todos los reportes', 'descargar informes', 'exporta todos los reportes en excel'] as $texto) {
            $this->postJson(route('asistente.comando'), ['texto' => $texto, 'fuente' => 'citas', 'pantalla' => '/clientes'])
                ->assertOk()->assertJsonPath('accion', 'exportar')->assertJsonPath('destino', 'todos')
                ->assertJsonPath('fuentes', $fuentes)->assertJsonPath('formatos.0', str_contains($texto, 'excel') ? 'xlsx' : 'pdf');
        }
        $this->assertNotContains('bitacora', $fuentes);
        Http::assertNothingSent();
    }

    public function test_descarga_una_fuente_explicita_desde_otro_modulo_y_respeta_formato(): void
    {
        $this->ingresar();
        foreach (['ventas' => 'ventas', 'vacunas' => 'vacunaciones', 'caja' => 'pagos', 'inventario' => 'productos', 'auditoría' => 'bitacora'] as $nombre => $id) {
            $this->postJson(route('asistente.comando'), ['texto' => 'descárgame reporte de '.$nombre.' en CSV', 'pantalla' => '/atenciones'])
                ->assertOk()->assertJsonPath('accion', 'exportar')->assertJsonPath('fuente', $id)->assertJsonPath('formatos', ['csv'])->assertJsonMissingPath('fuentes');
        }
        $this->postJson(route('asistente.comando'), ['texto' => 'descárgame reportes en zip'])->assertOk()->assertJsonPath('accion', 'aclarar');
        $this->postJson(route('asistente.comando'), ['texto' => 'descárgame reporte de algo inexistente'])->assertOk()->assertJsonPath('accion', 'aclarar');
    }

    public function test_permisos_de_navegacion_formularios_y_descarga_se_conservan(): void
    {
        $this->ingresar('TRANSPORTE');
        foreach (['abre auditoría', 'abre caja', 'nueva consulta', 'descárgame reportes', 'nuevo usuario'] as $texto) {
            $this->postJson(route('asistente.comando'), ['texto' => $texto])->assertForbidden();
        }
        $this->postJson(route('asistente.comando'), ['texto' => 'abre vehículos'])->assertOk()->assertJsonPath('url', '/domicilios/unidades');
    }

    public function test_fechas_formularios_y_busqueda_se_resuelven_sin_api(): void
    {
        $this->ingresar();
        $this->travelTo(now()->setDate(2026, 11, 23)->setTime(12, 0));
        $this->postJson(route('asistente.comando'), ['texto' => 'agenda de hoy'])->assertOk()->assertJsonPath('rango', ['2026-11-23', '2026-11-23']);
        $this->postJson(route('asistente.comando'), ['texto' => 'citas de mañana'])->assertOk()->assertJsonPath('rango', ['2026-11-24', '2026-11-24']);
        $this->postJson(route('asistente.comando'), ['texto' => 'movimientos de caja de hoy'])->assertOk()->assertJsonPath('url', '/caja');
        foreach (['nueva consulta' => '/atenciones/crear?tipo=VETERINARIA', 'nueva estética' => '/atenciones/crear?tipo=ESTETICA', 'nueva visita' => '/domicilios/crear'] as $texto => $url) {
            $this->postJson(route('asistente.comando'), ['texto' => $texto])->assertOk()->assertJsonPath('accion', 'formulario')->assertJsonPath('url', $url);
        }
        $this->postJson(route('asistente.comando'), ['texto' => 'abre historial de Luna'])->assertOk()->assertJsonPath('destino', 'historial')->assertJsonPath('texto', 'Luna');
        $this->postJson(route('asistente.comando'), ['texto' => 'Abre ficha de Muñeca'])->assertOk()->assertJsonPath('texto', 'Muñeca');
        $this->postJson(route('asistente.comando'), ['texto' => 'nueva cita'])->assertOk()->assertJsonPath('accion', 'abrir_control')->assertJsonPath('url', '/citas');
    }

    public function test_reporte_por_mes_comparacion_y_filtros_de_metodo(): void
    {
        $this->ingresar();
        $this->travelTo(now()->setDate(2026, 11, 23)->setTime(12, 0));
        $this->postJson(route('asistente.comando'), ['texto' => 'ventas de este mes'])->assertOk()->assertJsonPath('accion', 'reporte')->assertJsonPath('fuente', 'ventas')->assertJsonPath('filtros.0.valor', '2026-11-01,2026-11-30');
        $this->postJson(route('asistente.comando'), ['texto' => 'compara con el mes pasado', 'fuente' => 'ventas'])->assertOk()->assertJsonPath('comparar', true)->assertJsonPath('filtros.0.operador', 'between');
        $this->postJson(route('asistente.comando'), ['texto' => 'filtra por efectivo', 'fuente' => 'pagos', 'pantalla' => '/reportes'])->assertOk()->assertJsonPath('filtros.0.campo', 'metodos_pago.nombre');
        $this->postJson(route('asistente.comando'), ['texto' => 'gráfico de barras', 'fuente' => 'ventas'])->assertOk()->assertJsonPath('destino', 'bar')->assertJsonPath('metrica', 'count');
    }

    public function test_agrupacion_semanal_real_consulta_y_descarga_del_comando(): void
    {
        $this->ingresar();
        foreach (['2026-11-22', '2026-11-23', '2026-11-24'] as $fecha) Cita::factory()->create(['fecha_hora_inicio' => $fecha.' 10:00:00']);
        $comando = $this->postJson(route('asistente.comando'), ['texto' => 'agrupa por semana', 'fuente' => 'citas'])->assertOk()->assertJsonPath('periodo', 'semana')->json();
        $this->postJson(route('reportes.consulta'), $comando)->assertOk()->assertJsonPath('total', 2)->assertJsonPath('filas.0', ['2026-11-16', 1])->assertJsonPath('filas.1', ['2026-11-23', 2]);
        $this->postJson(route('reportes.descarga'), $comando + ['formato' => 'csv'])->assertOk()->assertSee('2026-11-23', false);
    }

    public function test_mes_pasado_incluye_el_mes_calendario_completo(): void
    {
        $usuario = $this->ingresar();
        $this->travelTo(now()->setDate(2026, 11, 23)->setTime(12, 0));
        foreach (['2026-10-01', '2026-10-31', '2026-11-15'] as $fecha) {
            DB::table('ventas')->insert(['id_usuario' => $usuario->getKey(), 'fecha_hora' => $fecha.' 10:00:00', 'estado' => 'COMPLETADA', 'total' => 10]);
        }
        $comando = $this->postJson(route('asistente.comando'), ['texto' => 'compara con el mes pasado', 'fuente' => 'ventas'])
            ->assertOk()->assertJsonPath('comparacion', 'mes_anterior')->json();
        $this->postJson(route('reportes.consulta'), $comando)->assertOk()->assertJsonPath('total', 3);
    }

    public function test_limite_de_reportes_no_consume_los_comandos_de_voz(): void
    {
        $this->ingresar();
        $this->withMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        for ($i = 0; $i < 23; $i++) {
            $this->postJson(route('reportes.consulta'), ['fuente' => 'citas'])->assertOk();
        }
        for ($i = 0; $i < 20; $i++) {
            $this->postJson(route('asistente.comando'), ['texto' => 'abre reportes'])->assertOk();
        }
        $this->postJson(route('asistente.comando'), ['texto' => 'abre reportes'])->assertStatus(429);
        $this->postJson(route('reportes.consulta'), ['fuente' => 'citas'])->assertOk();
    }
}
