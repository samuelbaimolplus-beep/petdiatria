<?php

namespace App\Services;

use Illuminate\Support\Str;

/** Deterministic vocabulary. Every destination is checked against the user's catalog. */
class VoiceVocabulary
{
    public const MODULOS = [
        'dashboard' => ['inicio', 'panel principal', 'resumen'],
        'citas.index' => ['agenda', 'citas', 'calendario', 'turnos'],
        'clientes.index' => ['clientes', 'mascotas', 'propietarios', 'pacientes'],
        'atenciones.index' => ['atenciones', 'consultas', 'atencion'],
        'historial.index' => ['historial', 'historia clinica', 'historias clinicas'],
        'cirugias.index' => ['cirugias', 'quirofano'],
        'internaciones.index' => ['internaciones', 'internacion', 'hospitalizacion'],
        'profesionales.index' => ['profesionales', 'veterinarios', 'personal medico'],
        'domicilios.index' => ['domicilios', 'visitas', 'traslados', 'estetica a domicilio'],
        'domicilios.unidades.index' => ['unidades moviles', 'vehiculos', 'transporte'],
        'recordatorios.index' => ['recordatorios', 'avisos'],
        'caja.index' => ['caja', 'cobros', 'pagos', 'ingresos', 'movimientos de caja'],
        'caja.cobro' => ['nuevo cobro', 'cobrar'], 'caja.cierre' => ['cierre de caja', 'arqueo'],
        'caja.cargos' => ['cargos', 'tarifas de caja'], 'caja.deudas' => ['deudas', 'saldos pendientes'],
        'caja.paypal.create' => ['paypal', 'pago en linea'],
        'inventario.index' => ['inventario', 'medicamentos', 'insumos', 'productos veterinarios'],
        'inventario.alertas' => ['alertas de inventario', 'stock bajo', 'productos con stock bajo'],
        'inventario.lotes.index' => ['lotes', 'vencimientos', 'productos proximos a vencer'],
        'inventario.movimientos' => ['movimientos medicos', 'movimientos de inventario'],
        'petshop.index' => ['pet shop', 'petshop', 'tienda', 'productos'],
        'petshop.movimientos' => ['movimientos del pet shop', 'movimientos de tienda'],
        'petshop.ventas' => ['ventas', 'historial de ventas'],
        'compras.index' => ['compras'], 'compras.proveedores' => ['proveedores'],
        'servicios.index' => ['servicios', 'tarifas'], 'paquetes.index' => ['paquetes', 'combos', 'ofertas'],
        'catalogo.especies-razas' => ['especies', 'razas', 'especies y razas'],
        'reportes.index' => ['reportes', 'informes', 'estadisticas'],
        'reportes.vacunaciones' => ['vacunaciones', 'vacunas', 'reporte de vacunaciones', 'reporte de vacunas'],
        'reportes.pacientes-atendidos' => ['pacientes atendidos'],
        'usuarios.index' => ['usuarios', 'roles', 'permisos'], 'usuarios.accesos' => ['accesos', 'control de accesos'],
        'usuarios.auditoria' => ['auditoria', 'bitacora'], 'configuracion.index' => ['configuracion', 'ajustes'],
        'configuracion.plantillas' => ['plantillas', 'plantillas de correo'],
        'perfil.index' => ['mi perfil', 'mi cuenta', 'seguridad de mi cuenta'],
        'notificaciones.index' => ['notificaciones'],
        'citas.disponibilidad' => ['disponibilidad', 'horarios disponibles'],
    ];

    public const FORMULARIOS = [
        'consulta' => ['consulta', 'atencion', 'atencion clinica'], 'estetica' => ['estetica', 'bano', 'peluqueria'],
        'domicilio' => ['visita', 'domicilio', 'solicitud a domicilio'], 'mascota' => ['mascota', 'paciente'],
        'servicio' => ['servicio'], 'compra' => ['compra'], 'recordatorio' => ['recordatorio'],
        'producto' => ['medicamento', 'insumo'], 'petshop' => ['producto', 'producto de tienda'],
        'paquete' => ['paquete', 'combo'],
    ];

    public static function normalizar(string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($texto))));
    }

    /** Corrections and competing intentions must be interpreted as a whole. */
    public static function requiereInterpretacion(string $texto): bool
    {
        $n = self::normalizar($texto);
        return (bool) preg_match('/\b(perdon|perdona|perdone|mejor|quise decir|quiero decir|en realidad|no era|rectifico|corrijo|correccion|sino|en vez de|olvida|olvidalo|pero|espera|esperate|digo|o sea)\b|\bno\b|\.{2,}|…/', $n);
    }

    public function interpretar(string $texto, array $contexto): ?array
    {
        $n = self::normalizar($texto);
        $catalogo = $contexto['reportes'];
        // Downloads deliberately take precedence over navigation and the current report.
        if (preg_match('/\b(descarg\w*|export\w*|bajame|baja)\b/', $n)) {
            $formatos = [];
            foreach (array_keys($contexto['formatos']) as $formato) {
                if (preg_match('/\b'.preg_quote($formato, '/').'\b/', $n)) $formatos[] = $formato;
            }
            foreach (['excel' => 'xlsx', 'word' => 'docx', 'imagen' => 'png', 'texto' => 'txt'] as $alias => $formato) {
                if (str_contains($n, $alias) && isset($contexto['formatos'][$formato])) $formatos[] = $formato;
            }
            if (! $formatos) $formatos = ['pdf'];
            // Unknown explicit formats must not silently become PDF.
            if (preg_match('/\b(?:en|formato)\s+(\w+)\s*$/', $n, $f) && ! in_array($f[1], array_merge(array_keys($contexto['formatos']), ['excel', 'word', 'imagen', 'texto']), true)) {
                return ['accion' => 'aclarar', 'texto' => 'Ese formato no está disponible. Puedes pedir PDF, Excel, Word o CSV.'];
            }
            $fuente = $this->fuente($n, $catalogo);
            if (! $fuente && preg_match('/\b(?:reportes?|informes?)(?:\s+(?:de|del|sobre))\s+/', $n)) {
                return ['accion' => 'aclarar', 'texto' => 'No encuentro esa fuente entre tus reportes autorizados. Di «descárgame todos los reportes» o indica una fuente disponible.'];
            }
            $todos = ! $fuente && (preg_match('/\b(reportes|informes|todo|todos)\b/', $n));
            $fuente ??= $todos ? null : ($contexto['fuente_actual'] ?? null);
            if (! $todos && ! $fuente) return ['accion' => 'aclarar', 'texto' => 'Indica la fuente del reporte o pide todos los reportes.'];
            return ['accion' => 'exportar', 'fuente' => $fuente, 'destino' => $todos ? 'todos' : null, 'formatos' => array_values(array_unique($formatos))];
        }
        if (preg_match('/^(?:abre|abrir|busca|buscar|buscame|ve a|ir a)\s+(?:(?:los|el)\s+)?(?:reportes?|informes?)[.!?]*$/', $n)) {
            return ['accion' => 'navegar', 'destino' => 'reportes.index'];
        }
        if (preg_match('/^(?:nuev[oa]|crea|crear|registra|registrar|abre (?:un|una|el formulario de))\s+(?:un[ao]?\s+)?(.+?)[.!?]*$/', $n, $m)) {
            foreach (self::FORMULARIOS as $id => $alias) {
                if (in_array($m[1], $alias, true)) return ['accion' => 'formulario', 'destino' => $id];
            }
            if (in_array($m[1], ['cita', 'cliente', 'propietario', 'usuario', 'rol', 'profesional', 'cirugia', 'internacion', 'proveedor', 'especie', 'raza', 'lote', 'unidad', 'vehiculo', 'bloqueo', 'egreso'], true)) {
                return ['accion' => 'abrir_control', 'texto' => $m[1]];
            }
        }
        $nombreModulo = preg_replace('/^(?:(?:abre|abrir|muestra|muestrame|mostrar|ve a|ir a|vamos a|donde estan|donde esta|muestrame donde estan|donde ver|donde puedo ver|donde veo|quiero ver|ver)\s+)(?:(?:el|la|los|las)\s+)?/', '', rtrim($n, '.!?'));
        foreach (self::MODULOS as $ruta => $alias) {
            if (in_array($nombreModulo, $alias, true)) return ['accion' => 'navegar', 'destino' => $ruta, 'texto' => $n];
        }
        if (preg_match('/^(?:abre |abrir |busca |buscar )?(?:el |la )?(historial|ficha|vacunas) de (.+)$/iu', trim($texto), $m)) {
            return ['accion' => 'buscar', 'texto' => $m[2], 'destino' => self::normalizar($m[1])];
        }
        if (preg_match('/^(?:busca|buscar|buscame|encuentra)\s+(.+)$/iu', trim($texto), $m)) {
            return ['accion' => 'buscar', 'texto' => preg_replace('/^(?:la ficha de|el registro de)\s+/iu', '', $m[1])];
        }
        if (preg_match('/^(?:guarda|guardar|graba)(?: el formulario| los cambios)?[.!?]*$/', $n)) return ['accion' => 'guardar_formulario'];

        $fuente = $this->fuente($n, $catalogo) ?? ($contexto['fuente_actual'] ?? null);
        if ($fuente && (preg_match('/\b(reporte|informe|compara|comparar|agrupa|agrupar|grafico|este mes|esta semana)\b/', $n) || ($contexto['en_reportes'] ?? false))) {
            $campos = $catalogo[$fuente]['campos'];
            $fecha = collect($campos)->filter(fn ($c) => $c[1] === 'fecha')->keys()->first();
            $comando = ['accion' => 'reporte', 'fuente' => $fuente];
            if (str_contains($n, 'compara')) $comando['comparar'] = true;
            if (str_contains($n, 'compara') && str_contains($n, 'mes pasado')) {
                $comando['comparacion'] = 'mes_anterior';
                $comando['filtros'] = $fecha ? [['campo' => $fecha, 'operador' => 'between', 'valor' => now()->startOfMonth()->toDateString().','.now()->endOfMonth()->toDateString()]] : [];
            }
            if (preg_match('/\b(semana|mes|dia)\b/', $n, $m) && str_contains($n, 'agrup') && $fecha) {
                $comando += ['agrupar' => [$fecha], 'metrica' => 'count', 'periodo' => $m[1]];
            }
            if (preg_match('/grafico (?:de )?(barras|lineas|area|circular|pastel|dona)/', $n, $m)) {
                return $comando + ['destino' => ['barras' => 'bar', 'lineas' => 'line', 'area' => 'area', 'circular' => 'pie', 'pastel' => 'pie', 'dona' => 'doughnut'][$m[1]], 'agrupar' => $fecha ? [$fecha] : [], 'metrica' => 'count', 'texto' => 'grafico'];
            }
            $rango = $this->rango($n);
            if ($rango && $fecha) $comando['filtros'] = [['campo' => $fecha, 'operador' => 'between', 'valor' => implode(',', $rango)]];
            $filtros = $comando['filtros'] ?? [];
            foreach (['pendientes' => 'PENDIENTE', 'pendiente' => 'PENDIENTE', 'en curso' => 'EN_CURSO', 'canceladas' => 'CANCELADA', 'finalizadas' => 'FINALIZADA', 'activos' => 'ACTIVO', 'inactivos' => 'INACTIVO'] as $alias => $valor) {
                if (str_contains($n, $alias) && ($campo = collect(array_keys($campos))->first(fn ($c) => str_ends_with($c, '.estado')))) {
                    $filtros[] = ['campo' => $campo, 'operador' => 'eq', 'valor' => $valor]; break;
                }
            }
            foreach (['efectivo', 'tarjeta', 'transferencia', 'paypal', 'qr'] as $metodo) {
                if (str_contains($n, $metodo) && isset($campos['metodos_pago.nombre'])) $filtros[] = ['campo' => 'metodos_pago.nombre', 'operador' => 'contains', 'valor' => $metodo];
            }
            if ($filtros) $comando['filtros'] = $filtros;
            if (count($comando) > 2 || preg_match('/\b(reporte|informe)\b/', $n)) return $comando;
        }
        // Only complete, bounded navigation phrases use the free local shortcut.
        // A word inside an open-ended sentence is not evidence of its intention.
        $candidatos = [];
        foreach (self::MODULOS as $ruta => $alias) {
            foreach ($alias as $nombre) {
                if (preg_match('/^(?:(?:abre|abrir|muestra|muestrame|mostrar|ve a|ir a|vamos a|donde estan|donde esta|muestrame donde estan|donde ver|donde puedo ver|donde veo|quiero ver|ver)\s+(?:(?:el|la|los|las)\s+)?)?'.preg_quote($nombre, '/').'(?: de (?:hoy|manana|ayer)| en curso| pendientes| este mes| esta semana)?[.!?]*$/', $n)) $candidatos[] = [$ruta, strlen($nombre)];
            }
        }
        usort($candidatos, fn ($a, $b) => $b[1] <=> $a[1]);
        if ($candidatos) {
            return ['accion' => 'navegar', 'destino' => $candidatos[0][0], 'texto' => $n];
        }
        if (preg_match('/^(?:hoy|manana|ayer|este mes|esta semana|desde \d{4}-\d{2}-\d{2} hasta \d{4}-\d{2}-\d{2})$/', $n) && $this->rango($n)) return ['accion' => 'filtrar_pantalla', 'texto' => $n];
        return null;
    }

    public function resolverCorreccionSegura(string $texto, array $contexto): ?array
    {
        $n = self::normalizar($texto);
        $patron = '/\b(?:perdon|perdona|perdone|mejor|quise decir|quiero decir|en realidad|no era|rectifico|corrijo|correccion|sino|en vez de|olvida|olvidalo|pero|espera|esperate|digo|o sea|no)\b(?:\s*,\s*|\s+)(.+)$/i';
        if (!preg_match($patron, $n, $m)) {
            if (!preg_match('/(?:\.{2,}|…)\s*(.+)$/i', $n, $m)) {
                return null;
            }
        }

        $segmento = trim($m[1], " \t\n\r\0\x0B,.;:!?¿¡-");
        if ($segmento === '') {
            return null;
        }

        if (app(VoiceCommandAIService::class)->esVacunasAmbiguo($segmento)) {
            return null;
        }

        $agendaVoz = app(VoiceAppointmentQueryService::class);
        $consulta = $agendaVoz->reconocer($segmento);
        if ($consulta && $consulta['tipo'] !== 'aclarar') {
            return ['accion' => 'consultar_citas', 'destino' => $consulta['tipo'] === 'hoy' ? 'hoy' : null, 'texto' => $segmento];
        }

        $res = $this->interpretar($segmento, $contexto);
        if (!$res && !preg_match('/^(?:abre|abrir|muestra|muestrame|mostrar|ve a|ir a)\b/', $segmento)) {
            $res = $this->interpretar('abre ' . $segmento, $contexto);
        }

        if ($res && ($res['accion'] ?? '') !== 'aclarar') {
            return $res;
        }

        return null;
    }

    private function fuente(string $n, array $catalogo): ?string
    {
        $alias = ['ventas' => ['ventas', 'venta'], 'pagos' => ['ingresos', 'cobros', 'pagos', 'caja'], 'clinica' => ['consultas', 'clinica'],
            'productos' => ['inventario', 'productos', 'medicamentos'], 'bitacora' => ['auditoria', 'bitacora'], 'pacientes' => ['mascotas', 'pacientes'],
            'vacunaciones' => ['vacunas', 'vacunaciones']];
        $encontrados = [];
        foreach ($catalogo as $id => $fuente) {
            foreach (array_merge([$id, self::normalizar($fuente['nombre'])], $alias[$id] ?? []) as $nombre) {
                if (preg_match('/\b'.preg_quote($nombre, '/').'\b/', $n)) $encontrados[$id] = max($encontrados[$id] ?? 0, strlen($nombre));
            }
        }
        arsort($encontrados);
        return array_key_first($encontrados);
    }

    public function rango(string $n): ?array
    {
        $hoy = now()->startOfDay();
        if (str_contains($n, 'manana')) return [($d = $hoy->addDay()->toDateString()), $d];
        if (str_contains($n, 'ayer')) return [($d = $hoy->subDay()->toDateString()), $d];
        if (str_contains($n, 'hoy')) return [$hoy->toDateString(), $hoy->toDateString()];
        if (str_contains($n, 'este mes')) return [$hoy->copy()->startOfMonth()->toDateString(), $hoy->copy()->endOfMonth()->toDateString()];
        if (str_contains($n, 'esta semana')) return [$hoy->copy()->startOfWeek()->toDateString(), $hoy->copy()->endOfWeek()->toDateString()];
        if (preg_match('/(?:desde|entre) (\d{4}-\d{2}-\d{2}) (?:hasta|y|al) (\d{4}-\d{2}-\d{2})/', $n, $m)) return [$m[1], $m[2]];
        return null;
    }
}
