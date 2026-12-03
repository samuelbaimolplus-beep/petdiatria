# Guía Práctica de Pruebas: Verificación de Seguridad en Petdiatria

Esta guía te explica paso a paso **cómo y dónde probar cada uno de los cambios y correcciones de seguridad** implementados en la aplicación, tanto desde el navegador web (interfaz visual), como desde herramientas de desarrollo o API.

---

## Índice Rápido de Pruebas

1. [Pruebas en la Interfaz Web (Navegador)](#1-pruebas-en-la-interfaz-web-navegador)
   - 1.1 Prevención de XSS en Recordatorios e Historial Clínico
   - 1.2 Restricción de Creación de Usuarios desde Profesionales
   - 1.3 Aislamiento de Información Clínica en Atenciones
   - 1.4 Descarga y Visualización Protegida de Estudios Clínicos
   - 1.5 Protección en Buscador Global y Notificaciones
2. [Pruebas de Autenticación, Sesiones y 2FA](#2-pruebas-de-autenticaci%C3%B3n-sesiones-y-2fa)
   - 2.1 Cifrado y Protección Anti-Replay en 2FA TOTP
   - 2.2 Revocación Inmediata de Sesiones al Cambiar Contraseña
   - 2.3 Limitación de Tasa (Rate Limiting) en Recuperación de Cuenta
   - 2.4 Neutralización del Oráculo de Verificación de Correo
3. [Pruebas de Integridad Financiera y Caja](#3-pruebas-de-integridad-financiera-y-caja)
   - 3.1 Imposibilidad de Eliminar Pagos (Trazabilidad Contable)
   - 3.2 Precios de Catálogo Forzados en Ventas
   - 3.3 Bloqueo de Modificaciones en Ventas y Atenciones Cerradas
4. [Pruebas de Red, Cabeceras y Respuestas de Error](#4-pruebas-de-red-cabeceras-y-respuestas-de-error)
   - 4.1 Comprobación de Cabeceras HSTS y CSP
   - 4.2 Sanitización de Respuestas de Error JSON
5. [Ejecución de la Suite de Pruebas Automatizada](#5-ejecuci%C3%B3n-de-la-suite-de-pruebas-automatizada)

---

## 1. Pruebas en la Interfaz Web (Navegador)

### 1.1 Prevención de XSS en Recordatorios e Historial Clínico (SEC-03, SEC-04)
* **Dónde probar:**
  - Módulo **Recordatorios** → *Crear Recordatorio*.
  - Módulo **Historial Clínico** → *Ver Expediente de Paciente*.
  - Módulo **Usuarios** → *Listado de Usuarios (Modales de Acción)*.
* **Cómo probar:**
  1. En la URL del navegador al crear un recordatorio, intenta colocar parámetros alterados como `?id_paciente=1"><script>alert(1)</script>`.
  2. En el nombre de un paciente, diagnóstico o motivo de internación, coloca un texto con comillas y etiquetas como `Prueba " onmouseover="alert('xss')`.
* **Resultado esperado:**
  - El sistema muestra el texto de forma literal y segura.
  - Ningún código JavaScript se ejecuta en el navegador. Las variables en directivas de Alpine.js (`x-data`, `@click`) ahora utilizan `Js::from()` evitando escapes rotos.

---

### 1.2 Restricción de Creación de Usuarios desde Profesionales (SEC-01)
* **Dónde probar:** Módulo **Profesionales** → *Nuevo Profesional* o *Editar Profesional*.
* **Cómo probar:**
  1. Inicia sesión con un usuario que tenga rol `ADMIN` o `RECEPCION`.
  2. Intenta crear un profesional marcando la casilla de *Crear Usuario del Sistema*.
  3. Revisa la lista de roles disponibles para asignar.
* **Resultado esperado:**
  - Un usuario administrativo no puede asignar el rol `SUPER_ADMIN`.
  - Roles subordinados no tienen permitido crear cuentas con jerarquía superior ni pueden alterar su propio rol en sesión activa.

---

### 1.3 Aislamiento de Información Clínica en Atenciones (SEC-05)
* **Dónde probar:** Módulo **Atenciones** → *Detalle de la Atención*.
* **Cómo probar:**
  1. Inicia sesión con un rol no veterinario (por ejemplo, `RECEPCION`, `SPA` o `TRANSPORTE`).
  2. Abre una atención veterinaria existente.
* **Resultado esperado:**
  - Las pestañas y bloques de **Diagnósticos**, **Recetas Médicas**, **Tratamientos** y **Ficha Clínica** quedan ocultos y protegidos para el personal no clínico.
  - El usuario operativo solo puede ver y gestionar los servicios y cobros autorizados a su rol.

---

### 1.4 Descarga y Visualización Protegida de Estudios Clínicos (SEC-11, OBS-05, OBS-11)
* **Dónde probar:** Módulo **Historial Clínico** → Pestaña *Estudios de Laboratorio*.
* **Cómo probar:**
  1. Sube un archivo de estudio (PDF o imagen).
  2. Haz clic en el botón para ver o descargar el estudio adjunto.
  3. Observa la URL que se abre en la barra de direcciones del navegador.
* **Resultado esperado:**
  - La URL ya **no apunta** a la carpeta pública `/storage/estudios/...` (donde cualquiera con el enlace podía verlo).
  - La URL ahora es una ruta interna protegida: `/historial/estudios/{id}/archivo`.
  - Si copias ese enlace y lo abres en una ventana de incógnito sin haber iniciado sesión, el servidor rechaza el acceso con `401 / 403 Forbidden`.

---

### 1.5 Protección en Buscador Global y Notificaciones (SEC-21)
* **Dónde probar:** Barra de **Búsqueda Global** (superior) y **Campana de Notificaciones**.
* **Cómo probar:**
  1. Inicia sesión con un rol sin acceso a Clientes o Historial Clínico (por ejemplo `TRANSPORTE`).
  2. Escribe el nombre de una mascota en el buscador global.
  3. Revisa las alertas en la campana de notificaciones.
* **Resultado esperado:**
  - El buscador global no divulga registros clínicos ni propietarios que el rol no tiene autorizado consultar.
  - La campana de notificaciones no entrega resúmenes de inventario crítico o citas médicas a roles que no tienen dichos módulos asignados.

---

## 2. Pruebas de Autenticación, Sesiones y 2FA

### 2.1 Cifrado y Protección Anti-Replay en 2FA TOTP (SEC-15, SEC-16)
* **Dónde probar:** **Mi Perfil** (`/perfil`) y pantalla de **Login con 2FA** (`/login/2fa`).
* **Cómo probar:**
  1. Activa el 2FA en tu perfil escaneando el código QR con Google Authenticator o Microsoft Authenticator.
  2. Cierra sesión y vuelve a iniciar ingresando tu usuario y contraseña.
  3. En la pantalla del código de 6 dígitos, introduce el código actual.
  4. Inmediatamente después de iniciar sesión, vuelve a intentar enviar el mismo código de 6 dígitos (por ejemplo recargando la petición o en una segunda pestaña antes de que pasen los 30 segundos).
* **Resultado esperado:**
  - El primer intento entra correctamente.
  - El segundo intento es rechazado con el mensaje *"Código de autenticación inválido o ya utilizado"*.
  - En la base de datos, el secreto `two_factor_secret` está completamente cifrado y no es legible a simple vista.

---

### 2.2 Revocación Inmediata de Sesiones al Cambiar Contraseña (SEC-09)
* **Dónde probar:** Dos navegadores distintos (o una ventana normal y otra en Modo Incógnito).
* **Cómo probar:**
  1. Inicia sesión con tu usuario en el **Navegador A** (ej. Chrome normal).
  2. Inicia sesión con el mismo usuario en el **Navegador B** (ej. Chrome Incógnito o Firefox).
  3. En el **Navegador A**, ve a `/perfil` y cambia tu contraseña.
  4. Ve al **Navegador B** y haz clic en cualquier sección (ej. *Citas* o *Dashboard*).
* **Resultado esperado:**
  - El **Navegador B** es expulsado automáticamente y redirigido al inicio de sesión (`/login`), ya que su sesión previa quedó invalidada por el cambio de credenciales.

---

### 2.3 Limitación de Tasa (Rate Limiting) en Recuperación de Cuenta (SEC-20)
* **Dónde probar:** Pantalla de recuperación de contraseña (`/recuperar-contrasena`).
* **Cómo probar:**
  1. Abre la página `/recuperar-contrasena`.
  2. Escribe un correo de prueba y pulsa *Enviar Código OTP*.
  3. Pulsa repetidamente y de forma continua el botón de envío 6 veces seguidas dentro del mismo minuto.
* **Resultado esperado:**
  - A partir del 6º intento, el servidor bloquea la solicitud y responde con error **HTTP 429 (Too Many Requests)** con el mensaje *"Demasiados intentos. Por favor espere antes de reintentar"*.

---

### 2.4 Neutralización del Oráculo de Verificación de Correo (SEC-08)
* **Dónde probar:** Barra de direcciones del navegador.
* **Cómo probar:**
  1. Intenta acceder manualmente a la URL: `https://tudominio.com/verificar-email/token_invalido_12345`.
* **Resultado esperado:**
  - Redirige de manera limpia a la pantalla de activación (`/activar-cuenta`) con un aviso genérico.
  - No expone en la sesión ningún nombre de usuario ni permite adivinar si el token existe o no.

---

## 3. Pruebas de Integridad Financiera y Caja

### 3.1 Imposibilidad de Eliminar Pagos (SEC-12)
* **Dónde probar:** Módulo **Caja** y API de Pagos.
* **Cómo probar:**
  1. En el módulo de Caja, revisa los pagos registrados.
  2. Si intentas realizar una petición `DELETE` a `/api/v1/pagos/{id_pago}` (por ejemplo desde Postman o consola del navegador).
* **Resultado esperado:**
  - La petición es rechazada con un código **403 Forbidden** y el mensaje:
    > *"Los registros de pago no pueden eliminarse físicamente para garantizar la trazabilidad contable."*
  - El pago no se borra de la base de datos bajo ninguna circunstancia.

---

### 3.2 Precios de Catálogo Forzados en Ventas (SEC-12)
* **Dónde probar:** API / Proceso de Ventas en Pet Shop (`/api/v1/detalle_ventas`).
* **Cómo probar:**
  1. En una venta en curso, selecciona un producto cuyo precio oficial en catálogo sea $50.
  2. Intenta enviar una petición POST manipulada enviando `precio_unitario: 1.00`.
* **Resultado esperado:**
  - El controlador de Laravel ignora el precio enviado por el cliente y toma obligatoriamente el valor real de `Producto::$precio_venta` ($50), a menos que el usuario sea Super-Admin con permiso expreso de descuento.

---

### 3.3 Bloqueo de Modificaciones en Ventas y Atenciones Cerradas (SEC-13)
* **Dónde probar:** Ventas o Atenciones con estado `FINALIZADA`, `PAGADA` o `CANCELADA`.
* **Cómo probar:**
  1. Localiza una atención o venta que ya esté finalizada y cerrada.
  2. Intenta agregarle un nuevo servicio, medicamento o detalle de producto.
* **Resultado esperado:**
  - El sistema rechaza la operación con error indicando que no se pueden agregar ni alterar detalles en operaciones ya consolidadas o pagadas.

---

## 4. Pruebas de Red, Cabeceras y Respuestas de Error

### 4.1 Comprobación de Cabeceras HSTS y CSP (SEC-10, SEC-24)
* **Dónde probar:** En cualquier pantalla usando las herramientas de desarrollador (**F12**).
* **Cómo probar:**
  1. Presiona `F12` en el navegador y dirígete a la pestaña **Network** (Red).
  2. Recarga la página (por ejemplo en `/login`).
  3. Haz clic en la primera petición (el documento HTML principal).
  4. Revisa la sección **Response Headers** (Cabeceras de respuesta).
* **Resultado esperado:**
  Deberás observar las siguientes cabeceras activas:
  ```http
  Strict-Transport-Security: max-age=31536000; includeSubDomains; preload
  X-Frame-Options: SAMEORIGIN
  X-Content-Type-Options: nosniff
  X-XSS-Protection: 1; mode=block
  Content-Security-Policy: default-src 'self' ... object-src 'none'; base-uri 'self';
  ```

---

### 4.2 Sanitización de Respuestas de Error JSON (SEC-22)
* **Dónde probar:** Solicitudes JSON a rutas con error o sin token CSRF.
* **Cómo probar:**
  1. Envía una petición POST a `/login` con la cabecera `Accept: application/json` sin enviar el token CSRF.
* **Resultado esperado:**
  - El servidor devuelve código `419` o `500` con un mensaje JSON limpio:
    ```json
    {
      "message": "CSRF token mismatch.",
      "status": 419
    }
    ```
  - **Ya no muestra** rutas de carpetas de Linux (`/var/app/...`), ni nombres de archivos internos ni trazas de excepciones (`trace`).

---

## 5. Ejecución de la Suite de Pruebas Automatizada

Puedes ejecutar en cualquier momento todas las pruebas de regresión de seguridad de forma automática en tu terminal local con el siguiente comando:

```powershell
php artisan test
```

### Qué valida este comando:
1. `test_security_headers_and_csp_enforcement`: Valida cabeceras HSTS y CSP.
2. `test_orphan_verify_email_route_redirects_safely_without_leaking_token_validity`: Valida el anti-oráculo de verificación.
3. `test_two_factor_secret_is_encrypted_at_rest_and_transparently_decrypted`: Valida cifrado AES-256 de 2FA.
4. `test_totp_service_prevents_replay_attacks_within_same_window`: Valida protección contra repetición de códigos TOTP.
5. `test_audit_service_redacts_sensitive_keys_recursively`: Valida redacción de contraseñas y pines en bitácora.
6. `test_usuario_get_remember_token_name_returns_null`: Valida compatibilidad del modelo Usuario.
7. `test_usuario_with_inactive_role_defaults_to_sin_rol_and_denies_module_access`: Valida exclusión de roles inactivos.
8. `test_can_access_module_distinguishes_view_from_write_on_dynamic_permissions`: Valida permisos lectura vs escritura.
9. `test_pago_destroy_aborts_with_403_to_preserve_audit_trail`: Valida inmutabilidad de pagos contables.
10. `test_password_reset_routes_have_throttle_middleware_active`: Valida el limitador de tasa (rate limiting).
11. `test_api_v1_requires_authentication`: Valida que la API no responda sin sesión activa.
12. `test_api_v1_module_authorization_blocks_unauthorized_clinical_access`: Valida bloqueo a módulos clínicos no autorizados.
13. `test_usuario_api_store_requires_password_validation_and_hashes`: Valida rechazo de `password_hash` crudo en la API.
