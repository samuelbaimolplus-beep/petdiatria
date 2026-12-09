# Desplegar n8n en Render

La instancia Docker local ejecuta n8n **3.5.4**. Usa la imagen oficial `docker.io/n8nio/n8n:3.5.4` para **petdiatria-n8n**, un Web Service **Free** en **Virginia**. La imagen se publica por separado de Laravel. La rama `main` contiene el workflow fuente y Laravel sigue en `petdiatria-1`.

## PostgreSQL y Render

1. Crea un proyecto **Neon Free independiente** en AWS US East 1 con una base vacía `n8n_production`. Un proyecto separado evita compartir roles, cómputo y permisos de conexión con Petdiatría. Conserva la URL directa del propietario en un archivo local privado con permisos `600`.
2. Completa el archivo privado de Render con `python n8n/preparar-neon.py RUTA_PRIVADA_DE_LA_URL`. El script valida base, región y TLS, prepara el esquema `n8n` y crea `n8n_runtime` como cuenta de ejecución sin permisos administrativos. El rol necesita `CONNECT` y `CREATE` sobre `n8n_production` porque n8n ejecuta `CREATE SCHEMA IF NOT EXISTS` al arrancar. El permiso se limita a esa base. La conexión de `n8n_runtime` queda verificada antes de escribir el host en `.env.render.n8n`.
3. En Render, crea **petdiatria-n8n** con **Existing Image**, el tag oficial anterior y el chequeo `/healthz/readiness`. Usa **Environment → Import from .env** con el archivo privado completado. Si Render asigna un dominio diferente, ajusta `N8N_HOST`, `N8N_EDITOR_BASE_URL`, `N8N_WEBHOOK_URL` y `N8N_PRODUCTION_URL` en sus respectivos entornos. El puerto interno es `5678` y el proxy de Render termina HTTPS.
4. Ingresa con la cuenta propietaria creada al arrancar. El usuario y la contraseña generada están en `.env.n8n.production`, en las variables `N8N_OWNER_BOOTSTRAP_EMAIL` y `N8N_OWNER_BOOTSTRAP_PASSWORD`. Puedes reemplazar el correo de inicio de sesión en `N8N_INSTANCE_OWNER_EMAIL` antes del primer despliegue. Conserva la clave de cifrado de n8n junto a tu respaldo privado de credenciales para que sigan siendo recuperables al reiniciar.

Render Free suspende el servicio tras periodos de inactividad. Las tareas programadas y la recepción de webhooks pueden interrumpirse mientras duerme. Las cuentas, workflows, Data Tables y credenciales se almacenan en PostgreSQL. Los archivos escritos en el contenedor son efímeros. Esta configuración sirve para validar la integración en Free. Los reinicios y límites de recursos se deben observar durante la prueba.

## Conectar Laravel y Telegram

1. En el servicio **petdiatria-1**, importa **solo** el complemento privado `.env.render.petdiatria-n8n-token` y conserva las variables actuales de Laravel. Vuelve a desplegar en `main`. El complemento configura el Bearer y mantiene desactivados correo OTP, recordatorios, eventos de citas y chat de recepción.
2. Crea un bot de pruebas independiente en BotFather y una clave API de la instancia nueva de n8n con permisos para leer, crear y actualizar workflows, Data Tables y credenciales. En `.env.n8n.production`, configura `N8N_PRODUCTION_URL`, `PETDIATRIA_PRODUCTION_URL`, el Bearer `N8N_API_TOKEN` y `TELEGRAM_TEST_BOT_TOKEN`. Guarda `N8N_ADMIN_API_KEY` en ese archivo o la clave de API sola en `~/.petdiatria-n8n-api-key`. Usa permisos `600`.
3. Ejecuta `php n8n/configurar-produccion.php --configurar`. Valida que el bot sea independiente y no tenga webhook, comprueba el Bearer de Laravel, configura la tabla `petdiatria_telegram` con las columnas `canal`, `estado` y `vence`, y vincula los nodos a sus credenciales. El workflow queda inactivo. Para revisar el JSON previamente, usa `php n8n/configurar-produccion.php --exportar`.
4. Tras verificar relaciones, credenciales y cuentas de prueba, activa el workflow del bot de pruebas en una prueba controlada. El programador de limpieza solo elimina estados vencidos. Los caminos de envíos programados permanecen desconectados. El workflow y la instancia limitan la retención de ejecuciones. Conserva desactivados los datos fijados y las ejecuciones manuales guardadas.
5. Todo cambio futuro del webhook de **@PetdiatriaBot** requiere coordinar el corte con la instalación local. Telegram administra un solo webhook por bot.

## Correo OTP mediante HTTPS

Laravel usa el mailer `resend` por HTTPS mediante `resend/resend-php`. En **petdiatria-1**, las variables son `MAIL_MAILER=resend`, `RESEND_API_KEY`, `MAIL_FROM_ADDRESS` y `MAIL_FROM_NAME`. Para una prueba individual sin dominio propio, `onboarding@resend.dev` solo admite el correo asociado a la cuenta de Resend. Para habilitar OTP de Telegram para propietarios, configura un dominio remitente verificado, valida la entrega y luego activa `N8N_OTP_EMAIL_ENABLED=true`. El flujo conserva el código de un solo uso, sus límites y su vencimiento. Durante la prueba individual, Laravel mantiene el correo en memoria y los OTP de Telegram desactivados.

- [Imagen oficial 3.5.4](https://hub.docker.com/r/n8nio/n8n/tags?name=3.5.4)
- [Webhooks detrás de un proxy](https://docs.n8n.io/deploy/host-n8n/configure-n8n/basic-configuration/configuration-examples/configure-webhook-urls-with-reverse-proxy/)
- [Render Free](https://render.com/docs/free)
- [Correo mediante Resend en Laravel 12](https://laravel.com/docs/12.x/mail#resend-driver)
