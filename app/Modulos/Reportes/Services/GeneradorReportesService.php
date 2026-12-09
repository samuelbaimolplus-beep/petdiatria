<?php

namespace App\Modulos\Reportes\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GeneradorReportesService
{
    private const FUENTES = [
        'ventas' => ['Ventas del Pet Shop', 'Inventario y ventas', 'petshop', 'ventas', [], [
            'ventas.id_venta' => ['Venta', 'numero'], 'ventas.fecha_hora' => ['Fecha', 'fecha'],
            'ventas.estado' => ['Estado', 'texto'], 'ventas.total' => ['Total (Bs.)', 'numero'],
        ]],
        'bitacora' => ['Bitácora', 'Administración y Seguridad', 'auditoria', 'auditoria_logs', [], [
            'auditoria_logs.id' => ['N.º de evento', 'numero'], 'auditoria_logs.id_usuario' => ['Usuario', 'numero'],
            'auditoria_logs.accion' => ['Acción', 'texto'], 'auditoria_logs.modulo' => ['Módulo', 'texto'],
            'auditoria_logs.created_at' => ['Fecha', 'fecha'],
        ]],
        'accesos' => ['Accesos por rol', 'Administración y Seguridad', 'accesos', 'registro_accesos', [], [
            'registro_accesos.id_acceso' => ['Acceso', 'numero'], 'registro_accesos.nombre_usuario' => ['Usuario', 'texto'],
            'registro_accesos.rol' => ['Rol', 'texto'], 'registro_accesos.fecha_ingreso' => ['Fecha', 'fecha'],
            'registro_accesos.hora_ingreso' => ['Hora', 'texto'], 'registro_accesos.estado' => ['Estado', 'texto'],
        ]],
        'citas' => ['Citas y pacientes', 'Agenda y Atención', 'citas', 'citas', [
            ['pacientes', 'citas.id_paciente', 'pacientes.id_paciente', 'clientes'],
        ], [
            'citas.id_cita' => ['Cita', 'numero'], 'citas.fecha_hora_inicio' => ['Inicio', 'fecha'],
            'citas.fecha_hora_fin' => ['Fin', 'fecha'], 'citas.estado' => ['Estado', 'texto'],
            'citas.origen' => ['Origen', 'texto'], 'citas.id_profesional' => ['Profesional', 'numero'],
            'pacientes.nombre' => ['Mascota', 'texto'],
        ]],
        'pagos' => ['Detalle de pagos', 'Caja y Pagos', 'caja', 'detalle_pagos', [
            ['pagos', 'detalle_pagos.id_pago', 'pagos.id_pago', 'caja'],
            ['metodos_pago', 'detalle_pagos.id_metodo_pago', 'metodos_pago.id_metodo_pago', 'caja'],
        ], [
            'detalle_pagos.id_detalle_pago' => ['Concepto de pago', 'numero'], 'pagos.id_pago' => ['Pago', 'numero'],
            'pagos.fecha_hora' => ['Fecha', 'fecha'], 'pagos.estado' => ['Estado', 'texto'],
            'metodos_pago.nombre' => ['Método', 'texto'], 'detalle_pagos.monto' => ['Monto (Bs.)', 'numero'],
        ]],
        'egresos' => ['Egresos de caja', 'Caja y Pagos', 'caja', 'egresos_caja', [], [
            'egresos_caja.id_egreso' => ['Egreso', 'numero'], 'egresos_caja.fecha_hora' => ['Fecha', 'fecha'],
            'egresos_caja.categoria' => ['Categoría', 'texto'], 'egresos_caja.concepto' => ['Concepto', 'texto'],
            'egresos_caja.monto' => ['Monto (Bs.)', 'numero'], 'egresos_caja.id_cierre' => ['Cierre', 'numero'],
        ]],
        'cierres' => ['Cierres y arqueos', 'Caja y Pagos', 'caja', 'cierre_cajas', [], [
            'cierre_cajas.id_cierre' => ['Cierre', 'numero'], 'cierre_cajas.fecha_hora_apertura' => ['Apertura', 'fecha'],
            'cierre_cajas.fecha_hora_cierre' => ['Cierre de período', 'fecha'],
            'cierre_cajas.total_registrado' => ['Total registrado (Bs.)', 'numero'],
        ]],
        'pacientes' => ['Pacientes por especie y raza', 'Clientes y Mascotas', 'clientes', 'pacientes', [
            ['razas', 'pacientes.id_raza', 'razas.id_raza', 'clientes'],
            ['especies', 'razas.id_especie', 'especies.id_especie', 'clientes'],
        ], [
            'pacientes.id_paciente' => ['Paciente', 'numero'], 'pacientes.nombre' => ['Mascota', 'texto'],
            'pacientes.estado' => ['Estado', 'texto'], 'pacientes.sexo' => ['Sexo', 'texto'],
            'pacientes.fecha_nacimiento' => ['Nacimiento', 'fecha'], 'razas.nombre' => ['Raza', 'texto'],
            'especies.nombre' => ['Especie', 'texto'],
        ]],
        'compras' => ['Compras por proveedor', 'Compras y Proveedores', 'compras', 'compras', [
            ['proveedores', 'compras.id_proveedor', 'proveedores.id_proveedor', 'compras'],
        ], [
            'compras.id_compra' => ['Compra', 'numero'], 'compras.fecha_hora' => ['Fecha', 'fecha'],
            'compras.estado' => ['Estado', 'texto'], 'compras.total' => ['Total (Bs.)', 'numero'],
            'proveedores.nombre' => ['Proveedor', 'texto'],
        ]],
        'clinica' => ['Consultas clínicas', 'Gestión Clínica', 'historial_clinico', 'atencion_veterinarias', [
            ['atenciones', 'atencion_veterinarias.id_atencion', 'atenciones.id_atencion', 'atenciones'],
            ['pacientes', 'atenciones.id_paciente', 'pacientes.id_paciente', 'clientes'],
        ], [
            'atencion_veterinarias.id_atencion' => ['Atención', 'numero'], 'atencion_veterinarias.tipo' => ['Tipo', 'texto'],
            'atencion_veterinarias.fecha_reconsulta' => ['Reconsulta', 'fecha'],
            'atenciones.fecha_hora_inicio' => ['Inicio', 'fecha'], 'atenciones.estado' => ['Estado', 'texto'],
            'pacientes.nombre' => ['Mascota', 'texto'],
        ]],
        'diagnosticos' => ['Diagnósticos', 'Gestión Clínica', 'historial_clinico', 'diagnosticos', [
            ['atenciones', 'diagnosticos.id_atencion', 'atenciones.id_atencion', 'atenciones'],
        ], [
            'diagnosticos.id_diagnostico' => ['Diagnóstico', 'numero'], 'diagnosticos.nombre' => ['Nombre', 'texto'],
            'diagnosticos.tipo' => ['Tipo', 'texto'], 'diagnosticos.id_atencion' => ['Atención', 'numero'],
            'atenciones.fecha_hora_inicio' => ['Fecha', 'fecha'],
        ]],
        'tratamientos' => ['Tratamientos por mascota', 'Gestión Clínica', 'historial_clinico', 'tratamientos', [
            ['pacientes', 'tratamientos.id_paciente', 'pacientes.id_paciente', 'clientes'],
        ], [
            'tratamientos.id_tratamiento' => ['Tratamiento', 'numero'], 'tratamientos.estado' => ['Estado', 'texto'],
            'tratamientos.fecha_inicio' => ['Inicio', 'fecha'], 'tratamientos.fecha_fin' => ['Fin', 'fecha'],
            'pacientes.nombre' => ['Mascota', 'texto'],
        ]],
        'vacunaciones' => ['Vacunas y próximas dosis', 'Gestión Clínica', 'historial_clinico', 'vacunaciones', [
            ['procedimientos', 'vacunaciones.id_procedimiento', 'procedimientos.id_procedimiento', 'historial_clinico'],
            ['atenciones', 'procedimientos.id_atencion', 'atenciones.id_atencion', 'atenciones'],
            ['pacientes', 'atenciones.id_paciente', 'pacientes.id_paciente', 'clientes'],
        ], [
            'vacunaciones.id_procedimiento' => ['Vacunación', 'numero'], 'procedimientos.fecha_hora' => ['Aplicación', 'fecha'],
            'vacunaciones.proxima_dosis' => ['Próxima dosis', 'fecha'], 'vacunaciones.sitio_aplicacion' => ['Sitio', 'texto'],
            'pacientes.nombre' => ['Mascota', 'texto'],
        ]],
        'internaciones' => ['Internaciones y altas', 'Gestión Clínica', 'internaciones', 'internaciones', [
            ['atenciones', 'internaciones.id_atencion_ingreso', 'atenciones.id_atencion', 'atenciones'],
            ['pacientes', 'atenciones.id_paciente', 'pacientes.id_paciente', 'clientes'],
        ], [
            'internaciones.id_internacion' => ['Internación', 'numero'], 'internaciones.estado' => ['Estado', 'texto'],
            'internaciones.fecha_hora_ingreso' => ['Ingreso', 'fecha'], 'internaciones.fecha_hora_alta' => ['Alta', 'fecha'],
            'pacientes.nombre' => ['Mascota', 'texto'],
        ]],
        'productos' => ['Catálogo de inventario', 'Inventario y Productos', 'inventario', 'productos', [], [
            'productos.id_producto' => ['Producto', 'numero'], 'productos.nombre' => ['Nombre', 'texto'],
            'productos.categoria' => ['Categoría', 'texto'], 'productos.estado' => ['Estado', 'texto'],
            'productos.marca' => ['Marca', 'texto'], 'productos.precio_venta' => ['Precio (Bs.)', 'numero'],
            'productos.stock_minimo' => ['Stock mínimo', 'numero'],
        ]],
        'lotes' => ['Lotes y vencimientos', 'Inventario y Productos', 'inventario', 'lotes', [
            ['productos', 'lotes.id_producto', 'productos.id_producto', 'inventario'],
        ], [
            'lotes.id_lote' => ['Lote', 'numero'], 'lotes.numero_lote' => ['Número', 'texto'],
            'lotes.fecha_vencimiento' => ['Vencimiento', 'fecha'], 'lotes.estado' => ['Estado', 'texto'],
            'productos.nombre' => ['Producto', 'texto'], 'productos.categoria' => ['Categoría', 'texto'],
        ]],
        'movimientos' => ['Movimientos de inventario', 'Inventario y Productos', 'inventario', 'movimiento_inventarios', [
            ['productos', 'movimiento_inventarios.id_producto', 'productos.id_producto', 'inventario'],
        ], [
            'movimiento_inventarios.id_movimiento' => ['Movimiento', 'numero'],
            'movimiento_inventarios.fecha_hora' => ['Fecha', 'fecha'], 'movimiento_inventarios.tipo_movimiento' => ['Tipo', 'texto'],
            'movimiento_inventarios.cantidad' => ['Cantidad', 'numero'], 'movimiento_inventarios.motivo' => ['Motivo', 'texto'],
            'productos.nombre' => ['Producto', 'texto'], 'productos.categoria' => ['Categoría', 'texto'],
        ]],
        'estetica' => ['Atenciones estéticas', 'Servicios Especiales', 'atenciones', 'atencion_esteticas', [
            ['atenciones', 'atencion_esteticas.id_atencion', 'atenciones.id_atencion', 'atenciones'],
            ['pacientes', 'atenciones.id_paciente', 'pacientes.id_paciente', 'clientes'],
        ], [
            'atencion_esteticas.id_atencion' => ['Atención', 'numero'], 'atencion_esteticas.modalidad' => ['Modalidad', 'texto'],
            'atencion_esteticas.estado_pelaje' => ['Pelaje al recibir', 'texto'], 'atenciones.estado' => ['Estado', 'texto'],
            'atenciones.fecha_hora_inicio' => ['Inicio', 'fecha'], 'atenciones.total_final' => ['Total (Bs.)', 'numero'],
            'pacientes.nombre' => ['Mascota', 'texto'],
        ]],
        'domicilios' => ['Visitas y traslados', 'Servicios Especiales', 'servicio_domicilio', 'servicio_domicilios', [
            ['citas', 'servicio_domicilios.id_cita', 'citas.id_cita', 'citas'],
        ], [
            'servicio_domicilios.id_servicio_domicilio' => ['Solicitud', 'numero'], 'servicio_domicilios.estado' => ['Estado', 'texto'],
            'servicio_domicilios.id_vehiculo' => ['Unidad móvil', 'numero'],
            'servicio_domicilios.distancia_estimada' => ['Distancia (km)', 'numero'],
            'servicio_domicilios.costo_domicilio' => ['Costo (Bs.)', 'numero'],
            'citas.fecha_hora_inicio' => ['Inicio', 'fecha'], 'citas.id_profesional' => ['Profesional', 'numero'],
        ]],
        'vehiculos' => ['Unidades móviles', 'Servicios Especiales', 'servicio_domicilio', 'vehiculos', [], [
            'vehiculos.id_vehiculo' => ['Unidad', 'numero'], 'vehiculos.placa' => ['Placa', 'texto'],
            'vehiculos.modelo' => ['Modelo', 'texto'], 'vehiculos.estado' => ['Estado operativo', 'texto'],
        ]],
        'profesionales' => ['Directorio de profesionales', 'Servicios Profesionales', 'profesionales', 'profesionales', [
            ['personas', 'profesionales.id_persona', 'personas.id_persona', 'profesionales'],
        ], [
            'profesionales.id_persona' => ['Profesional', 'numero'], 'personas.nombre' => ['Nombre', 'texto'],
            'personas.apellido1' => ['Apellido', 'texto'], 'profesionales.especialidad' => ['Especialidad', 'texto'],
            'profesionales.estado' => ['Estado', 'texto'],
        ]],
        'turnos' => ['Turnos de profesionales', 'Servicios Profesionales', 'profesionales', 'horario_profesionales', [
            ['personas', 'horario_profesionales.id_profesional', 'personas.id_persona', 'profesionales'],
        ], [
            'horario_profesionales.id_horario' => ['Turno', 'numero'], 'personas.nombre' => ['Nombre', 'texto'],
            'personas.apellido1' => ['Apellido', 'texto'], 'horario_profesionales.dia_semana' => ['Día de la semana', 'numero'],
            'horario_profesionales.hora_inicio' => ['Inicio', 'texto'], 'horario_profesionales.hora_fin' => ['Fin', 'texto'],
            'horario_profesionales.estado' => ['Estado', 'texto'],
        ]],
        'atenciones' => ['Resumen de atenciones', 'Reportes Generales', 'atenciones', 'atenciones', [
            ['citas', 'atenciones.id_cita', 'citas.id_cita', 'citas'],
        ], [
            'atenciones.id_atencion' => ['Atención', 'numero'], 'atenciones.fecha_hora_inicio' => ['Inicio', 'fecha'],
            'atenciones.fecha_hora_fin' => ['Fin', 'fecha'], 'atenciones.estado' => ['Estado', 'texto'],
            'atenciones.total_final' => ['Total (Bs.)', 'numero'], 'citas.origen' => ['Origen', 'texto'],
        ]],
    ];

    public function catalogo(Usuario $usuario): array
    {
        $resultado = [];
        $permisos = [];
        foreach (self::FUENTES as $clave => [$nombre, $categoria, $permiso, , $relaciones, $campos]) {
            if (! ($permisos[$permiso] ??= $usuario->canAccessModule($permiso))) {
                continue;
            }
            $tablas = [];
            foreach ($relaciones as [$tabla, $desde, , $permisoRelacionado]) {
                $origen = explode('.', $desde)[0];
                $tablas[$tabla] = ($tablas[$origen] ?? true)
                    && ($permisos[$permisoRelacionado] ??= $usuario->canAccessModule($permisoRelacionado));
            }
            $campos = array_filter($campos, fn ($campo) => $tablas[explode('.', $campo)[0]] ?? true, ARRAY_FILTER_USE_KEY);
            $resultado[$clave] = compact('nombre', 'categoria', 'campos');
        }

        return $resultado;
    }

    /** @return array{Builder, array, string, array} */
    public function consultar(Usuario $usuario, array $entrada): array
    {
        abort_unless($usuario->estado === 'ACTIVO' && $usuario->canAccessModule('reportes'), 403, 'No tienes permisos para consultar reportes.');

        $catalogo = $this->catalogo($usuario);
        $datos = Validator::make($entrada, [
            'fuente' => ['required', 'string', Rule::in(array_keys($catalogo))],
            'columnas' => ['array', 'max:16'], 'columnas.*' => ['string', 'distinct'],
            'agrupar' => ['array', 'max:3'], 'agrupar.*' => ['string', 'distinct'],
            'metrica' => ['nullable', 'string', Rule::in(['count', 'sum', 'avg', 'min', 'max'])],
            'medida' => ['nullable', 'string'], 'orden' => ['nullable', 'string'],
            'direccion' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'comparar' => ['nullable', 'boolean'],
            'periodo' => ['nullable', Rule::in(['dia', 'semana', 'mes'])],
            'comparacion' => ['nullable', Rule::in(['mes_anterior'])],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
            'filtros' => ['array', 'max:30'],
            'filtros.*' => ['array'],
            'filtros.*.campo' => ['required', 'string'],
            'filtros.*.operador' => ['required', 'string', Rule::in(['eq', 'ne', 'contains', 'starts', 'gt', 'lt', 'between', 'empty', 'in'])],
            'filtros.*.valor' => ['nullable', 'string', 'max:500'],
        ], ['fuente.in' => 'Selecciona una fuente disponible para tu cuenta.'])->validate();
        $fuente = $catalogo[$datos['fuente']];
        $campos = $fuente['campos'];
        $metrica = $datos['metrica'] ?? null;
        $columnas = $metrica ? ($datos['agrupar'] ?? []) : ($datos['columnas'] ?? array_slice(array_keys($campos), 0, 5));
        $medida = $datos['medida'] ?? null;
        if (isset($datos['orden']) && $datos['orden'] !== '' && ! isset($campos[$datos['orden']])) {
            throw ValidationException::withMessages(['orden' => 'Selecciona una columna disponible para ordenar el reporte.']);
        }
        if ((! $metrica && ! $columnas) || array_diff($columnas, array_keys($campos))) {
            throw ValidationException::withMessages(['columnas' => 'Selecciona columnas disponibles para el reporte.']);
        }
        if ($metrica && $metrica !== 'count' && ($campos[$medida][1] ?? null) !== 'numero') {
            throw ValidationException::withMessages(['medida' => 'Selecciona una columna numérica para el cálculo.']);
        }

        [, , , $tabla, $relaciones] = self::FUENTES[$datos['fuente']];
        $consulta = DB::table($tabla);
        $usados = array_merge($columnas, array_column($datos['filtros'] ?? [], 'campo'), array_filter([$medida]));
        $tablas = array_map(fn ($campo) => explode('.', $campo)[0], $usados);
        foreach (array_reverse($relaciones) as [$relacion, $desde]) {
            if (in_array($relacion, $tablas, true)) {
                $tablas[] = explode('.', $desde)[0];
            }
        }
        foreach ($relaciones as [$relacion, $desde, $hasta, $permiso]) {
            if (in_array($relacion, $tablas, true) && $usuario->canAccessModule($permiso)) {
                $origen = $tabla === 'pacientes' && $relacion === 'especies'
                    ? DB::raw('COALESCE(razas.id_especie, pacientes.id_especie_sin_raza)')
                    : $desde;
                $consulta->leftJoin($relacion, $origen, '=', $hasta);
            }
        }

        $criterios = [];
        foreach ($datos['filtros'] ?? [] as $filtro) {
            $tipo = $campos[$filtro['campo']][1] ?? null;
            if (! $tipo) {
                throw ValidationException::withMessages(['filtros' => 'El filtro contiene una columna no disponible.']);
            }
            $this->filtrar($consulta, $filtro, $tipo);
            $operador = ['eq' => '=', 'ne' => '≠', 'contains' => 'contiene', 'starts' => 'empieza con',
                'gt' => '>', 'lt' => '<', 'between' => 'entre', 'empty' => 'vacío', 'in' => 'uno de'][$filtro['operador']];
            $criterios[] = trim($campos[$filtro['campo']][0].' '.$operador.' '.($filtro['valor'] ?? ''));
        }
        $cabecera = [];
        $gramatica = $consulta->getGrammar();
        foreach ($columnas as $i => $columna) {
            $agrupacionFecha = $metrica && $campos[$columna][1] === 'fecha';
            $expresion = $gramatica->wrap($columna);
            if ($agrupacionFecha) {
                $periodo = $datos['periodo'] ?? 'dia';
                $driver = DB::connection()->getDriverName();
                $expresion = match (true) {
                    $periodo === 'dia' => 'DATE('.$expresion.')',
                    $driver === 'pgsql' => "CAST(DATE_TRUNC('".($periodo === 'semana' ? 'week' : 'month')."', ".$expresion.') AS DATE)',
                    $driver === 'sqlite' && $periodo === 'semana' => "DATE(".$expresion.", '-6 days', 'weekday 1')",
                    $driver === 'sqlite' => "DATE(".$expresion.", 'start of month')",
                    $periodo === 'semana' => 'DATE_SUB(DATE('.$expresion.'), INTERVAL WEEKDAY('.$expresion.') DAY)',
                    default => "DATE_FORMAT(".$expresion.", '%Y-%m-01')",
                };
            }
            $consulta->selectRaw($expresion.' as c'.$i);
            if ($metrica) {
                $consulta->groupByRaw($expresion);
            }
            $cabecera[] = $campos[$columna][0];
        }
        if ($metrica) {
            $calculo = $metrica === 'count' ? 'COUNT(*)' : strtoupper($metrica).'('.$gramatica->wrap($medida).')';
            $consulta->selectRaw($calculo.' as c'.count($columnas));
            $cabecera[] = ['count' => 'Cantidad', 'sum' => 'Total', 'avg' => 'Promedio', 'min' => 'Mínimo', 'max' => 'Máximo'][$metrica];
        }
        $orden = array_search($datos['orden'] ?? '', $columnas, true);
        $ordenAlias = 'c'.($orden === false ? 0 : $orden);
        if (! empty($datos['comparar'])) {
            foreach ($datos['filtros'] ?? [] as $i => $filtro) {
                if (($campos[$filtro['campo']][1] ?? null) !== 'fecha' || $filtro['operador'] !== 'between') {
                    continue;
                }
                [$desde, $hasta] = array_map(fn ($fecha) => CarbonImmutable::parse(trim($fecha)), explode(',', $filtro['valor']));
                $previo = $datos;
                $previo['comparar'] = false;
                $previo['filtros'][$i]['valor'] = $desde->subDays((int) $desde->diffInDays($hasta) + 1)->toDateString().','.$desde->subDay()->toDateString();
                if (($datos['comparacion'] ?? null) === 'mes_anterior') {
                    $mes = $desde->subMonthNoOverflow();
                    $previo['filtros'][$i]['valor'] = $mes->startOfMonth()->toDateString().','.$mes->endOfMonth()->toDateString();
                }
                [$anterior] = $this->consultar($usuario, $previo);
                $consulta->selectRaw('1 as orden_periodo, ? as periodo', ['Actual'])
                    ->unionAll($anterior->reorder()->selectRaw('2 as orden_periodo, ? as periodo', ['Anterior']));
                $proyeccion = array_map(fn ($indice) => 'c'.$indice, array_keys($cabecera));

                return [DB::query()->fromSub($consulta, 'periodos')->select(['periodo', ...$proyeccion])
                    ->orderBy('orden_periodo')->orderBy($ordenAlias, $datos['direccion'] ?? 'asc'),
                    ['Período', ...$cabecera], $fuente['nombre'], [...$criterios, 'Comparación con el período anterior']];
            }
            throw ValidationException::withMessages(['comparar' => 'Agrega un filtro de fecha con el operador Entre para comparar períodos.']);
        }
        $consulta->orderBy($ordenAlias, $datos['direccion'] ?? 'asc');
        if (! $metrica) {
            $consulta->orderBy(array_key_first($campos));
        }

        return [$consulta, $cabecera, $fuente['nombre'], $criterios];
    }

    private function filtrar(Builder $consulta, array $filtro, string $tipo): void
    {
        $campo = $filtro['campo'];
        $operador = $filtro['operador'];
        $valor = $filtro['valor'] ?? '';
        if ($operador === 'empty') {
            $consulta->where(fn ($q) => $tipo === 'texto' ? $q->whereNull($campo)->orWhere($campo, '') : $q->whereNull($campo));

            return;
        }
        $valores = in_array($operador, ['between', 'in'], true) ? array_map('trim', explode(',', $valor)) : [$valor];
        $regla = match ($tipo) {
            'numero' => 'required|numeric',
            'fecha' => ['required', ...ParametrosReporte::FECHA],
            default => 'required|string|max:150',
        };
        Validator::make(['valores' => $valores], ['valores' => 'required|array|max:25', 'valores.*' => $regla], [
            'valores.*.regex' => 'Introduce fechas válidas en formato AAAA-MM-DD.',
            'valores.*.date_format' => 'Introduce fechas válidas en formato AAAA-MM-DD.',
        ])->validate();
        if (in_array($operador, ['contains', 'starts'], true) && $tipo !== 'texto') {
            throw ValidationException::withMessages(['filtros' => 'Este operador requiere una columna de texto.']);
        }
        if ($operador === 'between' && count($valores) !== 2) {
            throw ValidationException::withMessages(['filtros' => 'Introduce dos valores separados por una coma.']);
        }
        if ($tipo === 'fecha') {
            if ($operador === 'between') {
                ParametrosReporte::validarRango($valores[0], $valores[1], 'filtros');
            }
            $campo = DB::raw('DATE('.$consulta->getGrammar()->wrap($campo).')');
        }
        match ($operador) {
            'contains' => $consulta->whereLike($campo, '%'.$valor.'%'),
            'starts' => $consulta->whereLike($campo, $valor.'%'),
            'between' => $consulta->whereBetween($campo, $valores),
            'in' => $consulta->whereIn($campo, $valores),
            default => $consulta->where($campo, ['eq' => '=', 'ne' => '!=', 'gt' => '>', 'lt' => '<'][$operador], $valor),
        };
    }
}
