# Preparación de Petdiatría para Render + Neon

Esta guía describe los pasos manuales pendientes. El contenedor no ejecuta migraciones ni seeders al arrancar; no conectarse a Neon ni aplicar cambios de esquema como parte del build o del entrypoint.

## Variables de entorno

Configurar en el servicio Web de Render:

| Variable | Valor o requisito |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Clave Laravel generada una vez y guardada como secreto |
| `APP_URL` | URL HTTPS pública del servicio |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | Cadena de conexión Neon guardada como secreto, con SSL (`sslmode=require`) |
| `MAIL_MAILER` | `resend` |
| `RESEND_API_KEY` | Clave Resend guardada como secreto |
| `MAIL_FROM_ADDRESS` | Remitente de un dominio verificado en Resend |
| `TRUSTED_PROXIES` | `*` para el proxy de Render |
| `CACHE_LIMITER` | `database` para compartir los límites entre instancias |

La imagen define `PORT`, `SESSION_DRIVER=database` y `CACHE_STORE=array`. Mantener `DB_URL`, `APP_KEY` y `RESEND_API_KEY` en la configuración de secretos de Render, no en el repositorio. El remitente debe estar verificado en Resend antes de activar los correos.

Crear un Cron Job de Render que ejecute `php artisan schedule:run` cada minuto. Debe recibir las mismas variables `APP_ENV`, `APP_KEY`, `DB_CONNECTION`, `DB_URL`, `MAIL_MAILER` y `RESEND_API_KEY` que el servicio Web. El arranque de Artisan en producción valida que Resend esté configurado.

## Antes del primer despliegue

1. Crear la base Neon y guardar su cadena TLS como `DB_URL` en Render. Verificar que apunte a la base y rama correctas.
2. Generar `APP_KEY` para este entorno y guardarla en Render. No regenerarla después de cifrar sesiones o datos.
3. Verificar el dominio y remitente en Resend; crear la clave y guardarla como secreto en los servicios Web y Cron.
4. Revisar el estado y respaldar la base antes de aplicar migraciones. Ejecutar las migraciones de forma manual y controlada una sola vez; no ejecutar seeders en producción.
5. La migración `hash_legacy_email_verification_tokens` es de una sola vía: conserva únicamente tokens legacy vigentes de cuentas pendientes y los convierte a hash. No tiene rollback reversible. Respaldar la base antes de ejecutarla.
6. Comprobar el health check `GET /up`, el envío de correo y el Cron Job con cuentas de prueba, sin datos clínicos reales.

## Archivos clínicos y persistencia

Las nuevas subidas usan el disco privado local `clinical`, bajo `storage/app/private/clinical`. No existe todavía un servicio de almacenamiento persistente configurado. El filesystem del contenedor de Render es efímero: los archivos pueden desaparecer al reiniciar o reemplazar una instancia, y no se comparten automáticamente entre instancias.

No usar datos clínicos reales ni depender de adjuntos entre despliegues hasta configurar almacenamiento persistente u object storage y verificar una estrategia de respaldo. Los archivos legacy no se mueven ni eliminan automáticamente; `/storage/estudios` está bloqueado para acceso público directo y las descargas deben pasar por la ruta autenticada y autorizada de la aplicación.
