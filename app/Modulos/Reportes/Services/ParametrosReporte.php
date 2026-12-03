<?php

namespace App\Modulos\Reportes\Services;

use App\Support\Descargas;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ParametrosReporte
{
    public const FECHA = ['string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'];

    public const TIPOS = ['ventas', 'ingresos', 'atenciones', 'inventario', 'vacunaciones', 'pacientes_atendidos'];

    /** Valida antes de consultar datos o preparar una respuesta, incluso si es streaming. */
    public function validar(Request $request, string $tipo, bool $exportar = false): array
    {
        abort_unless(Auth::user()?->canAccessModule('reportes'), 403, 'No tienes permisos para acceder a los reportes.');
        abort_unless(in_array($tipo, $exportar ? self::TIPOS : ['resumen', 'vacunaciones', 'pacientes_atendidos'], true), 404, 'El tipo de reporte solicitado no está disponible.');

        $ahora = Carbon::now();
        $inicioPredeterminado = match ($tipo) {
            'vacunaciones' => $ahora->copy()->subMonths(3),
            'pacientes_atendidos' => $ahora->copy()->subMonths(1),
            default => $ahora->copy()->startOfMonth(),
        };
        $datos = $request->all();
        foreach (['desde' => $inicioPredeterminado->toDateString(), 'hasta' => $ahora->toDateString()] as $campo => $predeterminado) {
            if (($datos[$campo] ?? null) === null || $datos[$campo] === '') {
                $datos[$campo] = $predeterminado;
            }
        }
        $reglas = [
            'desde' => ['bail', 'required', 'date', ...self::FECHA],
            'hasta' => ['bail', 'required', 'date', ...self::FECHA],
            'formato' => ['sometimes', 'required', 'string', Rule::in(array_keys(Descargas::INFORMES))],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
        if (in_array($tipo, ['vacunaciones', 'pacientes_atendidos'], true)) {
            $reglas['profesional'] = ['nullable', 'integer', 'exists:profesionales,id_persona'];
        }
        if ($tipo === 'vacunaciones') {
            foreach (['paciente', 'cliente', 'vacuna'] as $campo) {
                $reglas[$campo] = ['nullable', 'string', 'max:255'];
            }
        }
        if ($tipo === 'pacientes_atendidos') {
            $reglas['especie'] = ['nullable', 'integer', 'exists:especies,id_especie'];
            $reglas['search'] = ['nullable', 'string', 'max:255'];
            $reglas['tipo'] = ['nullable', 'string', Rule::in(['URGENCIA', 'REGULAR', 'CLINICA', 'ESTETICA'])];
            $reglas['tipo_atencion'] = $reglas['tipo'];
        }
        // No aceptar filtros conocidos de otro informe que acabarían siendo ignorados.
        foreach (['profesional', 'especie', 'search', 'paciente', 'cliente', 'vacuna', 'tipo', 'tipo_atencion'] as $campo) {
            $reglas[$campo] ??= ['prohibited'];
        }
        $destino = route(match ($tipo) {
            'vacunaciones' => 'reportes.vacunaciones',
            'pacientes_atendidos' => 'reportes.pacientes-atendidos',
            default => 'reportes.index',
        });
        $validator = Validator::make($datos, $reglas, [
            'desde.date' => 'La fecha inicial debe ser una fecha válida.',
            'hasta.date' => 'La fecha final debe ser una fecha válida.',
            'desde.date_format' => 'La fecha inicial debe ser una fecha válida con formato AAAA-MM-DD.',
            'hasta.date_format' => 'La fecha final debe ser una fecha válida con formato AAAA-MM-DD.',
            'formato.in' => 'El formato de exportación solicitado no es compatible.',
            '*.prohibited' => 'El filtro :attribute no corresponde al reporte seleccionado.',
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($destino);
        }
        $validados = $validator->validated();
        $desde = Carbon::parse($validados['desde'])->startOfDay();
        $hasta = Carbon::parse($validados['hasta'])->endOfDay();
        try {
            self::validarRango($desde, $hasta);
        } catch (ValidationException $e) {
            throw $e->redirectTo($destino);
        }

        if ($tipo === 'pacientes_atendidos') {
            if (! empty($validados['tipo']) && ! empty($validados['tipo_atencion']) && $validados['tipo'] !== $validados['tipo_atencion']) {
                throw ValidationException::withMessages(['tipo_atencion' => 'Los filtros de tipo de atención deben coincidir.'])->redirectTo($destino);
            }
            $validados['tipo'] = $validados['tipo_atencion'] = ($validados['tipo_atencion'] ?? null) ?: ($validados['tipo'] ?? null);
        }
        $request->merge($validados);

        return [$desde, $hasta];
    }

    public static function validarRango(CarbonInterface|string $desde, CarbonInterface|string $hasta, string $campo = 'hasta'): void
    {
        $desde = is_string($desde) ? Carbon::parse($desde) : $desde;
        $hasta = is_string($hasta) ? Carbon::parse($hasta) : $hasta;
        if ($desde->copy()->startOfDay()->greaterThan($hasta->copy()->startOfDay())) {
            throw ValidationException::withMessages([$campo => 'La fecha inicial no puede ser posterior a la fecha final.']);
        }
    }

    public static function predefinido(Request $request, string $tipo, bool $exportar = false): array
    {
        [$desde, $hasta] = app(self::class)->validar($request, $tipo, $exportar);
        return [$desde, $hasta, $request->all()];
    }
    public static function formatoDinamico(array $entrada): string
    {
        return Validator::make($entrada, [
            'formato' => ['required', 'string', Rule::in(array_keys(Descargas::formatosReporte()))],
        ])->validate()['formato'];
    }
}
