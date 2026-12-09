<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><title>Contrato de suscripción</title></head>
<body style="font-family: DejaVu Sans, sans-serif; font-size: 11pt">
    <h1>Contrato de suscripción de baños #{{ $id }}</h1>
    <p>Fecha de emisión {{ $fecha }}</p>
    <p>Propietario {{ data_get($condiciones, 'propietario.nombre') }} {{ data_get($condiciones, 'propietario.apellido1') }} {{ data_get($condiciones, 'propietario.apellido2') }}</p>
    <p>Mascota {{ $condiciones['mascota'] }}</p>
    <p>Vigencia del {{ $condiciones['fecha_inicio'] }} al {{ $condiciones['fecha_fin'] }}</p>
    <p>Precio por baño Bs {{ $condiciones['precio_banio'] }} · descuento del paquete {{ $condiciones['descuento_porcentaje'] }}%</p>
    <p>Importe final acordado <strong>Bs {{ $condiciones['precio_final'] }}</strong> ({{ $condiciones['precio_manual'] ? 'manual' : 'automático' }})</p>
    <h2>Sesiones acordadas</h2>
    <ol>
        @foreach($condiciones['sesiones'] as $sesion)
            <li>{{ $sesion['inicio'] ?? $sesion['fecha_programada_original'] ?? '' }} · {{ $sesion['servicio'] ?? 'Baño' }}</li>
        @endforeach
    </ol>
    <p>El pago completo confirma la contratación y la reserva de las sesiones.</p>
    <p style="margin-top: 3em">Firma física del propietario ________________________________</p>
</body>
</html>
