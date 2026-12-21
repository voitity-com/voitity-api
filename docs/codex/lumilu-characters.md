# Lumilu: fotos, parecido e idempotencia

`ProcessLumiluAvatar` depende de `CharacterClient`. `CharacterManager` resuelve el adaptador Runway de Lumilu, que delega transporte y DTO en el servicio VideoAI existente. No hay claves en Unity ni un proveedor independiente. `CharacterPrompt` da prioridad a rasgos reconocibles de la única foto de referencia, con estilo 3D de animación familiar; no envía nombre, correo ni identificadores al prompt.

El POST existente recibe `requestId` UUID. La migración aditiva guarda `request_id` e `input_hash` en el esquema `lumilu`. Repetir propietario/clave/contenido devuelve el mismo trabajo; cambiar contenido bajo la misma clave devuelve `REQUEST_CONFLICT` (409). Otra clave mientras existe un trabajo activo devuelve `AVATAR_IN_PROGRESS` (409). Tras completar, una clave nueva genera otro resultado dentro de las cuotas existentes. Antes se devolvía cualquier avatar anterior e ignoraba `requestId`, haciendo parecer que la IA no había utilizado la nueva fotografía.

La asociación de invitado transfiere todas sus versiones privadas y devuelve la más reciente. El borrado de cuenta elimina todas. Los originales se borran tras éxito/fallo; los resultados siguen siendo privados. No se registran fotografías ni URL firmadas en las mediciones.

La cola consulta cada 3 segundos y el cliente cada 2 (antes 8 y 5); esto reduce espera adicional para detectar finalización, no el tiempo de cómputo del proveedor. Se mantienen marcador contra facturación duplicada, bloqueo de propietario, cuotas y límite de 15 minutos. No se promete parecido exacto ni una duración fija.

Pruebas: `php vendor/bin/phpunit --filter 'LumiluApiTest|CharacterAdapterTest|RunwayVideoAITest|VideoAIManagerTest'` desde `src/`. Usa SQLite en memoria, almacenamiento/HTTP falsos; incluye reemplazo, reintento, conflicto, aislamiento, asociación, referencia exacta, resolución del manager y fallo de proveedor.

La generación se dirige a `queue.workloads.media`, igual que otros trabajos de imágenes. La cola general se atendía detrás de chat; su long poll SQS de 20 segundos podía retrasar cada consulta. En desarrollo, consumir `php artisan queue:work --queue=media,default` (o el nombre configurado). El prompt está limitado a 1000 caracteres por contrato Gen-4 y se prueba para todos los perfiles admitidos.

## Recuperación y visibilidad de trabajos

`GET /avatars/latest` permite reconciliar una respuesta de creación perdida, incluyendo intentos fallidos; `/profile` conserva su contrato y permite recuperar el personaje anterior válido. Las respuestas añaden `phase` y `elapsedSeconds`. Un 409 `AVATAR_IN_PROGRESS` incluye el trabajo activo del mismo propietario para volver a él sin subir otra foto ni facturar de nuevo. Las consultas de trabajos pendientes de más de 15 minutos finalizan con `GENERATION_TIMEOUT` y borran el original.

`CharacterImage` normaliza la salida del proveedor. Un error de transporte al consultar no equivale a un fallo terminal de la tarea pagada. Sólo los fallos documentados `INTERNAL.BAD_OUTPUT.*` permiten un segundo intento, conservando foto, UUID y cuota; la migración aditiva `provider_attempts` impide un tercer intento. Los fallos `SAFETY.*` son terminales y nunca se reintentan. Marcador previo a la llamada evita duplicación por respuestas ambiguas. No se registran fotos, nombres, credenciales ni enlaces privados.

Referencia de clasificación: https://docs.dev.runwayml.com/errors/task-failures/

## Modelo fotográfico propio de Lumilu

Las pruebas con foto ficticia realista reprodujeron fallos internos de Gen-4. Lumilu usa ahora `gpt_image_2` a `1440:1920` mediante una instancia Runway propia configurada con las mismas credenciales del servicio existente. BigMelo conserva su modelo y configuración. El prompt prioriza una ilustración claramente animada con rasgos reconocibles. La resolución está validada contra el contrato real; `1024:1536` no está admitida por este endpoint. No hay cambio de proveedor ni claves en el cliente.

## Cuotas detrás del balanceador

Se confirmó en producción que la cuota de 5 fotos se había reservado contra una IP privada del ALB, compartida entre familias. `ClientAddress` recorre X-Forwarded-For desde la derecha únicamente cuando REMOTE_ADDR pertenece a las subredes confiables del ALB. La regla de ingreso de las instancias permite HTTP sólo desde su grupo de seguridad. Las cabeceras desde un cliente directo no se aceptan, y un prefijo falsificado no sustituye al origen que añade el ALB.

Todas las cuotas Lumilu (sesión, autenticación, fotos y consultas 120/minuto) usan ese cálculo. No se cambia la configuración global de proxies ni el comportamiento de otros productos. `LUMILU_TRUSTED_PROXY_CIDRS` permite adaptar las redes al cambiar de infraestructura; no debe usarse `*`. Las pruebas incluyen IPv6, prefijos falsos, remitentes no confiables, cabeceras inválidas, aislamiento de cuota entre familias y límite de consultas por cliente.

## Consultas de generaciones largas y SQS

La cola media tiene redrive tras 25 recepciones. Reutilizar su mensaje con `release(3)` para cada consulta enviaba una generación larga a DLQ aunque Runway terminara correctamente. Ahora una consulta pendiente finaliza bien y agenda otro mensaje con el mismo UUID lógico y retraso de 3 segundos. `ShouldBeUniqueUntilProcessing` evita duplicar consultas pendientes y `WithoutOverlapping` usa el almacén compartido de caché (database en producción). Se mantienen marcador antes de la creación, máximo de dos intentos de proveedor y límite lógico de 15 minutos.

Una prueba supera 30 consultas pendientes, incluye un 503 de consulta y termina correctamente con una sola creación de proveedor, sin liberar/reutilizar el mensaje de SQS. No se incrementa maxReceiveCount ni se altera ninguna cola compartida de BigMelo.
