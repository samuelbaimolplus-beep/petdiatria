<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\Reportes\Services\ParametrosReporte;
use App\Modulos\Reportes\Services\ReporteVentas;
use App\Support\Descargas;
use Carbon\Carbon;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ParametrosReportesTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Ejecutar con phpunit.pgsql.xml; requiere PostgreSQL.');
        }
    }

    private function ingresar(string $nombre = 'SUPER_ADMIN'): void
    {
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $nombre])->getKey());
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
    }

    public function test_todas_las_descargas_rechazan_rangos_invertidos_antes_de_consultar_o_escribir(): void
    {
        $this->ingresar();
        $consultas = [];
        DB::listen(function (QueryExecuted $evento) use (&$consultas) {
            $consultas[] = $evento->sql;
        });
        foreach (ParametrosReporte::TIPOS as $tipo) {
            foreach (array_keys(Descargas::INFORMES) as $formato) {
                $consultas = [];
                $respuesta = $this->getJson(route('reportes.exportar', ['tipo' => $tipo, 'formato' => $formato, 'desde' => '2026-11-23', 'hasta' => '2026-11-01']))
                    ->assertUnprocessable()->assertJsonValidationErrors('hasta');
                $this->assertFalse($respuesta->headers->has('Content-Disposition'));
                $this->assertStringContainsString('La fecha inicial no puede ser posterior', $respuesta->json('errors.hasta.0'));
                $this->assertSame([], array_values(array_filter($consultas, fn ($sql) => preg_match('/^\s*(insert|update|delete|alter|create|drop)\b/i', $sql))));
                $this->assertSame([], array_values(array_filter($consultas, fn ($sql) => preg_match('/\bfrom "(ventas|pagos|detalle_pagos|atenciones|vacunaciones|productos)"/i', $sql))));
            }
        }
    }

    public function test_las_tres_pantallas_rechazan_fechas_invalidas_y_rangos_invertidos(): void
    {
        $this->ingresar();
        foreach (['reportes.index', 'reportes.vacunaciones', 'reportes.pacientes-atendidos'] as $ruta) {
            foreach ([['desde' => '2026-02-30', 'hasta' => '2026-03-01'], ['desde' => 'ayer'], ['hasta' => ['2026-11-01']], ['desde' => '2026-11-23', 'hasta' => '2026-11-01']] as $filtros) {
                $respuesta = $this->getJson(route($ruta, $filtros))->assertUnprocessable();
                $this->assertFalse($respuesta->headers->has('Content-Disposition'));
            }
        }
    }

    public function test_fechas_malformadas_no_generan_descargas(): void
    {
        $this->ingresar();
        foreach (ParametrosReporte::TIPOS as $tipo) {
            foreach (['2026-02-30', 'ayer', '0000-01-01', ['2026-11-01']] as $fecha) {
                $respuesta = $this->getJson(route('reportes.exportar', ['tipo' => $tipo, 'desde' => $fecha, 'hasta' => '2026-11-23']))
                    ->assertUnprocessable()->assertJsonValidationErrors('desde');
                $this->assertFalse($respuesta->headers->has('Content-Disposition'));
            }
        }
    }

    public function test_descarga_directa_web_redirige_a_formulario_seguro_y_muestra_error(): void
    {
        $this->ingresar();
        $respuesta = $this->get(route('reportes.exportar', ['tipo' => 'vacunaciones', 'desde' => '2026-11-23', 'hasta' => '2026-11-01']))
            ->assertRedirect(route('reportes.vacunaciones'))->assertSessionHasErrors('hasta');
        $this->assertFalse($respuesta->headers->has('Content-Disposition'));
        $this->get(route('reportes.vacunaciones'))->assertOk()->assertSee('La fecha inicial no puede ser posterior a la fecha final.');
    }

    public function test_rechaza_tipo_formato_y_filtros_invalidos_en_descarga_directa(): void
    {
        $this->ingresar();
        $this->getJson(route('reportes.exportar', ['tipo' => 'no_existe']))->assertNotFound();
        foreach (['exe', '', ['csv']] as $formato) {
            $this->getJson(route('reportes.exportar', ['tipo' => 'ventas', 'formato' => $formato]))->assertUnprocessable()->assertJsonValidationErrors('formato');
        }
        foreach ([['profesional' => -1], ['profesional' => 'abc'], ['paciente' => ['nombre']], ['vacuna' => str_repeat('x', 256)]] as $filtro) {
            $this->getJson(route('reportes.exportar', ['tipo' => 'vacunaciones'] + $filtro))->assertUnprocessable()->assertJsonValidationErrors(array_key_first($filtro));
            $this->getJson(route('reportes.vacunaciones', $filtro))->assertUnprocessable();
        }
        foreach ([['especie' => -1], ['tipo_atencion' => 'OTRO'], ['search' => ['nombre']], ['tipo' => 'ESTETICA', 'tipo_atencion' => 'CLINICA']] as $filtro) {
            $this->getJson(route('reportes.exportar', ['tipo' => 'pacientes_atendidos']).'?'.http_build_query($filtro))->assertUnprocessable();
        }
        $this->getJson(route('reportes.exportar', ['tipo' => 'ventas', 'vacuna' => 'Filtro ajeno']))->assertUnprocessable()->assertJsonValidationErrors('vacuna');
    }

    public function test_defaults_se_validan_tambien_cuando_solo_se_envia_una_fecha(): void
    {
        $this->ingresar();
        Carbon::setTestNow('2026-11-23 10:00:00');
        try {
            $this->getJson(route('reportes.exportar', ['tipo' => 'ventas', 'hasta' => '2026-10-01']))->assertUnprocessable()->assertJsonValidationErrors('hasta');
            $this->getJson(route('reportes.exportar', ['tipo' => 'ventas', 'desde' => '2026-12-01']))->assertUnprocessable()->assertJsonValidationErrors('hasta');
            foreach (['resumen' => '2026-11-01', 'vacunaciones' => '2026-08-23', 'pacientes_atendidos' => '2026-10-23'] as $tipo => $inicio) {
                [$desde, $hasta] = app(ParametrosReporte::class)->validar(Request::create('/'), $tipo);
                $this->assertSame($inicio, $desde->toDateString());
                $this->assertSame('2026-11-23', $hasta->toDateString());
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_dia_unico_y_fechas_omitidas_siguen_generando_todos_los_formatos(): void
    {
        $this->ingresar();
        foreach (ParametrosReporte::TIPOS as $tipo) {
            foreach (array_keys(Descargas::INFORMES) as $formato) {
                $respuesta = $this->get(route('reportes.exportar', ['tipo' => $tipo, 'formato' => $formato, 'desde' => '2026-11-01', 'hasta' => '2026-11-01']))->assertOk();
                $this->assertStringContainsString('attachment;', $respuesta->headers->get('Content-Disposition'));
                $contenido = $formato === 'csv' ? $respuesta->streamedContent() : $respuesta->getContent();
                $this->assertNotEmpty($contenido);
                if (in_array($formato, ['xlsx', 'docx'], true)) {
                    $this->assertStringStartsWith('PK', $contenido);
                }
            }
        }
        foreach (['reportes.index', 'reportes.vacunaciones', 'reportes.pacientes-atendidos'] as $ruta) {
            $this->get(route($ruta))->assertOk();
        }
    }

    public function test_no_permite_consultar_o_exportar_sin_permiso(): void
    {
        $this->getJson(route('reportes.exportar', ['tipo' => 'ventas']))->assertUnauthorized();
        $this->ingresar('TRANSPORTE');
        foreach (['reportes.index', 'reportes.vacunaciones', 'reportes.pacientes-atendidos'] as $ruta) {
            $this->getJson(route($ruta))->assertForbidden();
        }
        foreach (ParametrosReporte::TIPOS as $tipo) {
            $this->getJson(route('reportes.exportar', ['tipo' => $tipo]))->assertForbidden();
        }
    }

    public function test_servicio_ventas_rechaza_rango_invertido_antes_de_consultar(): void
    {
        $consultas = [];
        DB::listen(function (QueryExecuted $evento) use (&$consultas) {
            $consultas[] = $evento->sql;
        });
        try {
            app(ReporteVentas::class)->operaciones(Carbon::parse('2026-11-23'), Carbon::parse('2026-11-01'));
            $this->fail('Debe rechazar el rango');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('hasta', $e->errors());
            $this->assertSame([], $consultas);
        }
    }
}
