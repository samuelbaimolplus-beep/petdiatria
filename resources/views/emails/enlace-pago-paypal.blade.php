<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;background:#f8fafc;color:#1e293b;font-family:Arial,sans-serif;line-height:1.6;padding:28px 16px">
<div style="max-width:560px;margin:auto;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:28px">
<p style="color:#5145cd;font-weight:bold;margin:0">La Petdiatría</p>
<h1 style="font-size:22px">Enlace de pago</h1>
<p>Hola, {{ $nombre }}. Puedes completar el pago de tu atención con el siguiente enlace:</p>
<p style="font-size:22px;font-weight:bold;margin-bottom:0">Bs {{ number_format((float) $montoBob, 2) }}</p>
<p style="color:#64748b;font-size:13px;margin-top:0">Equivalente en PayPal: USD {{ number_format((float) $montoUsd, 2) }}</p>
<p><a href="{{ $url }}" style="display:inline-block;background:#0070ba;color:#fff;padding:12px 25px;border-radius:8px;text-decoration:none;font-weight:bold">Pagar con PayPal</a></p>
<p style="color:#64748b;font-size:12px">Sandbox · Esta es una operación simulada y no realiza un cargo real.</p>
</div></body></html>
