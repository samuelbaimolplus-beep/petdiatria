<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

class VoiceCommandAIService
{
    public const ACCIONES = ['navegar', 'formulario', 'abrir_control', 'filtrar_pantalla', 'buscar', 'dictar', 'guardar_formulario', 'reporte', 'quitar_filtro', 'grafico', 'exportar', 'guardar_configuracion', 'consultar_citas', 'aclarar'];

    public function interpretar(string $texto, array $contexto): array
    {
        $correccion = VoiceVocabulary::requiereInterpretacion($texto);
        $segmento = $texto;
        if ($correccion) {
            $patron = '/\b(?:perdon|perdona|perdone|mejor|quise decir|quiero decir|en realidad|no era|rectifico|corrijo|correccion|sino|en vez de|olvida|olvidalo|pero|espera|esperate|digo|o sea|no)\b(?:\s*,\s*|\s+)(.+)$/i';
            if (preg_match($patron, VoiceVocabulary::normalizar($texto), $m) || preg_match('/(?:\.{2,}|…)\s*(.+)$/i', VoiceVocabulary::normalizar($texto), $m)) {
                $segmento = trim($m[1]);
            }
        }

        // Ambiguous "vacunas" without patient or report context requires clarification
        if ($this->esVacunasAmbiguo($texto) || $this->esVacunasAmbiguo($segmento)) {
            return $this->aclaracionVacunas();
        }

        // Unequivocal local deterministic interpretation (free, fast, 0 tokens)
        $local = $correccion ? null : app(VoiceVocabulary::class)->interpretar($texto, $contexto);
        if ($local) {
            return $local;
        }

        // AI interpretation when OpenAI is configured
        if (config('services.openai.key')) {
            $iaResultado = $this->interpretarConIA($texto, $contexto);
            if ($iaResultado !== null) {
                return $iaResultado;
            }
        }

        // When no AI or AI fails, safely resolve unequivocal corrections
        if ($correccion) {
            $seguro = app(VoiceVocabulary::class)->resolverCorreccionSegura($texto, $contexto);
            if ($seguro) {
                return $seguro;
            }
        }

        return $this->aclaracion();
    }

    public function esVacunasAmbiguo(string $texto): bool
    {
        $n = VoiceVocabulary::normalizar($texto);
        if (preg_match('/\b(?:de|del|para)\s+[a-z0-9]+/i', $n)) {
            return false;
        }
        if (preg_match('/\b(?:reporte|informe|estadistica|export|descarg)\w*/i', $n)) {
            return false;
        }
        return (bool) preg_match('/^(?:(?:quiero ver|muestrame|muestra|ver|abre|abrir|donde estan|donde esta|donde veo|quiero consultar)\s+)?(?:(?:las|sus)\s+)?vacunas[.!?]*$/', $n);
    }

    public function aclaracionVacunas(): array
    {
        return [
            'accion' => 'aclarar',
            'texto' => '¿Quieres el reporte de vacunaciones o las vacunas de una mascota? Para una mascota, indica su ficha: «abre vacunas de Luna».',
        ];
    }

    public function aclaracion(): array
    {
        return [
            'accion' => 'aclarar',
            'texto' => 'No puedo resolver esa frase con seguridad. Indica una sola acción y su destino, por ejemplo «abre clientes», «abre agenda de hoy» o «dime qué citas tengo hoy».',
        ];
    }

    private function interpretarConIA(string $texto, array $contexto): ?array
    {
        $cadena = ['type' => ['string', 'null']];
        $lista = ['type' => 'array', 'items' => ['type' => 'string']];
        $campos = [
            'accion' => ['type' => 'string', 'enum' => self::ACCIONES],
            'destino' => $cadena, 'fuente' => $cadena, 'texto' => $cadena, 'campo' => $cadena, 'periodo' => $cadena, 'comparacion' => $cadena,
            'columnas' => $lista, 'agrupar' => $lista, 'formatos' => $lista,
            'metrica' => $cadena, 'medida' => $cadena, 'orden' => $cadena, 'direccion' => $cadena,
            'comparar' => ['type' => ['boolean', 'null']],
            'filtros' => ['type' => 'array', 'items' => [
                'type' => 'object', 'additionalProperties' => false, 'required' => ['campo', 'operador', 'valor'],
                'properties' => ['campo' => ['type' => 'string'], 'operador' => ['type' => 'string'], 'valor' => ['type' => 'string']],
            ]],
        ];

        // Minimize context payload sent to OpenAI (privacy and token efficiency)
        $contextoMinimo = [
            'modulos' => $contexto['modulos'] ?? [],
            'formularios' => $contexto['formularios'] ?? [],
            'sinonimos_modulos' => $contexto['sinonimos_modulos'] ?? [],
            'consultas_citas' => $contexto['consultas_citas'] ?? [],
            'fuentes_reportes' => collect($contexto['reportes'] ?? [])->map(fn ($f) => $f['nombre'] ?? '')->all(),
            'formatos' => array_keys($contexto['formatos'] ?? []),
            'fuente_actual' => $contexto['fuente_actual'] ?? null,
            'campos_dictado' => $contexto['campos_dictado'] ?? [],
            'hoy' => $contexto['hoy'] ?? now('America/La_Paz')->toDateString(),
            'en_reportes' => $contexto['en_reportes'] ?? false,
        ];
        if (!empty($contexto['fuente_actual']) && isset($contexto['reportes'][$contexto['fuente_actual']]['campos'])) {
            $contextoMinimo['campos_fuente_actual'] = array_keys($contexto['reportes'][$contexto['fuente_actual']]['campos']);
        }

        try {
            $respuesta = Http::withToken(config('services.openai.key'))->acceptJson()->connectTimeout(5)->timeout(25)
                ->post('https://api.openai.com/v1/responses', [
                    'model' => config('services.openai.voice_model'),
                    'store' => false,
                    'max_output_tokens' => 900,
                    'instructions' => 'Interpreta una instrucción de Petdiatría en español. Devuelve una sola intención de interfaz. Usa únicamente los identificadores disponibles en el contexto. '
                        .'Lee la frase COMPLETA, incluidos sinónimos, errores menores de transcripción y autocorrecciones. La corrección final explícita sustituye lo anterior; nunca elijas por una palabra aislada. Si hay dos intenciones sin una corrección clara, pide aclaración. '
                        .'Clientes y mascotas comparten clientes.index; no existe un listado mascotas.index. Los sinónimos del contexto describen destinos reales, no autorizan destinos adicionales. '
                        .'Distingue navegar a la agenda (abre, muéstrame dónde están los turnos de hoy) de leer datos (dime qué turnos tengo hoy). Para leer citas de hoy usa consultar_citas con destino=hoy; para continuar la lectura usa destino=siguientes. Solo estas consultas están disponibles; para otras fechas o última cita sin identificador claro pide precisión. Nunca generes respuestas de citas: el servidor las consulta con permisos. '
                        .'Vacunas sin un reporte explícito o mascota identificada es ambiguo: pregunta si desea reporte de vacunaciones o carnet de una mascota. '
                        .'Si la instrucción es ambigua o solicita cobrar, escribir en la base, cancelar o eliminar, usa aclarar y escribe una explicación breve en texto. '
                        .'Si solicita guardar el formulario visible usa guardar_formulario para pedir confirmación en pantalla. '
                        .'Para filtros usa eq, ne, contains, starts, gt, lt, between, empty o in; las fechas son AAAA-MM-DD y los rangos se separan con coma. '
                        .'Para comparar un período con el anterior usa comparar=true y un filtro de fecha con between. '
                        .'Para gráficos usa bar, line, area, pie o doughnut en destino. Para quitar un filtro usa campo. '
                        .'Para exportar usa las extensiones permitidas; sin formato usa pdf. Descarga de reportes sin fuente significa destino=todos, nunca solo la fuente actual. Con fuente explícita usa fuente. '
                        .'Para agrupación temporal usa periodo=dia, semana o mes. Para abrir un formulario modal visible usa abrir_control y su etiqueta en texto. '
                        .'Para comparar con el mes calendario pasado usa comparacion=mes_anterior. '
                        .'Para dictar usa campo y texto. Para guardar una configuración usa texto como nombre. '
                        .'Los campos no mencionados son null o una lista vacía. No inventes registros, identificadores ni resultados.',
                    'input' => json_encode(['comando' => $texto, 'contexto' => $contextoMinimo], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'text' => ['format' => [
                        'type' => 'json_schema', 'name' => 'comando_petdiatria', 'strict' => true,
                        'schema' => ['type' => 'object', 'properties' => $campos, 'required' => array_keys($campos), 'additionalProperties' => false],
                    ]],
                ])->throw()->json();

            foreach ($respuesta['output'] ?? [] as $salida) {
                if (isset($salida['content'])) {
                    foreach ($salida['content'] as $contenido) {
                        if (($contenido['type'] ?? '') === 'output_text' && !empty($contenido['text'])) {
                            $res = json_decode($contenido['text'], true, flags: JSON_THROW_ON_ERROR);
                            if (is_array($res) && in_array($res['accion'] ?? '', self::ACCIONES, true)) {
                                return $res;
                            }
                        }
                    }
                }
                if (!empty($salida['text'])) {
                    $res = json_decode($salida['text'], true, flags: JSON_THROW_ON_ERROR);
                    if (is_array($res) && in_array($res['accion'] ?? '', self::ACCIONES, true)) {
                        return $res;
                    }
                }
            }
            if (!empty($respuesta['output_text'])) {
                $res = json_decode($respuesta['output_text'], true, flags: JSON_THROW_ON_ERROR);
                if (is_array($res) && in_array($res['accion'] ?? '', self::ACCIONES, true)) {
                    return $res;
                }
            }
            if (!empty($respuesta['choices'][0]['message']['content'])) {
                $res = json_decode($respuesta['choices'][0]['message']['content'], true, flags: JSON_THROW_ON_ERROR);
                if (is_array($res) && in_array($res['accion'] ?? '', self::ACCIONES, true)) {
                    return $res;
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    public function transcribir(UploadedFile $archivo): string
    {
        return Http::withToken(config('services.openai.key'))->acceptJson()->connectTimeout(5)->timeout(30)
            ->attach('file', $archivo->get(), 'voz.'.$archivo->extension())
            ->post('https://api.openai.com/v1/audio/transcriptions', [
                'model' => config('services.openai.transcription_model'), 'language' => 'es',
            ])->throw()->json('text') ?? '';
    }
}
