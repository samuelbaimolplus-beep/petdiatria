<?php

namespace App\Modulos\Reportes\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\Reportes\Jobs\ExportarReporte;
use App\Modulos\Reportes\Services\GeneradorReportesService;
use App\Modulos\Reportes\Services\ParametrosReporte;
use App\Support\Descargas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DisenadorReportesWebController extends Controller
{
    public function vistaPrevia(Request $request, GeneradorReportesService $reportes): JsonResponse
    {
        [$consulta, $columnas, $titulo] = $reportes->consultar($request->user(), $request->all());
        $pagina = $consulta->paginate(25);

        return response()->json([
            'titulo' => $titulo, 'columnas' => $columnas,
            'filas' => $pagina->getCollection()->map(fn ($fila) => array_values((array) $fila)),
            'total' => $pagina->total(), 'pagina' => $pagina->currentPage(), 'paginas' => $pagina->lastPage(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function opciones(Request $request, GeneradorReportesService $reportes): JsonResponse
    {
        $datos = $request->validate([
            'campo' => ['required', 'string', Rule::in(['especies.nombre', 'razas.nombre'])],
            'especie' => ['nullable', 'string', 'max:100'],
        ]);
        $filtros = [];
        if ($datos['campo'] === 'razas.nombre' && filled($datos['especie'] ?? null)) {
            $filtros[] = ['campo' => 'especies.nombre', 'operador' => 'eq', 'valor' => $datos['especie']];
        }
        [$consulta] = $reportes->consultar($request->user(), [
            'fuente' => 'pacientes', 'columnas' => [$datos['campo']], 'filtros' => $filtros,
        ]);
        $consulta->reorder()->whereNotNull($datos['campo'])->distinct()->orderBy('c0');

        return response()->json($consulta->limit(100)->get()->pluck('c0'))->header('Cache-Control', 'private, no-store');
    }

    public function exportar(Request $request, GeneradorReportesService $reportes): Response|JsonResponse
    {
        $formato = ParametrosReporte::formatoDinamico($request->all());
        [$consulta, $columnas, $titulo, $criterios] = $reportes->consultar($request->user(), $request->all());
        $limite = in_array($formato, ['png', 'jpg', 'pdf', 'docx'], true) ? 200 : 5000;
        $filas = $consulta->limit($limite + 1)->get()->map(fn ($fila) => array_values((array) $fila))->all();
        if (count($filas) > $limite) {
            if (config('queue.default') !== 'sync' && ! in_array($formato, ['png', 'jpg'], true)) {
                $id = (string) Str::uuid();
                $configuracion = $request->only(['fuente', 'columnas', 'agrupar', 'metrica', 'medida', 'orden', 'direccion', 'comparar', 'periodo', 'comparacion']);
                $configuracion['filtros'] = array_map(fn ($filtro) => Arr::only($filtro, ['campo', 'operador', 'valor']), $request->input('filtros', []));
                $tarea = new ExportarReporte($id, $request->user()->getKey(), $configuracion, $formato, $limite === 200 ? 1000 : 20000, now()->toDateString());
                $tarea->actualizar('pendiente');
                dispatch($tarea->onQueue('reportes'));

                return response()->json(['estado' => 'pendiente', 'titulo' => $titulo, 'url' => route('reportes.exportaciones.estado', $id, false)], 202);
            }
            throw ValidationException::withMessages(['formato' => "Este formato permite {$limite} filas por archivo. Acota el reporte con filtros."]);
        }
        $nombre = Str::slug($titulo).'-'.now()->toDateString();

        return Descargas::reporte($nombre, $titulo, $columnas, $filas, $formato, $criterios);
    }

    public function estado(Request $request, string $id): JsonResponse
    {
        $archivo = $this->exportacion($request, $id);
        $url = $archivo['estado'] === 'listo' ? route('reportes.exportaciones.archivo', $id, false) : null;

        return response()->json(['estado' => $archivo['estado'], 'url' => $url, 'mensaje' => $archivo['mensaje'] ?? null])
            ->header('Cache-Control', 'private, no-store');
    }

    public function archivo(Request $request, string $id, GeneradorReportesService $reportes): Response
    {
        $archivo = $this->exportacion($request, $id);
        abort_unless($archivo['estado'] === 'listo', 404);
        $configuracion = json_decode(Crypt::decryptString($archivo['configuracion']), true, flags: JSON_THROW_ON_ERROR);
        $reportes->consultar($request->user(), $configuracion);

        return response(Crypt::decryptString($archivo['contenido']), 200, [
            'Content-Type' => $archivo['tipo'], 'Content-Disposition' => $archivo['disposicion'],
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function exportacion(Request $request, string $id): array
    {
        $archivo = Cache::store('database')->get('reportes:exportacion:'.$id);
        abort_unless($archivo && $archivo['usuario'] === $request->user()->getKey(), 404);

        return $archivo;
    }
}
