# API de Petdiatría para n8n

Configura la URL base de Petdiatría en el entorno de n8n. Las rutas tienen el prefijo `/api/integraciones/n8n`. Todas requieren `Authorization: Bearer <N8N_API_TOKEN>`. Guarda ese valor como credencial de n8n.

## Configurar el workflow de Telegram

El archivo [petdiatria-telegram.json](../n8n/petdiatria-telegram.json) se importa inactivo. Para configurar la instancia local sin editar nodos, guarda una clave temporal de n8n en el `.env` local como `N8N_ADMIN_API_KEY`. El configurador usa la API oficial de `127.0.0.1:5678`, prepara la tabla `petdiatria_telegram`, vincula las credenciales y actualiza el workflow importado.

```bash
php n8n/configurar-local.php
php n8n/configurar-local.php --publicar
```

El segundo comando publica la versión guardada y, si corresponde, desactiva el workflow anterior que usa la misma credencial de Telegram. Si falla la publicación, intenta restaurar el workflow anterior. El configurador busca una credencial de Telegram ya existente y conserva las credenciales que encuentra vinculadas. Si se necesita una nueva credencial para Laravel, la crea mediante la API con `Authorization` y `Bearer <N8N_API_TOKEN>`. Retira la clave administrativa del `.env` y revócala desde n8n cuando termines.

El bot usa exclusivamente mensajes de chats privados. Obtiene el destino de `message.chat.id` y construye el canal con el remitente de Telegram. El trigger valida el encabezado secreto del webhook de Telegram. Laravel cifra y autentica el estado para el mismo canal antes de guardarlo en la Data Table. La tabla contiene `canal` (String), `estado` (String cifrado) y `vence` (Date), y se limpia cada 15 minutos. El guardado del historial y del progreso está desactivado. `/salir` revoca el token en Laravel y descarta el estado guardado del chat.

### Probar desde Telegram

1. Envía `/start` a `@PetdiatriaBot` y elige **Servicios y precios**. Comprueba que el catálogo coincida con Laravel.
2. Elige **Mis mascotas** y verifica tu identidad con un propietario de prueba. Usa el código del registro de Laravel en el entorno local. Luego vuelve al menú y elige otra vez **Mis mascotas**.
3. Elige **Horarios y citas**, selecciona una mascota y un servicio por su posición en la lista, y escribe una fecha como DD/MM/AAAA. Selecciona un horario y confirma el envío. Si el servicio requiere aprobación, el bot avisa que el horario sigue libre.
4. En Laravel, abre **Agenda y Citas → Solicitudes por chat** con un usuario de recepción o administrador. Selecciona **Verificar y confirmar**. Desde **Mis citas** se puede consultar el resultado, solicitar otro horario o cancelar.
5. Elige `/menu` para interrumpir cualquier paso o `/salir` para borrar la sesión del chat. `/reenviar` está disponible mientras se espera un OTP.

Si configuras los nodos manualmente, asigna **Telegram API** a **Telegram Trigger** y **Responder en Telegram**, y **Header Auth** a todos los nodos HTTP. Usa la misma credencial de Telegram en **Enviar aviso en Telegram**. La URL local de Laravel desde Docker es `http://host.docker.internal:8000`. Si cambia, actualiza **Identificar chat** y las tres solicitudes HTTP de avisos programados.

## Identificadores de canal

Laravel admite `telegram:1568110530` para Telegram y `whatsapp:59170000001` para WhatsApp. Usa los dígitos del identificador del remitente que entrega el proveedor, sin signo, prefijo telefónico `+` ni separadores. El canal vincula la sesión a la conversación. El carnet y el OTP verifican la identidad del propietario.

## Endpoints

| Método y ruta | Entrada | Respuesta |
| --- | --- | --- |
| `GET /ping` | Bearer | `200` con `status` y `sistema` |
| `GET /servicios` | Bearer | `200` con `servicios` activos y su `precio_base` |
| `POST /verificacion/solicitar` | Bearer, `documento`, `canal_id` | `202` con un mensaje genérico |
| `POST /verificacion/confirmar` | Bearer, `documento`, `canal_id`, `codigo` | `200` con `token_sesion` y `expira_en` |
| `GET /mascotas` | Bearer y sesión | `200` con `mascotas` del propietario |
| `GET /mascotas/{id}` | Bearer y sesión | `200` con `mascota` o `404` |
| `POST /mascotas` | Bearer, sesión, `nombre`, `id_especie`, `clave` | Mascota provisional pendiente de validación |
| `GET /especies` | Bearer y sesión | Especies del catálogo para el alta provisional |
| `GET /razas?nombre=...` | Bearer y sesión | Lista de razas que coinciden |
| `GET /citas` | Bearer y sesión | Citas y solicitudes próximas |
| `GET /citas/{id}` | Bearer y sesión del propietario | Detalle y acciones disponibles según el estado de la cita |
| `POST /citas` | Bearer, sesión, `id_paciente`, `id_servicio`, `id_profesional`, `inicio`, `clave` | Confirmación o solicitud pendiente |
| `POST /citas/{id}/reprogramar` | Mismos campos que una solicitud de cita | Confirmación o solicitud pendiente |
| `POST /citas/{id}/cancelar` | Bearer, sesión y `motivo` | Confirmación de la cancelación |
| `POST /solicitudes/{id}/retirar` | Bearer y sesión | Retiro de la solicitud |
| `GET /suscripciones` | Bearer y sesión | Lista para seleccionar una suscripción |
| `GET /suscripciones/{id}` | Bearer y sesión del propietario | Saldo, estado, fechas y detalle de sesiones cuando existen |
| `GET /recordatorios` | Bearer y sesión | Recordatorios registrados en Laravel |
| `POST /recepcion` | Bearer, sesión, `motivo` y `clave` | Solicitud visible en la bandeja de recepción |
| `POST /agenda/preparar` | Bearer, sesión, `id_paciente`, `id_servicio` y, si se solicita, `peso_kg` o `id_raza` | Duración, precio, modalidad y opciones de fecha, o el dato que falta para calcular la duración |
| `POST /agenda/fecha` | Bearer, sesión y `fecha` en formato `DD/MM`, `DD/MM/AA`, `DD/MM/AAAA` o ISO | Fecha válida en formato ISO |
| `POST /agenda/recepcion` | Bearer, sesión, `id_paciente`, `id_servicio` y `fecha` ISO | Solicitud con servicio y fecha preferida, sin reservar un horario |
| `POST /disponibilidad` | Bearer, sesión, `fecha`, `id_paciente`, `servicios`, filtros opcionales e `id_cita` para reprogramar | `200` con `estado`, `fecha`, `duracion_minutos` y `profesionales`. `422` con `AGENDA_SIN_CONFIGURAR` si faltan profesionales habilitados o turnos activos |
| `POST /agenda/resumen` | Bearer, sesión, `id_paciente`, `id_servicio`, `inicio` y, si corresponde, `id_profesional` e `id_cita` | Resumen vigente. Laravel elige un profesional disponible si se omite `id_profesional` |

Para solicitar un código, envía el carnet como texto y conserva ceros iniciales.

```json
{"documento":"01234567","canal_id":"telegram:1568110530"}
```

En la confirmación añade el código de seis dígitos como texto.

```json
{"documento":"01234567","canal_id":"telegram:1568110530","codigo":"012345"}
```

Una confirmación correcta devuelve una sesión temporal.

```json
{"token_sesion":"<token>","expira_en":"2030-01-07T09:40:00-04:00"}
```

Envía ese token en `X-Petdiatria-Sesion` y el mismo canal en `X-Petdiatria-Canal` en las operaciones privadas. La API devuelve de cada mascota `id_paciente`, `nombre`, `id_raza` y `estado`. Conserva el token solo durante la sesión. Configura n8n para que las ejecuciones con documentos, OTP o tokens no persistan los datos de entrada ni salida.

Para disponibilidad, envía una fecha de hoy o posterior en la zona horaria de Petdiatría. Especifica entre uno y diez servicios activos. Puedes incluir `id_profesional` para filtrar o `id_vehiculo` para comprobar disponibilidad a domicilio.

```json
{"fecha":"2030-01-07","id_paciente":42,"servicios":[3],"id_profesional":8}
```

Laravel calcula la duración según la mascota y devuelve los intervalos futuros por profesional en la zona horaria de La Paz. Cada intervalo conserva `inicio`, `fin`, `hora`, `hora_fin` y `texto` en formato de 24 horas. `texto_visible` contiene el rango en AM y PM para la interfaz. Si la clínica configura `AGENDA_ANTICIPACION_MINUTOS`, Laravel aplica ese mínimo tanto al listar horarios como al guardarlos. El valor por defecto es cero.

## Registro provisional de mascotas

En Telegram, **Registrar mascota** pide el nombre y una especie del catálogo. La raza, el sexo y otros datos pueden quedar sin determinar. En **Clientes y mascotas**, abre la ficha original, confirma la identificación y elige **Marcar identificación como validada**. El peso y los signos vitales se registran durante la atención clínica.

En **Horarios y citas**, elige la mascota y el servicio. Laravel pide peso aproximado o raza solo cuando las reglas del servicio lo requieren. La raza se elige del catálogo de la especie. En la ficha web el personal puede consultar la raza y el peso declarados por separado, corregir el peso aproximado y validar la raza con el selector habitual. La información clínica verificada tiene prioridad y el peso declarado no se registra como signo vital.

Elige uno de los siete días que muestra Telegram o pulsa **Otra fecha**. Las fechas se interpretan en la zona horaria de La Paz y una fecha sin año se interpreta dentro del año actual. Tras consultar la agenda, el bot muestra cada hora de inicio una sola vez, en orden y en formato AM o PM. A continuación, el cliente elige uno de los profesionales disponibles para esa hora o deja que Laravel lo asigne. El resumen incluye la mascota, el servicio, el profesional, la fecha, el rango horario, la duración, el precio estimado y la modalidad. Laravel vuelve a comprobar la disponibilidad del profesional mostrado al confirmar. Si la pierde, el bot ofrece volver a horarios. Las reprogramaciones siguen el mismo flujo y excluyen la cita original de la comprobación de agenda. Si la consulta devuelve una fecha sin turnos libres, el cliente puede elegir otra fecha, contactar con recepción o volver al menú. Si faltan datos y el cliente selecciona **No lo sé**, puede enviar su fecha preferida a recepción. La solicitud aparece en **Solicitudes por chat** con la mascota, el servicio y la fecha, sin ocupar un horario.

## Alta de nuevos propietarios

En Telegram elige **Registrarme** y escribe los cuatro datos separados por `|`. Por ejemplo, `98765432 | Lucas | Mendoza | lucas.mendoza@example.com`. Si un dato tiene un formato inválido, el bot indica qué campo corregir. Envía de nuevo la línea completa. En desarrollo, consulta el código en el registro de Laravel y envía al bot únicamente los seis dígitos.

`POST /propietarios/alta/solicitar` recibe `documento`, `nombre`, `apellido1`, `email` y `canal_id`. Los campos `apellido2`, `telefono` y `direccion` son opcionales. El resultado es un `202` genérico. Si el carnet ya existe, el alta no envía un código ni modifica el propietario registrado.

```json
{
  "documento": "01234567",
  "nombre": "Ana",
  "apellido1": "Pérez",
  "email": "ana@example.test",
  "canal_id": "telegram:1568110530"
}
```

Para `POST /propietarios/alta/confirmar`, envía los mismos datos y agrega `"codigo":"012345"`. Devuelve `201` al crear el propietario o `401` si la confirmación falla. Después del alta, el propietario puede usar el flujo habitual de verificación para obtener una sesión. El menú incluye **Registrarme** para este flujo.

## Límites y errores

- `401` para credencial o sesión inválida, o confirmación fallida. El mensaje de confirmación indica cómo contactar a recepción.
- `404` para una mascota ajena o inexistente.
- `422` para datos inválidos, servicios no disponibles o falta de configuración de duración.
- `429` cuando se supera el límite general de la API.
- Un código vence a los cinco minutos y admite tres intentos. Tras usarlo correctamente, se consume y la sesión dura 30 minutos.
- Las solicitudes de OTP tienen una pausa de 60 segundos. Se admiten cinco por documento y diez por canal por ventana de una hora. Las confirmaciones se limitan a 15 por documento y 30 por canal por hora. La respuesta de solicitud sigue siendo `202` al alcanzar un límite.

En local, el correo OTP se escribe mediante el transporte `log`. En producción requiere `N8N_OTP_EMAIL_ENABLED=true` y un transporte de correo real configurado. Las pruebas usan el transporte en memoria.

## Reservas con aprobación

Cada servicio puede configurarse como **Con aprobación**, **Automática** o **Presencial** desde **Agenda y Citas → Solicitudes por chat** con un administrador. El valor inicial para servicios existentes es **Con aprobación**. Para solicitar una reserva, envía el inicio local en formato `AAAA-MM-DD HH:MM` y una `clave` estable para que los reintentos recuperen la misma solicitud.

Mientras la solicitud está pendiente, el horario sigue disponible. Recepción comprueba que el inicio siga vigente, el turno cubra la duración y el intervalo esté libre dentro de la misma transacción que confirma la cita. Si el horario venció o se ocupó, la solicitud sigue pendiente y queda visible en la bandeja para coordinar otro horario. La reprogramación por chat acepta citas con un solo servicio y sin domicilio ni atenciones iniciadas. Las demás se gestionan con recepción.

## Citas y suscripciones en Telegram

Desde **Mis citas**, elige una cita para revisar sus servicios, área, profesional, horario, precio estimado, modalidad y estado. Laravel habilita **Reprogramar cita** y **Cancelar cita** según sus reglas. Al cancelar una cita pide el motivo. Al retirar una solicitud pendiente basta con confirmar. Una reprogramación pendiente de aprobación conserva la cita original.

**Mis suscripciones** ofrece una consulta de solo lectura. Con el esquema contractual IMP01, el saldo distingue sesiones realizadas, programadas, perdidas y pendientes de reprogramación dentro de su plazo. Para suscripciones antiguas sin registro individual, se conserva el cálculo de consumo de la vista web y se informa qué datos no están registrados.

## Visitas coordinadas desde recepción

En **Agenda y Citas → Solicitudes por chat → Programar visita con varios servicios**, selecciona la mascota, el primer servicio, los servicios adicionales y el inicio deseado. Laravel propone sesiones separadas según las categorías del catálogo y las agendas de los profesionales. Si un servicio no cabe inmediatamente, muestra la alternativa del mismo día y la espera. Si falta algún servicio, recepción puede cambiar la fecha o aceptar explícitamente una reserva parcial. La confirmación vuelve a comprobar los horarios en una sola transacción y conserva el estado pendiente para los servicios que requieren aprobación.

## Conversaciones de recepción

En **Agenda y Citas → Solicitudes por chat**, abre la solicitud y pulsa **Atender solicitud** para asignártela. Abrir el historial conserva el estado. El personal autorizado puede consultar la conversación y la ficha del propietario según sus permisos. El recepcionista asignado responde, marca mensajes visibles como leídos y cierra la conversación. La bandeja permite consultar conversaciones cerradas.

Para activar el chat, aplica la migración `2026_12_08_113341_add_chat_to_n8n_contactos_recepcion.php` en la base autorizada y configura `N8N_RECEPCION_CHAT_ACTIVO=true`. Telegram vincula el chat al propietario mediante OTP. Las solicitudes existentes pueden reutilizar una verificación previa inequívoca. Si se verifica ese chat para otro propietario, el vínculo anterior se invalida y se cierra su atención abierta.

El workflow consulta `POST /recepcion/mensajes/entrada` antes de abrir el menú. Durante la atención, los mensajes de texto se guardan en PostgreSQL aunque haya vencido la sesión del menú. El aviso de cierre indica al propietario que vuelva con `/menu`. Los avisos de inicio, cierre y mensajes web salen de la cola de recepción que n8n consulta cada minuto. Un fallo confirmado se puede reintentar desde el historial. Si el resultado del envío es incierto, se conserva para revisión y se evita un reenvío automático.

## Avisos sobre el estado de citas

Telegram puede avisar cuando se recibe una solicitud pendiente, cuando recepción confirma o rechaza una solicitud, cuando se reprograma o cancela una cita y cuando se necesita otro horario. Si el turno se ocupa o vence antes de la aprobación, la solicitud conserva su estado pendiente y se registra el aviso para elegir otro horario. Recepción también puede pedirlo desde **Solicitudes por chat**.

Aplicar la migración `2026_12_08_113340_create_n8n_eventos_cita_tables.php` en el entorno autorizado antes de habilitar `N8N_EVENTOS_CITA_ACTIVOS=true`. Para limitar el envío, configurar `N8N_EVENTOS_CITA_CANAL` con el chat verificado y `N8N_EVENTOS_CITA_PROPIETARIO` con su propietario. El propietario verifica su identidad por OTP y escribe `/citas_on` en ese chat. `/citas_off` retira el consentimiento. Cerrar o dejar vencer la sesión del bot conserva la preferencia. Verificar el mismo chat para otro propietario invalida la vinculación anterior.

La operación y el aviso se guardan en una misma transacción. n8n reclama avisos confirmados en la base cada minuto y registra el resultado en Laravel. Los límites de Telegram permiten un reintento con espera. Si Telegram pudo haber recibido el mensaje y el resultado se desconoce, la entrega queda en `INCIERTO` para revisión, sin reenviarse automáticamente. El resultado de Telegram nunca cambia el estado de la cita.

Los endpoints `POST /eventos-cita/entregas/reclamar` y `POST /eventos-cita/entregas/{id}/resultado` requieren el Bearer de n8n. El resultado debe incluir el identificador del reclamo vigente. La preferencia se guarda mediante `PUT /eventos-cita/preferencia` con una sesión verificada. `N8N_RECORDATORIOS_ACTIVOS=false` mantiene desactivados los envíos programados durante esta prueba.

## Avisos programados

El comando `/recordatorios` muestra los recordatorios registrados. `/avisos_on` y `/avisos_off` permiten elegir si se reciben avisos en ese chat después de verificar la identidad. Laravel prepara avisos de próximas citas, recordatorios clínicos registrados y vencimientos de suscripciones. El workflow revisa cada 15 minutos y registra el resultado de cada envío. Un envío reclamado no se vuelve a intentar automáticamente.

En la demostración local, deja `N8N_RECORDATORIOS_ACTIVOS` en `false`. Los envíos programados requieren habilitar esa opción explícitamente y el consentimiento del propietario.

## Arranque local tras reiniciar

```bash
sudo systemctl start docker
sudo docker start petdiatria-db
sudo docker compose -f /home/samuel/petdiatria-automation/compose.yaml up -d
cd /home/samuel/Escritorio/petdiatria
npm run build
php artisan serve --host=0.0.0.0 --port=8000
```

Mantén activo el túnel de Cloudflare configurado para el webhook de Telegram. Si lo ejecutabas desde una terminal, vuelve a iniciar esa misma instancia del túnel. Comprueba `/health` en Laravel y `/healthz` en n8n antes de probar el bot.

En Docker Compose, configura la URL pública con `N8N_WEBHOOK_URL` (no `WEBHOOK_URL`) y recrea únicamente el servicio `n8n` cuando cambie la dirección del túnel. Conserva los volúmenes `n8n_data` y `postgres_data`.

## Comprobaciones pendientes antes de la presentación

El workflow se republicó y se verificó que la versión activa coincide con el archivo del proyecto. Las pruebas dirigidas de PostgreSQL terminaron con 9 pruebas y 157 aserciones. La ejecución aislada de n8n alcanzó la confirmación automática, el detalle de cita y la consulta de disponibilidad para reprogramar excluyendo la cita original. Se omitió el resto de esa ejecución porque el entorno se cerraba al repetirla.

En la prueba manual con Lucas Mendoza, verificar la confirmación final de una reprogramación, la cancelación con motivo y la consulta del saldo de una suscripción desde Telegram. Comprobar también que el aviso de una aprobación desde recepción llegue al chat verificado de Lucas. Los recordatorios automáticos deben seguir desactivados.
