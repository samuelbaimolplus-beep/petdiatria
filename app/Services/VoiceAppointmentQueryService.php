<?php

namespace App\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Cita;
use Carbon\CarbonImmutable;

/** Read-only answers, built locally. No appointment data is sent to an AI provider. */
class VoiceAppointmentQueryService
{
    private const ZONA = 'America/La_Paz';
    private const NUMEROS = [
        'cero' => 0, 'un' => 1, 'uno' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4,
        'cinco' => 5, 'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9,
        'diez' => 10, 'once' => 11, 'doce' => 12, 'trece' => 13, 'catorce' => 14,
        'quince' => 15, 'dieciseis' => 16, 'diecisiete' => 17, 'dieciocho' => 18, 'diecinueve' => 19,
        'veinte' => 20, 'veintiun' => 21, 'veintiuno' => 21, 'veintidos' => 22, 'veintitres' => 23,
        'veinticuatro' => 24, 'veinticinco' => 25, 'veintiseis' => 26, 'veintisiete' => 27,
        'veintiocho' => 28, 'veintinueve' => 29, 'treinta' => 30, 'cuarenta' => 40,
        'cincuenta' => 50, 'sesenta' => 60, 'setenta' => 70, 'ochenta' => 80, 'noventa' => 90,
        'cien' => 100, 'ciento' => 100, 'doscientos' => 200, 'trescientos' => 300,
        'cuatrocientos' => 400, 'quinientos' => 500, 'seiscientos' => 600,
        'setecientos' => 700, 'ochocientos' => 800, 'novecientos' => 900,
    ];

    public function reconocer(string $texto): ?array
    {
        $n = trim(VoiceVocabulary::normalizar($texto), " .!?¿¡");
        if (preg_match('/^(?:(?:dime|lee|leeme|cuentame|consulta)\s+)?(?:que (?:citas|turnos) (?:tengo|hay)(?: para)? hoy|(?:mis |las )?(?:citas|turnos) (?:de |para )?hoy)(?: por favor)?$/', $n)) {
            return ['tipo' => 'hoy'];
        }
        // Vosk may omit the final "hoy". A personal/read question still asks for an answer,
        // not navigation; state the date in the answer so this default is explicit.
        if (preg_match('/^(?:(?:dime|lee|leeme|cuentame)\s+)?(?:que (?:citas|turnos) (?:tengo|hay)|mis (?:citas|turnos)|las (?:citas|turnos) que tengo)(?: (?:para )?(?:el dia de )?hoy)?(?: por favor)?$/', $n)
            || preg_match('/^(?:dime|lee|leeme|cuentame) (?:las )?(?:citas|turnos)(?: (?:de |para )?(?:el dia de )?hoy)?(?: por favor)?$/', $n)) {
            return ['tipo' => 'hoy'];
        }
        if (preg_match('/^(?:(?:dime|lee|leeme)\s+)?(?:las )?siguientes (?:citas|turnos)(?: de hoy)?$/', $n)) return ['tipo' => 'hoy', 'continuar' => true];
        if (preg_match('/^(?:(?:dime|lee|leeme|cuentame|consulta)\s+)?(?:cual (?:es|fue) )?(?:la )?ultima cita (?:(?:del|de la|de|para el|para la) )?(?:paciente|mascota)(?:\s+(?:con el numero|con el codigo|con numero|con codigo|con id|con el|numero|codigo|id|con))?\s*(.*)$/', $n, $m)) {
            return ['tipo' => 'ultima', 'paciente' => $this->identificador($m[1])];
        }
        if (preg_match('/\b(?:citas?|turnos?)\b/', $n) && preg_match('/^(?:dime|lee|leeme|cuentame|que|cuales|quiero saber|quiero escuchar)\b/', $n)) return ['tipo' => 'aclarar'];
        return null;
    }

    private function identificador(string $texto): ?int
    {
        $texto = trim(preg_replace('/\s+por favor$/', '', $texto), ' #');
        if (preg_match('/^\d+(?:[ -]+\d+)*$/', $texto)) {
            $numero = preg_replace('/[ -]/', '', $texto);
        } else {
            $palabras = explode(' ', $texto);
            $grupos = [];
            $grupo = null;
            $miles = 0;
            foreach ($palabras as $i => $palabra) {
                if ($palabra === 'y') {
                    if ($grupo === null || $grupo % 10 !== 0 || ($grupo % 100) < 30 || !isset(self::NUMEROS[$palabras[$i + 1] ?? '']) || self::NUMEROS[$palabras[$i + 1]] > 9) return null;
                    continue;
                }
                if ($palabra === 'mil') {
                    if ($miles || count($grupos)) return null;
                    $miles = ($grupo ?? 1) * 1000;
                    $grupo = null;
                    continue;
                }
                if (!isset(self::NUMEROS[$palabra])) return null;
                $valor = self::NUMEROS[$palabra];
                $unir = $grupo !== null && (($grupo >= 100 && $grupo % 100 === 0 && $valor < 100) || ($grupo >= 30 && $grupo % 10 === 0 && $valor > 0 && $valor < 10));
                if ($unir) $grupo += $valor;
                else {
                    if ($grupo !== null) $grupos[] = (string) $grupo;
                    $grupo = $valor;
                }
            }
            if ($grupo !== null) $grupos[] = (string) $grupo;
            if ($miles && count($grupos) > 1) return null;
            $numero = $miles ? (string) ($miles + (int) ($grupos[0] ?? 0)) : implode('', $grupos);
        }
        return ctype_digit($numero) && strlen($numero) <= 10 && (int) $numero > 0 && (int) $numero <= 2147483647 ? (int) $numero : null;
    }

    public function responder(Usuario $usuario, array $consulta, ?int $pagina = null): array
    {
        abort_unless($usuario->canAccessModule('citas'), 403, 'No tienes permisos para consultar la agenda.');
        if ($consulta['tipo'] === 'aclarar') return $this->respuesta(['Puedo leerte las citas de hoy o la última cita de un paciente por su identificador. Di «dime qué citas tengo hoy» o «dime la última cita del paciente 6274».']);
        if ($consulta['tipo'] === 'ultima' && !$consulta['paciente']) {
            return $this->respuesta(['Indica el identificador exacto del paciente. Por ejemplo: última cita del paciente 6274, o seis dos setenta y cuatro.']);
        }
        $query = Cita::query()->with(['paciente', 'servicios']);
        $propia = $usuario->hasRole(['VETERINARIO', 'SPA', 'ESTETICO']) && !$usuario->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR', 'RECEPCION']);
        if ($propia) $query->where('id_profesional', $usuario->id_persona ?: -1);
        $ahora = CarbonImmutable::now(self::ZONA);
        // citas.fecha_hora_inicio is a local wall-clock datetime, as in the agenda forms.
        if ($consulta['tipo'] === 'hoy') {
            $query->where('fecha_hora_inicio', '>=', $ahora->startOfDay()->format('Y-m-d H:i:s'))
                ->where('fecha_hora_inicio', '<', $ahora->addDay()->startOfDay()->format('Y-m-d H:i:s'));
            if (!empty($consulta['continuar']) && !$pagina) return $this->respuesta(['Primero di «dime qué citas tengo hoy» para comenzar la lectura.']);
            $pagina = !empty($consulta['continuar']) ? $pagina : 1;
            $citas = $query->orderBy('fecha_hora_inicio')->orderBy('id_cita')->paginate(5, ['*'], 'page', $pagina);
            if ($citas->isEmpty()) return $this->respuesta([$citas->total() ? 'No hay más citas en esta lectura. Puedes volver a pedir las citas de hoy.' : 'No hay citas '.($propia ? 'asignadas a ti' : 'en la agenda').' para hoy, '.$ahora->format('d/m/Y').'.']);
            $frases = [($citas->currentPage() === 1 ? 'Hoy, '.$ahora->format('d/m/Y').', hay '.$citas->total().' '.($citas->total() === 1 ? 'cita' : 'citas').($propia ? ' en tu agenda.' : ' en la agenda de la clínica.') : 'Siguientes citas de hoy.')];
            foreach ($citas as $cita) $frases[] = $this->resumir($cita, $usuario, false);
            if ($citas->hasMorePages()) $frases[] = 'Puedes decir «siguientes citas» para continuar.';
            return $this->respuesta($frases, $citas->hasMorePages() ? $pagina + 1 : null);
        }
        $cita = $query->where('id_paciente', $consulta['paciente'])
            ->where('fecha_hora_inicio', '<=', $ahora->format('Y-m-d H:i:s'))
            ->orderByDesc('fecha_hora_inicio')->orderByDesc('id_cita')->first();
        if (!$cita) return $this->respuesta(['No hay citas pasadas '.($propia ? 'en tu agenda ' : '').'para el paciente '.$consulta['paciente'].'.']);
        return $this->respuesta([$this->resumir($cita, $usuario, true)]);
    }

    private function resumir(Cita $cita, Usuario $usuario, bool $ultima): string
    {
        // Read the stored wall-clock value explicitly in Bolivia even if PHP runs in UTC.
        $fecha = CarbonImmutable::parse($cita->getRawOriginal('fecha_hora_inicio'), self::ZONA);
        $cabecera = ($ultima ? 'Última cita de ' : '').($cita->paciente?->nombre ?: 'Paciente '.$cita->id_paciente)
            .($ultima ? ', el '.$fecha->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY') : '').', a las '.$fecha->format('H:i').'.';
        $estado = ['PENDIENTE' => 'pendiente', 'PROGRAMADA' => 'programada', 'CONFIRMADA' => 'confirmada', 'EN_ATENCION' => 'en atención', 'COMPLETADA' => 'completada', 'FINALIZADA' => 'finalizada', 'CANCELADA' => 'cancelada', 'INASISTENCIA' => 'inasistencia', 'NO_ASISTIO' => 'inasistencia'][$cita->estado] ?? 'sin estado confirmado';
        $programados = $cita->servicios->pluck('nombre')->filter()->unique()->implode(', ');
        if (in_array($cita->estado, ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO'], true)) {
            return $cabecera.' Estado: '.$estado.'. '.($programados ? 'Servicios programados: '.$programados.'. ' : '').'No se confirma su realización.';
        }
        $realizados = collect();
        if ($usuario->canAccessModule('atenciones')) {
            $realizados = $cita->atenciones()->where('id_paciente', $cita->id_paciente)->terminadas()
                ->with('atencionServicios.servicio')->get()->flatMap(fn (Atencion $a) => $a->atencionServicios->pluck('servicio.nombre'))->filter()->unique();
        }
        if ($realizados->isNotEmpty()) return $cabecera.' Estado: '.$estado.'. Servicios registrados en atención terminada: '.$realizados->implode(', ').'.';
        return $cabecera.' Estado: '.$estado.'. '.($programados ? 'Servicios programados: '.$programados.'.' : 'Sin servicios registrados en la cita.')
            .($ultima ? ' No hay confirmación de servicios realizados disponible para tu cuenta.' : '');
    }

    private function respuesta(array $frases, ?int $siguiente = null): array
    {
        return ['accion' => 'responder', 'texto' => implode(' ', $frases), 'fragmentos' => $frases, 'siguiente_pagina_citas' => $siguiente];
    }
}
