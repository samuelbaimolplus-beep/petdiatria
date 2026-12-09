@props([
    'value' => null,
    'status' => null,
    'tone' => null,
])

@php
    $value = $value ?? $status;
    // Mapa central de estados -> tone (mismos colores en toda la app)
    $map = [
        // Estados generales
        'ACTIVO' => 'success',
        'EN_CURSO' => 'primary',
        'EN_ATENCION' => 'primary',
        'CERRADA' => 'neutral',
        'FINALIZADA' => 'success',
        'CANCELADA' => 'danger',
        'INASISTENCIA' => 'warning',
        'INACTIVO' => 'neutral',
        'CANCELADO' => 'danger',
        'ANULADO' => 'danger',
        'BLOQUEADO' => 'danger',
        'SUSPENDIDO' => 'danger',
        'PENDIENTE' => 'warning',
        'EN_PROCESO' => 'primary',
        'EN_ESPERA' => 'warning',
        'COMPLETADO' => 'success',
        'COMPLETADA' => 'success',
        'CONFIRMADA' => 'success',
        'RECIBIDA' => 'success',
        'PAGADO' => 'success',
        // Pagos
        'EFECTIVO' => 'success',
        'TARJETA_CREDITO' => 'primary',
        'TARJETA_DEBITO' => 'violet',
        'QR' => 'primary',
        // Movimientos / sexo / condicion
        'ENTRADA' => 'success',
        'SALIDA' => 'warning',
        'AJUSTE' => 'violet',
        'MACHO' => 'primary',
        'HEMBRA' => 'violet',
        'CASTRADO' => 'neutral',
        'INTACTO' => 'warning',
    ];
    $key = strtoupper((string) $value);
    $labels = [
        'EN_PROCESO' => 'En proceso', 'EN_ESPERA' => 'En espera', 'EN_CURSO' => 'En curso',
        'PENDIENTE' => 'Pendiente', 'EN_ATENCION' => 'En atención', 'CERRADA' => 'Cerrada',
        'COMPLETADO' => 'Completado', 'COMPLETADA' => 'Completada',
        'CONFIRMADA' => 'Confirmada', 'RECIBIDA' => 'Recibida', 'CANCELADO' => 'Cancelado',
        'CANCELADA' => 'Cancelada', 'ANULADO' => 'Anulado', 'BLOQUEADO' => 'Bloqueado',
        'SUSPENDIDO' => 'Suspendido', 'ACTIVO' => 'Activo', 'INACTIVO' => 'Inactivo',
        'PAGADO' => 'Pagado', 'EFECTIVO' => 'Efectivo', 'TARJETA_CREDITO' => 'Tarjeta de crédito',
        'TARJETA_DEBITO' => 'Tarjeta de débito', 'ENTRADA' => 'Entrada', 'SALIDA' => 'Salida',
        'AJUSTE' => 'Ajuste', 'MACHO' => 'Macho', 'HEMBRA' => 'Hembra',
        'CASTRADO' => 'Castrado', 'INTACTO' => 'No castrado',
    ];
    $label = $labels[$key] ?? ($value ? ucfirst(mb_strtolower(str_replace('_', ' ', (string) $value))) : null);
    $resolved = $tone ?? ($map[$key] ?? 'neutral');
@endphp

<x-badge :tone="$resolved" :dot="true" {{ $attributes }}>
    {{ $label ?? $slot }}
</x-badge>
