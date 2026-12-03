# Navegación, atenciones, reportes y asistente

## Verificación local

Instala las dependencias del archivo de bloqueo con `composer install` y `npm ci`. El objetivo de Composer es PHP 8.2.35, la versión registrada para el entorno AWS en las notas de continuidad. Verifica los requisitos de extensiones con `composer check-platform-reqs --no-dev`. PhpSpreadsheet usa GD, ZIP, XML y las demás extensiones que declara Composer.

Con una base local de prueba y las variables de Laravel configuradas, ejecuta `php artisan migrate`, `npm run build` y `php artisan test`. La migración agrega columnas que aceptan valores nulos. Las atenciones históricas mantienen sus importes. Prueba el sitio con datos ficticios antes de repetir las comprobaciones en un entorno de despliegue.

1. Entra a Inicio y abre Agenda, Clientes y Reportes. Comprueba la URL, la selección del menú y los botones Atrás y Adelante. Los enlaces de documentos y de servicios externos conservan su manejo por el navegador.
2. En Agenda crea una cita y en Estética a domicilio una solicitud. Intenta un envío que devuelva un error de validación. Comprueba que la superficie siga abierta con sus datos, que el mensaje aparezca y que, tras corregir el problema, el listado se actualice con la confirmación.
3. Desde la solicitud, registra la atención. Comprueba que la logística aparece en el total y cierra la atención con una nota de conformidad. Revisa el historial de la mascota y el importe pendiente en Caja. En estética, las existencias se descuentan con los permisos de inventario y las reglas de lote existentes.
4. En Reportes, elige una fuente y combina filtros. Agrega un rango con el operador **Entre** para comparar con el período anterior. Revisa una agrupación y una vista previa. Exporta el mismo resultado y comprueba los datos del archivo. Los permisos del módulo de origen y de sus relaciones se vuelven a comprobar en cada consulta y descarga.
5. Comprueba los formularios y reportes a 360, 768 y 1280 píxeles. Verifica acceso al menú táctil, desplazamiento de tablas y acceso al micrófono en un navegador compatible.

## Configuración del asistente

El reconocimiento local y los comandos básicos de voz funcionan sin una clave de API. Para interpretación avanzada y la transcripción opcional mediante el servidor, configura `OPENAI_API_KEY`. Las variables opcionales `OPENAI_VOICE_MODEL` y `OPENAI_TRANSCRIPTION_MODEL` permiten elegir modelos compatibles con respuestas estructuradas y transcripción. Los valores predeterminados están en `config/services.php`.

Sirve el sitio mediante HTTPS para usar el micrófono fuera de localhost. Pulsa **Escuchar**, acepta el permiso del navegador y di «busca los reportes». La pausa al terminar activa la transcripción y la acción automáticamente. La grabación dura hasta 12 segundos. **Cancelar escucha** descarta la grabación en curso. Los cambios de datos siguen requiriendo confirmación en pantalla. Al usar la alternativa de servidor, la carga admite hasta 4 MB. Las rutas del asistente requieren sesión y CSRF. La bitácora registra intención y resultado de interpretación, y omite el texto y las grabaciones.

El navegador carga el modelo de español desde `public/voz/vosk-model-small-es-0.42.tar.gz` (unos 40 MB) cuando se usa el micrófono. El audio del modo principal se procesa en el navegador. El modelo es [Vosk Small Spanish 0.42](https://alphacephei.com/vosk/models), distribuido bajo Apache 2.0 y reempaquetado de ZIP a TAR.GZ. Su licencia se incluye en `public/voz/LICENSE.txt`. El despliegue debe conservar `public/voz/` y los recursos de Vite.

Con el servicio configurado, prueba «Abre los reportes», «Genera un reporte de citas de este mes agrupado por estado», «Muestra un gráfico de barras» y «Descarga el reporte en Excel». Repite con roles sin permiso. Los formularios pueden recibir dictado para los campos habilitados. El guardado se realiza mediante los controles normales del formulario.

## Elastic Beanstalk

- La configuración PHP existente establece 512 MB de memoria. `public/.user.ini` fija 120 segundos de ejecución para PHP-FPM. Nginx conserva 16 MB para el transporte de formularios multipart. Los archivos de exportación se generan en el servidor y se entregan con caché privada.
- Confirma `APP_URL` con HTTPS, las extensiones PHP del entorno, el directorio temporal para exportaciones, los permisos de `storage/` y `bootstrap/cache/`, y la ejecución de migraciones y regeneración de cachés. La configuración de proxy existente sigue resolviendo el esquema a través del balanceador.
- Configura los secretos desde las propiedades del entorno, verifica el acceso saliente al servicio de voz y usa los recursos compilados de Vite.
- La descarga directa admite 200 filas en formatos visuales y documentos, y 5000 en formatos tabulares. Con una cola asíncrona, los documentos de hasta 1000 filas y los datos de hasta 20 000 filas pasan a la cola `reportes`. El archivo se conserva cifrado por 30 minutos y requiere el mismo usuario y permisos vigentes al descargarlo. PNG y JPG admiten hasta 200 filas.
- Para usar la cola respaldada por la base de datos, establece `QUEUE_CONNECTION=database` y `CACHE_STORE=database`. La tarea programada ejecuta la cola `reportes` con el scheduler existente. En una instancia local se puede ejecutar `php artisan queue:work --queue=reportes`. En un entorno con varias instancias se requiere una cola y caché compartidas. Comprueba una descarga en segundo plano y su expiración.
- El archivo corresponde a la consulta aplicada, incluida la comparación de períodos. Un reporte en cola consulta los registros cuando se procesa el trabajo. Las preferencias se guardan en el navegador por cuenta.
