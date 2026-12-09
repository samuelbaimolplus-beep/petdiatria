<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\AgendaAtencion\Services\DuracionNoDeterminada;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\Integraciones\Services\FechaAgendaN8n;
use App\Modulos\Integraciones\Services\SolicitarRevisionDuracion;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PrepararReservaN8nController
{
    private const SELECCION = [
        'id_paciente' => ['required', 'integer', 'min:1'],
        'id_servicio' => ['required', 'integer', 'min:1'],
    ];

    public function preparar(Request $request, DuracionCita $duracion, FechaAgendaN8n $fechas): JsonResponse
    {
        $datos = $request->validate(self::SELECCION + [
            'id_raza' => ['sometimes', 'required', 'integer', 'min:1'],
            'peso_kg' => ['sometimes', 'required', 'numeric', 'decimal:0,3', 'between:0.001,9999.999'],
        ]);

        return DB::transaction(function () use ($request, $datos, $duracion, $fechas): JsonResponse {
            [$mascota, $servicio] = $this->seleccion($request, $datos, bloquear: true);
            if (isset($datos['id_raza']) && $mascota->id_raza === null) {
                $request->validate(['id_raza' => [Rule::exists('razas', 'id_raza')->where('id_especie', $mascota->id_especie)]], [
                    'id_raza.exists' => 'Selecciona una raza del catálogo de la especie de tu mascota.',
                ]);
            }

            $declarados = array_intersect_key($datos, array_flip(['id_raza', 'peso_kg']));
            if ($mascota->id_raza !== null) {
                unset($declarados['id_raza']);
            }
            if ($declarados !== []) {
                $mascota->datosReserva()->updateOrCreate([], $declarados);
            }

            $respuesta = [
                'mascota' => $mascota->nombre,
                'servicio' => $servicio->nombre,
                'modalidad' => $servicio->modalidad_reserva_n8n,
                'fecha_opciones' => $fechas->opciones(),
            ];
            if ($servicio->modalidad_reserva_n8n === 'PRESENCIAL') {
                return response()->json($respuesta + ['estado' => 'RECEPCION']);
            }

            try {
                $minutos = $duracion->calcular($mascota->getKey(), [$servicio->getKey()], usarDeclarados: true)[$servicio->getKey()];
            } catch (DuracionNoDeterminada $e) {
                if ($e->dato === 'peso_kg') {
                    return response()->json($respuesta + ['estado' => 'DATOS_REQUERIDOS', 'dato' => 'peso_kg']);
                }
                if ($e->dato === 'id_raza') {
                    $razas = Raza::where('id_especie', $mascota->id_especie)->orderBy('nombre')->orderBy('id_raza')->get(['id_raza', 'nombre']);
                    if ($razas->isNotEmpty()) {
                        return response()->json($respuesta + ['estado' => 'DATOS_REQUERIDOS', 'dato' => 'id_raza', 'razas' => $razas]);
                    }
                }

                return response()->json($respuesta + ['estado' => 'RECEPCION']);
            }

            return response()->json($respuesta + [
                'estado' => 'LISTA', 'duracion_minutos' => $minutos,
                'precio_estimado' => $servicio->tarifasEspecie->firstWhere('id_especie', $mascota->id_especie)?->precio ?? $servicio->precio_base,
            ]);
        }, 3);
    }

    public function fecha(Request $request, FechaAgendaN8n $fechas): JsonResponse
    {
        $datos = $request->validate(['fecha' => ['required', 'string', 'max:10']]);

        return response()->json(['fecha' => $fechas->interpretar($datos['fecha'])->toDateString()]);
    }

    public function recepcion(Request $request, FechaAgendaN8n $fechas, SolicitarRevisionDuracion $revision): JsonResponse
    {
        $datos = $request->validate(self::SELECCION + [
            'fecha' => ['required', 'date_format:Y-m-d'],
            'coordinar_horario' => ['sometimes', 'boolean'],
        ]);
        [$mascota, $servicio] = $this->seleccion($request, $datos);
        $fecha = $fechas->interpretar($datos['fecha'])->toDateString();
        $contactos = $revision->registrar($mascota, [$servicio->getKey()], $fecha, $request->header('X-Petdiatria-Canal'),
            coordinarHorario: (bool) ($datos['coordinar_horario'] ?? false),
        );

        return response()->json([
            'estado' => 'REVISION_RECEPCION',
            'id_contactos' => $contactos,
            'message' => 'Recepción revisará la solicitud. Todavía no hay un horario reservado.',
        ], 202);
    }

    /** @return array{Paciente, Servicio} */
    private function seleccion(Request $request, array $datos, bool $bloquear = false): array
    {
        /** @var Propietario $propietario */
        $propietario = $request->attributes->get('propietario_n8n');
        $mascota = $propietario->pacientes()->where('estado', 'ACTIVO')
            ->when($bloquear, fn ($query) => $query->lockForUpdate())->findOrFail($datos['id_paciente']);

        return [$mascota, Servicio::where('estado', 'ACTIVO')->findOrFail($datos['id_servicio'])];
    }
}
