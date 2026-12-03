# Acceso HTTP temporal a Elastic Beanstalk

Configuración preparada el 01-11-2026 para el dominio indicado por el usuario, sin comprobar su certificado ni acceder a AWS.

El paquete incluye `.ebextensions/05_http_access.config` con estas propiedades:

```text
APP_ENV=production
APP_URL=http://mi-app-laravel-env.eba-zpp3ijte.us-east-2.elasticbeanstalk.com
FORCE_HTTPS=false
SESSION_SECURE_COOKIE=false
```

Las propiedades ya establecidas en la consola de Elastic Beanstalk prevalecen sobre las del paquete. Antes de desplegar, comprobar en **Configuración → Actualizaciones, monitorización y registro → Propiedades del entorno** que esos valores coincidan. No cambiar `APP_KEY`, credenciales ni conexiones a la base de datos. El paquete no incluye `.env`.

`config/app.php` interpreta `FORCE_HTTPS`; `app/Providers/AppServiceProvider.php` utiliza esa opción en lugar de forzar HTTPS por el solo hecho de estar en producción. Si no se define la opción, se conserva el criterio anterior. `app/Http/Middleware/SecurityHeadersMiddleware.php` envía HSTS únicamente cuando la petición se reconoce como HTTPS. Se mantiene el reconocimiento de proxies ya existente.

Tras desplegar, comprobar que `http://mi-app-laravel-env.eba-zpp3ijte.us-east-2.elasticbeanstalk.com/` redirija a `/login` conservando HTTP. Un 302 en `/` es esperado: el código envía al usuario al inicio de sesión. Para el balanceador, usar `/health` o `/up`, que responden 200 sin sesión, en vez de `/`. Comprobar además que el formulario cargue y el inicio de sesión conserve la sesión; las pruebas locales no acreditan autenticación real en AWS.

Este modo permite transportar sesiones por HTTP y está previsto como medida temporal. Al habilitar un dominio con certificado, actualizar `APP_URL` a HTTPS y establecer `FORCE_HTTPS=true` y `SESSION_SECURE_COOKIE=true`, tanto en la consola como en `.ebextensions/05_http_access.config`. El hook de despliegue existente ejecuta `config:cache`; comprobar su resultado en los registros del despliegue.

El aviso `types_hash` es un asunto separado: no demuestra qué protocolo contiene la cabecera `Location` ni qué versión se desplegó. Para diagnosticarlo faltan los registros originales y la configuración efectiva de Nginx.
