# PayPal Sandbox en Caja

Implementación preparada el **01-11-2026** en el código editable de La Petdiatria. Es una integración de **pruebas con dinero ficticio**, sin modalidad Live. La existencia de estos archivos y las pruebas automatizadas locales no acredita un cobro contra PayPal ni un despliegue en AWS.

## Qué hace

Recepción abre **Caja → Nuevo Cobro**, selecciona una atención con saldo pendiente, elige **PayPal** e indica el importe en bolivianos. Puede ser un abono parcial, sin descuento adicional en este flujo. El servidor calcula el importe de prueba en USD y crea una orden en PayPal. La pantalla permite abrir el checkout alojado, copiar su enlace o enviarlo al correo registrado del propietario de esa atención. El propietario no necesita una cuenta en el sistema veterinario.

El envío por correo requiere configurar en el servidor un servicio de correo que realmente entregue mensajes (`MAIL_MAILER`, conexión y remitente). Los transportes `log` y `array` no envían correos y el sistema mostrará un aviso. Se requiere un correo válido en la ficha del propietario. La operación es de prueba: no mueve dinero real, pero un pago confirmado sí afecta los saldos de la base usada, por lo que debe utilizarse una base de demostración.

El acceso **Caja y Cobros** está en el menú lateral y en el panel móvil **Módulos**; el acceso rápido móvil **Caja** también se muestra cuando el usuario puede ver Atenciones. Se respeta `canAccessModule('caja')`: por defecto acceden superadministración, administración y recepción; los permisos dinámicos existentes también se conservan. La dirección interna de caja es `/caja` y la de creación de pagos de prueba es `/caja/paypal`. La visibilidad del menú no demuestra qué versión está desplegada en AWS.

El intento pendiente queda separado de los ingresos. La confirmación se consulta en la API de PayPal y solo después se registra una vez el pago y su aplicación a la atención. Una redirección del navegador, un parámetro `token` o un mensaje de éxito del cliente no bastan para registrar el cobro. Las notificaciones repetidas y la consulta manual deben conservar el mismo registro.

**Usar una base y atenciones de demostración:** un pago confirmado de Sandbox aplica un abono ficticio a la atención y queda identificado como prueba en caja. No usarlo para cancelar deudas reales. Estos abonos aparecen en los ingresos y cierres de esa base de demostración. El formulario de cobro manual excluye y rechaza el método `PAYPAL SANDBOX`, y la anulación local de un pago vinculado está bloqueada: no devuelve dinero en PayPal. Esta integración no implementa reembolsos.

Si el saldo cambia antes de confirmar y ya no admite el importe, se registra el ingreso verificado, pero no se aplica a la atención: el intento queda en `REVISION` para conciliación manual. Si la primera consulta ya informa una captura reembolsada, tampoco se aplica y se solicita revisión. No se sincronizan automáticamente reembolsos posteriores de un recibo ya registrado.

Solo se admite un enlace pendiente por atención. Un error de red conserva el intento para recuperarlo desde el historial con el mismo identificador de solicitud. Volver por cancelación no revierte un pago ni invalida una orden que aún pueda aprobarse; se puede reutilizar el enlace pendiente. Una orden `VOIDED` confirmada directamente por PayPal libera la creación de otro intento. No se fuerza una nueva orden cuando el proveedor no puede confirmar el estado de la anterior.

## Cuenta y credenciales

1. Entrar en [PayPal Developer](https://developer.paypal.com/) con la cuenta PayPal habitual.
2. En Sandbox, abrir **Apps & Credentials** y usar o crear una aplicación REST asociada al vendedor de prueba.
3. Guardar el **Client ID** y **Secret** de esa aplicación en las propiedades de entorno del servidor. No son el correo y la contraseña de la cuenta compradora.
4. En [Sandbox Accounts](https://developer.paypal.com/dashboard/accounts), usar una cuenta **Personal** para el comprador y una cuenta **Business** para el vendedor. PayPal ofrece cuentas ficticias separadas con saldo de prueba.

La captura recibida muestra una cuenta Business de Sandbox con país `BO`. PayPal clasifica Bolivia como país de solo envío para cuentas reales, por lo que ese vendedor de prueba podría rechazar la recepción de pagos. Para simular una integración de un país receptor, crear una **cuenta Business adicional exclusivamente en Sandbox** en un país que permita recibir y asociar la aplicación a esa cuenta. La cuenta compradora de prueba de Bolivia puede servir para pagar. Esto no cambia ni habilita el país de la cuenta real de la clínica.

Fuentes oficiales: [Sandbox y cuentas de prueba](https://developer.paypal.com/sandbox-testing/accounts), [guía de integración](https://developer.paypal.com/checkout/integrate), [países y capacidades del vendedor](https://developer.paypal.com/platforms/seller-onboarding).

## Configuración de AWS

En las propiedades de entorno de Elastic Beanstalk configurar:

| Variable | Valor |
| --- | --- |
| `PAYPAL_ENABLED` | `true` para habilitar las pruebas |
| `PAYPAL_CLIENT_ID` | Client ID de la aplicación Sandbox del vendedor |
| `PAYPAL_CLIENT_SECRET` | Secret de esa misma aplicación Sandbox |
| `PAYPAL_BOB_PER_USD` | Tasa positiva explícita para la demostración: bolivianos por USD 1 |
| `PAYPAL_WEBHOOK_ID` | Identificador del webhook creado para esa aplicación |

No hay tasa predeterminada ni consulta a un tipo de cambio oficial. Elegir una tasa de prueba, comunicarla en la demostración y conservarla en cada intento. El importe de USD se redondea a dos decimales. El cálculo recibido del navegador no es autoritativo.

El ZIP de despliegue no contiene `.env`, claves PayPal ni credenciales de compradores. Las propiedades del servidor no se configuran desde este documento. Después de modificarlas, reiniciar el entorno o actualizar la caché de configuración conforme al procedimiento de despliegue. La migración de la tabla de intentos se ejecuta con `php artisan migrate --force`; el proyecto ya incluye un comando de migración para Elastic Beanstalk en `.ebextensions/03_migrate.config`.

La API usada es exclusivamente `https://api-m.sandbox.paypal.com`. No se convierte en producción sustituyendo credenciales. El modo Live requiere otro análisis de elegibilidad, moneda, seguridad y pruebas, y no está implementado.

## URL y notificaciones

Configurar `APP_URL` con la dirección pública efectiva de la aplicación. Los enlaces de retorno y cancelación se generan para el intento creado. El retorno muestra una página mínima que no publica nombres, datos clínicos, notas internas ni recibos. Recepción puede consultar el resultado desde su sesión de caja.

Para recibir webhooks, la aplicación necesita **HTTPS público con certificado válido**. La configuración HTTP temporal existente no se cambia automáticamente con esta integración. Mientras continúe HTTP, no debe darse por verificada la recepción de webhooks; el retorno del comprador y la consulta manual a PayPal son las vías de recuperación que deben probarse con el entorno efectivo.

En la configuración de la aplicación Sandbox, añadir el webhook:

`https://TU-DOMINIO/pagos/paypal/webhook`

Sustituir `TU-DOMINIO` por la dirección HTTPS real. Suscribirse a estos eventos:

- `CHECKOUT.ORDER.APPROVED`
- `PAYMENT.CAPTURE.COMPLETED`
- `PAYMENT.CAPTURE.DENIED`
- `PAYMENT.CAPTURE.PENDING`

Guardar el identificador resultante en `PAYPAL_WEBHOOK_ID`. El servidor valida la firma mediante la API de PayPal y consulta la operación antes de aplicar el pago. El webhook público es una excepción puntual a sesión y CSRF, protegida por esa validación; los formularios internos mantienen autenticación, permiso de caja y CSRF.

El simulador de eventos del panel no reproduce una notificación firmada de una transacción: para verificar este flujo completo se necesita un pago real del entorno Sandbox. El identificador del webhook puede quedar sin definir mientras se comprueba el retorno y la consulta manual, pero las notificaciones automáticas se rechazan hasta configurarlo.

Fuentes oficiales: [Orders API](https://developer.paypal.com/api/orders/v2), [Webhooks API y verificación de firma](https://developer.paypal.com/api/webhooks/v1).

## Comprobación en AWS pendiente

Después de cargar el paquete y configurar las propiedades, verificar:

1. La migración se completó y usuarios sin acceso a caja no pueden crear ni consultar intentos internos.
2. Crear un pago muestra Bs, USD, tasa e indicación visible de Sandbox; aún no aparece como ingreso.
3. Abrir el enlace en otro navegador o celular y pagar con la cuenta Personal de Sandbox.
4. Confirmar el cobro desde el retorno, el webhook o **Consultar estado con PayPal**. Verificar saldo de Sandbox del vendedor, recibo único y saldo de la atención.
5. Repetir la consulta y reenviar una notificación: no deben aparecer recibos duplicados.
6. Cancelar otro intento y simular rechazo o error: no debe registrarse un ingreso confirmado.
7. Probar el caso en que el saldo de la atención cambia antes de la confirmación; revisar la operación en caja sin forzar un segundo cobro.

La prueba completa con cuentas Sandbox y servidor desplegado sigue pendiente hasta ejecutarla en ese entorno. Un resultado local con respuestas simuladas verifica lógica aislada, no comunicación real con PayPal, HTTPS ni permisos efectivos de AWS.

## Verificación local del 01-11-2026

PHP 8.5.12 y SQLite en memoria: **85 pruebas y 350 comprobaciones correctas** en la suite completa; **39 pruebas y 160 comprobaciones** corresponden a PayPal. Las llamadas HTTP se simulan y se bloquean las solicitudes no previstas. Se comprueban creación sin ingreso, conversión fijada por el servidor, datos remotos alterados, captura pendiente, repetición de retornos y webhooks, firma inválida, recuperación de errores, saldo cambiado, permisos, privacidad, vistas, órdenes `VOIDED`, rechazo de PayPal manual y bloqueo de anulación local. Las siete rutas de la integración se verificaron con `route:list`. Estas pruebas no sustituyen una verificación en PostgreSQL ni un pago Sandbox en AWS.
