<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\Reportes\Services\GeneradorReportesService;
use App\Modulos\Reportes\Jobs\ExportarReporte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReportesDinamicosTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $rol = 'SUPER_ADMIN'): Usuario
    {
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol])->getKey());
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);

        return $usuario;
    }

    public function test_consulta_todas_las_fuentes_y_agrupa_citas_filtradas(): void
    {
        $usuario = $this->ingresar();
        Cita::factory()->create(['estado' => 'CONFIRMADA', 'fecha_hora_inicio' => '2026-11-02 08:00:00']);
        Cita::factory()->create(['estado' => 'CANCELADA', 'fecha_hora_inicio' => '2026-11-02 09:00:00']);
        Cita::factory()->create(['estado' => 'CONFIRMADA', 'fecha_hora_inicio' => '2026-10-31 08:00:00']);
        foreach (app(GeneradorReportesService::class)->catalogo($usuario) as $id => $fuente) {
            $this->postJson(route('reportes.consulta'), ['fuente' => $id, 'columnas' => array_keys($fuente['campos'])])->assertOk();
        }
        $consulta = [
            'fuente' => 'citas', 'agrupar' => ['citas.fecha_hora_inicio'], 'metrica' => 'count',
            'filtros' => [
                ['campo' => 'citas.fecha_hora_inicio', 'operador' => 'between', 'valor' => '2026-11-01,2026-11-03'],
                ['campo' => 'citas.estado', 'operador' => 'eq', 'valor' => 'CONFIRMADA'],
            ],
        ];
        $this->postJson(route('reportes.consulta'), $consulta)->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('filas.0.0', '2026-11-02')
            ->assertJsonPath('filas.0.1', 1);
        $this->postJson(route('reportes.consulta'), $consulta + ['comparar' => true])->assertOk()
            ->assertJsonPath('filas.0', ['Actual', '2026-11-02', 1])
            ->assertJsonPath('filas.1', ['Anterior', '2026-10-31', 1]);
        $this->get(route('reportes.index'))->assertOk()->assertSee('disenador-reportes')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(self), geolocation=()');
    }

    public function test_exportaciones_generan_archivos_reales_con_los_filtros_aplicados(): void
    {
        $this->ingresar();
        Cita::factory()->create(['estado' => 'CONFIRMADA']);
        Cita::factory()->create(['estado' => 'CANCELADA']);
        $consulta = [
            'fuente' => 'citas', 'columnas' => ['citas.estado'],
            'filtros' => [['campo' => 'citas.estado', 'operador' => 'eq', 'valor' => 'CONFIRMADA']],
        ];
        $firmas = [
            'pdf' => '%PDF', 'docx' => 'PK', 'xlsx' => 'PK', 'xls' => "\xd0\xcf\x11\xe0",
            'ods' => 'PK', 'xml' => '<?xml', 'html' => '<!doctype html',
            'txt' => "\xef\xbb\xbf", 'tsv' => "\xef\xbb\xbf", 'csv' => "\xef\xbb\xbf", 'json' => '{',
        ];
        if (function_exists('imagepng')) {
            $firmas['png'] = "\x89PNG";
        }
        if (function_exists('imagejpeg')) {
            $firmas['jpg'] = "\xff\xd8";
        }
        foreach ($firmas as $formato => $firma) {
            $respuesta = $this->postJson(route('reportes.descarga'), $consulta + ['formato' => $formato])->assertOk();
            $this->assertStringContainsString('.'.$formato, $respuesta->headers->get('Content-Disposition'));
            $this->assertStringStartsWith($firma, $respuesta->getContent());
            if (in_array($formato, ['csv', 'xml', 'json', 'txt', 'html'], true)) {
                $this->assertStringContainsString('CONFIRMADA', $respuesta->getContent());
                $this->assertStringNotContainsString('CANCELADA', $respuesta->getContent());
            }
        }
    }

    public function test_fuentes_y_columnas_se_validan_con_los_permisos_en_el_servidor(): void
    {
        $this->ingresar('RECEPCION');
        $this->postJson(route('reportes.consulta'), ['fuente' => 'bitacora'])->assertUnprocessable()->assertJsonValidationErrors('fuente');
        $this->postJson(route('reportes.descarga'), ['fuente' => 'citas', 'columnas' => ['usuarios.password_hash'], 'formato' => 'json'])
            ->assertUnprocessable()->assertJsonValidationErrors('columnas');
        $this->ingresar('TRANSPORTE');
        $this->postJson(route('reportes.consulta'), ['fuente' => 'domicilios'])->assertForbidden();
    }

    public function test_reportes_predefinidos_rechazan_filtros_invalidos_antes_de_generar(): void
    {
        $this->ingresar();
        $this->travelTo(now()->setDate(2026, 11, 23)->setTime(12, 0));
        $rango = ['desde' => '2026-11-15', 'hasta' => '2026-11-14'];
        $auditorias = DB::table('auditoria_logs')->count();

        foreach (['reportes.index', 'reportes.vacunaciones', 'reportes.pacientes-atendidos'] as $ruta) {
            $this->getJson(route($ruta, $rango))->assertUnprocessable()->assertJsonValidationErrors('hasta')
                ->assertHeaderMissing('Content-Disposition');
        }
        foreach (['ventas', 'ingresos', 'atenciones', 'inventario', 'vacunaciones', 'pacientes_atendidos'] as $tipo) {
            $this->getJson(route('reportes.exportar', ['tipo' => $tipo] + $rango))
                ->assertUnprocessable()->assertJsonValidationErrors('hasta')->assertHeaderMissing('Content-Disposition');
        }
        $this->getJson(route('reportes.exportar', ['tipo' => 'ventas', 'hasta' => '2026-10-31']))
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');
        $this->getJson(route('reportes.exportar', ['tipo' => 'ventas', 'desde' => '2026-02-30', 'formato' => 'zip']))
            ->assertUnprocessable()->assertJsonValidationErrors(['desde', 'formato']);
        $this->getJson(route('reportes.exportar', ['tipo' => 'otro']))
            ->assertNotFound();
        $this->getJson(route('reportes.vacunaciones', ['profesional' => 'abc', 'paciente' => ['Luna']]))
            ->assertUnprocessable()->assertJsonValidationErrors(['profesional', 'paciente']);
        $this->getJson(route('reportes.exportar', ['tipo' => 'pacientes_atendidos', 'tipo_atencion' => 'OTRA', 'especie' => 999999]))
            ->assertUnprocessable()->assertJsonValidationErrors(['tipo_atencion', 'especie']);
        $this->assertDatabaseCount('auditoria_logs', $auditorias);

        $this->get(route('reportes.exportar', ['tipo' => 'ventas'] + $rango))
            ->assertRedirect(route('reportes.index'))->assertSessionHasErrors('hasta')->assertHeaderMissing('Content-Disposition');
        $this->get(route('reportes.index'))->assertOk()->assertSee('La fecha inicial no puede ser posterior a la fecha final.');
        $this->get(route('reportes.exportar', ['tipo' => 'ventas', 'desde' => '2026-11-15', 'hasta' => '2026-11-15']))
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_disenador_rechaza_rangos_invalidos_en_consulta_y_descarga_directa(): void
    {
        $this->ingresar();
        Bus::fake();
        $consulta = [
            'fuente' => 'citas', 'columnas' => ['citas.estado'], 'formato' => 'csv',
            'filtros' => [['campo' => 'citas.fecha_hora_inicio', 'operador' => 'between', 'valor' => '2026-11-23,2026-11-22']],
        ];

        foreach (['reportes.consulta', 'reportes.descarga'] as $ruta) {
            foreach ([false, true] as $comparar) {
                $this->postJson(route($ruta), $consulta + compact('comparar'))
                    ->assertUnprocessable()->assertJsonValidationErrors('filtros')->assertHeaderMissing('Content-Disposition');
            }
        }
        $consulta['filtros'][0]['valor'] = '2026-11-23,2026-02-30';
        $this->postJson(route('reportes.descarga'), $consulta)
            ->assertUnprocessable()->assertJsonValidationErrors('valores.1');
        $consulta['formato'] = ['csv'];
        $this->postJson(route('reportes.descarga'), $consulta)
            ->assertUnprocessable()->assertJsonValidationErrors('formato');
        Bus::assertNothingDispatched();

        $this->ingresar('TRANSPORTE');
        $this->getJson(route('reportes.exportar', ['tipo' => 'ventas']))->assertForbidden();
        $this->postJson(route('reportes.descarga'), $consulta)->assertForbidden();
    }

    public function test_exportacion_extensa_se_pone_en_cola_y_solo_la_descarga_su_cuenta(): void
    {
        $usuario = $this->ingresar();
        $cita = Cita::factory()->create(['estado' => 'CONFIRMADA']);
        DB::table('citas')->insert(array_fill(0, 200, ['id_paciente' => $cita->id_paciente, 'estado' => 'CONFIRMADA']));
        config(['queue.default' => 'database']);
        Bus::fake();
        $respuesta = $this->postJson(route('reportes.descarga'), [
            'fuente' => 'citas', 'columnas' => ['citas.estado'], 'formato' => 'docx',
        ])->assertAccepted()->assertJsonPath('estado', 'pendiente');
        $url = $respuesta->json('url');
        $this->getJson($url)->assertOk()->assertJsonPath('estado', 'pendiente');
        $tarea = Bus::dispatched(ExportarReporte::class)->sole();
        $this->assertSame('reportes', $tarea->queue);
        $tarea->handle(app(GeneradorReportesService::class));
        $archivo = $this->getJson($url)->assertOk()->assertJsonPath('estado', 'listo')->json('url');
        $descarga = $this->get($archivo)->assertOk();
        $this->assertStringStartsWith('PK', $descarga->getContent());
        $this->ingresar();
        $this->getJson($url)->assertNotFound();
        $this->get($archivo)->assertNotFound();
        $this->assertNotSame(auth()->id(), $usuario->getKey());
    }

    public function test_voz_solo_devuelve_rutas_autorizadas_y_audita_sin_guardar_transcripcion(): void
    {
        $this->ingresar('RECEPCION');
        config(['services.openai.key' => null]);
        $this->postJson(route('asistente.comando'), ['texto' => 'abre reportes'])
            ->assertOk()->assertJsonPath('accion', 'navegar')->assertJsonPath('url', '/reportes');
        $this->postJson(route('asistente.comando'), ['texto' => 'busca los reportes'])
            ->assertOk()->assertJsonPath('accion', 'navegar')->assertJsonPath('url', '/reportes');
        $this->assertDatabaseHas('auditoria_logs', ['accion' => 'VOZ_INTERPRETAR']);

        config(['services.openai.key' => 'clave-de-prueba']);
        Http::fake(['https://api.openai.com/*' => Http::response(['output' => [['content' => [[
            'type' => 'output_text', 'text' => json_encode(['accion' => 'navegar', 'destino' => 'usuarios.index']),
        ]]]]])]);
        $this->postJson(route('asistente.comando'), ['texto' => 'Abre un módulo restringido'])->assertForbidden();
    }
}
