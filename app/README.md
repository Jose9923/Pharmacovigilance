# Sistema de alertas de farmacovigilancia

Módulo de Laravel, Blade y Vue 3 para identificar a quienes compraron un lote de medicamentos, consultar sus pedidos y enviarles una alerta. La demostración recorre el lote `951357` desde el inicio de sesión hasta la verificación del correo en Mailtrap.

## Usuarios y contraseñas de prueba

Una vez que levantes el proyecto y cargues los datos de ejemplo, podrás usar estas cuentas en el [inicio de sesión](http://localhost:8083/pharmacovigilance/login).

| Usuario | Contraseña | Qué puedes probar |
| --- | --- | --- |
| `administrador` | `password` | Puede hacer todo lo del operador. Además, puede administrar cuentas desde **Users** y eliminar registros. |
| `operador` | `password` | Crea y edita clientes, medicamentos y pedidos. Para probar las alertas, busca el lote `951357` en **Orders** y selecciona uno o varios pedidos. |
| `cliente` | `password` | En **My orders** ve únicamente los pedidos de Jose Luis Vargas. Puede consultar el detalle de cada pedido y exportar sus pedidos a CSV. |

## Levantar el proyecto

En un clon nuevo, abre una terminal Bash o WSL en la carpeta `app/` y ejecuta estos comandos con Docker y el complemento Compose instalados. El comando `migrate:fresh --seed` elimina las tablas de la base de desarrollo, las crea con las migraciones actuales y ejecuta `DatabaseSeeder` para cargar la demostración completa.

```bash
cp .env.example .env
docker compose build app
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps node npm ci
docker compose run --rm --no-deps node npm run build
docker compose up -d web
docker compose exec app php artisan key:generate
docker compose exec app php artisan jwt:secret --always-no --quiet
docker compose exec app php artisan migrate:fresh --seed
docker compose up -d scheduler
```

Si ya estás dentro del contenedor `app`, el comando para reiniciar la demostración es `php artisan migrate:fresh --seed`. La API queda en `http://localhost:8083/api`. Compose usa PHP 8.4, Nginx y MySQL 8.4. Los detalles de puertos y permisos de archivos están en la [guía de Docker](README_DOCKER.md).

Para ver los correos, abre tu sandbox de Mailtrap y copia sus credenciales SMTP en `MAIL_USERNAME` y `MAIL_PASSWORD` del `.env` local. La plantilla ya usa `MAIL_MAILER=smtp`, `MAIL_HOST=sandbox.smtp.mailtrap.io` y `MAIL_PORT=2525`. Si cambias la configuración, ejecuta `docker compose exec app php artisan config:clear`. Los mensajes de esta demo quedan en el sandbox.

## Probar el correo con la tarea programada

Con los datos de ejemplo recién cargados, el pedido **#4** de **Luis Antonio** está pendiente, contiene el lote `951357` y tiene únicamente correo. Sirve para probar el flujo completo sin configurar Twilio.

1. Desde `app/`, ejecuta `docker compose ps scheduler` y comprueba que el servicio esté en ejecución. Si está detenido, levántalo con `docker compose up -d scheduler`. Con `docker compose exec app php artisan schedule:list` verás `alerts:process-emails` programado cada minuto.
2. Abre [el login](http://localhost:8083/pharmacovigilance/login) con `operador` y contraseña `password`. En **Orders**, selecciona `951357` en **Lot numbers**, deja las fechas vacías y pulsa **Search**.
3. En la fila del pedido **#4**, pulsa la campana **Send alert**. Escribe un texto en **Email message (required)** y pulsa el botón de envío **Send email**. El modal mostrará **Email: 1 queued.** En ese momento Laravel ha guardado el trabajo en la cola `email-alerts` de la tabla `jobs`.
4. Espera a la siguiente ejecución del minuto. En otra terminal, `docker compose logs --tail=20 scheduler` muestra cuándo se ejecutó el comando. Abre el sandbox de Mailtrap y busca un mensaje para `luis@example.test` con el asunto `Medication safety alert`. Comprueba que incluye tu texto, **Atorvastatina**, el lote `951357` y la indicación de contactar a la farmacia.
5. Cierra el modal y pulsa **Search** de nuevo. El pedido **#4** debe aparecer como **Sent**. Para este cliente basta el correo. Si pruebas únicamente el correo del pedido **#1** de Jose Luis Vargas, el destinatario de ejemplo es `ana@example.test` y el estado queda en **SMS pending** mientras falte ese canal.

El [Kernel de consola](app/Console/Kernel.php) programa [el comando de correo](app/Console/Commands/ProcessAlertEmails.php). En el log del programador, `DONE` indica que el comando terminó. Cuando SMTP acepta un mensaje, el [job de envío](app/Jobs/SendAlertEmail.php) termina, Laravel retira el trabajo de `jobs` y el envío queda registrado en `alerts`. Puedes comprobar el envío del pedido #4 en phpMyAdmin con esta consulta.

```sql
SELECT order_id, user_id, customer_id, channel, sent_at
FROM alerts
WHERE order_id = 4 AND channel = 'email';
```

Si el pedido ya figura como **Sent**, elige otro pedido con correo pendiente para repetir la prueba. La API devuelve `already_sent` para compras ya notificadas por ese canal. Ante un fallo de transporte, Laravel hace hasta tres intentos, separados por al menos 60 segundos. Consulta los trabajos que agotaron sus intentos con `docker compose exec app php artisan queue:failed`. Para procesar la cola manualmente desde `/var/www/html`, usa `php artisan alerts:process-emails`.

## Demostración del lote 951357

La bandeja **Orders** del personal muestra todos los pedidos al abrirla. Junto al número de pedido y al comprador, la columna **Lot numbers** muestra hasta dos lotes distintos. Los que coinciden con la búsqueda aparecen primero y resaltados. Si quedan otros lotes, un indicador como `+2` muestra cuántos más tiene el pedido. Abre **View order** para ver todos los medicamentos y sus lotes.

Para buscar por lote, abre el selector **Lot numbers**, escribe parte del lote o del nombre del medicamento y selecciona los lotes que quieras incluir. Cada lote tiene una **×** para quitarlo. Pulsa **Search** para ver los pedidos que contienen cualquiera de ellos. Cada pedido aparece una sola vez. La búsqueda por lote usa los últimos 30 días si dejas las fechas vacías. Para buscar por fechas, selecciona al menos un lote. Si pulsas **Search** sin elegir lote ni estado, verás `Select at least one lot.` Para volver a todos los pedidos, usa **Clear filters**. El botón **CSV** descarga los resultados de todas las páginas con los filtros aplicados.

Para ver qué falta por enviar en todos los lotes, deja vacíos el selector de lotes y las fechas, elige **Any pending** en **Alert status** y pulsa **Search**. **Email pending** y **SMS pending** permiten buscar lo que falta por cada canal. Al seleccionar lotes, la bandeja muestra el estado de esos lotes. Con el selector vacío, muestra el estado de todo el pedido.

En MySQL, `orders.alert_status_id` referencia a `alert_statuses.id`. Un pedido nuevo empieza en `pending`. Si solo se ha completado el SMS, pasa a `email_pending`. Si ya se completó el correo y falta SMS, pasa a `sms_pending`. Cuando se han notificado todos los medicamentos por los canales disponibles, pasa a `sent`. Para un cliente sin teléfono basta con el correo.

La campana **Send alert** aparece en los pedidos que aún tienen avisos pendientes. Al abrirla para un cliente con teléfono, el modal selecciona **Email** y **SMS**. Puedes elegir los canales antes de confirmar. El correo exige un mensaje. El SMS se solicita a Twilio al pulsar el botón de envío y, con `TWILIO_TRIAL_MODE=true`, usa la plantilla de prueba `sms_customer_support`.

Para alertar a varios compradores, marca los pedidos y pulsa **Alert selected**. La selección se conserva al cambiar de página o de filtro. Elige los lotes en **Lot numbers**. El resumen muestra cuántos pedidos coinciden, cuántos compradores están incluidos y cuántos mensajes corresponden a cada canal. Varias compras del mismo lote por la misma persona se agrupan en un aviso por canal. **Review recipients** permite consultar el detalle de 10 en 10. Al confirmar, el correo queda en cola y el SMS se procesa en ese momento. Después de que se procese la cola, repite la búsqueda por lote o estado para actualizar los resultados.

El menú incluye las bandejas **Customers**, **Medications**, **Orders** y **Users**. Cada bandeja tiene un formulario de creación y acciones para ver, editar y eliminar registros según los permisos de la cuenta. En **Orders**, busca al cliente por nombre o correo y elige la fecha. En cada línea puedes buscar un medicamento por nombre o número de lote. **View** muestra los datos del pedido. Desde **Edit** puedes agregar o cambiar medicamentos y, con permiso de eliminación, quitar líneas. El pedido debe conservar al menos una línea.

Para dar acceso a otro comprador, abre **Users**, crea o edita su cuenta, busca el rol **Customer** en **Role** y elige su ficha en **Linked customer**. Puedes buscar por nombre o por correo cuando esté disponible. Al iniciar sesión, esa cuenta verá los pedidos de la ficha asignada.

La [plantilla Blade](resources/views/layouts/pharmacovigilance.blade.php) carga los recursos de Vite. Las vistas autenticadas se muestran dentro de [AppLayout.vue](resources/js/layouts/AppLayout.vue), que reúne la barra superior, el menú lateral y el pie de página. El menú lateral muestra las secciones permitidas para la cuenta y se despliega con un botón en móvil.

Los [componentes Vue](resources/js/components) comparten los [estilos del módulo](resources/css/app.css). Las acciones de las bandejas usan `BaseButton`. La acción determina su icono y su color, y el título sirve de nombre accesible. Por ejemplo, `<BaseButton action="edit" title="Edit customer" />` muestra el lápiz azul de edición. Las confirmaciones y los detalles usan `BaseDialog`.

## Probar la API desde la terminal

Ejecuta los siguientes bloques en la misma sesión de Bash en Linux o WSL con `curl` y `jq`.

**1. Iniciar sesión.** Guarda el JWT devuelto en `data.access_token` y úsalo como Bearer en las peticiones siguientes. Para renovarlo, llama a `POST /api/refresh` con ese Bearer y sustituye el token por el nuevo.

```bash
api=http://localhost:8083/api
token=$(curl -fsS "$api/login" --json '{"username":"operador","password":"password"}' | jq -er '.data.access_token')
auth=(-H "Authorization: Bearer $token" -H 'Accept: application/json')
```

**2. Buscar el lote y consultar un pedido.** Tras una carga nueva, la búsqueda por defecto muestra dos pedidos del lote `951357`, el de Jose Luis Vargas de hace 5 días y el de Luis Antonio de hace 8 días. Puedes marcar ambos y pulsar **Alert selected**. Jose tiene correo y teléfono. Luis tiene solo correo. El intervalo de 60 días incluye además otro pedido de Luis de hace 45 días. Marta Rodriguez compró otro lote.

```bash
lot=951357
curl -fsS "${auth[@]}" "$api/orders?lot=$lot" | jq '.data'

start=$(date -u -d '59 days ago' +%F)
end=$(date -u +%F)
filters="lot=$lot&start_date=$start&end_date=$end"
curl -fsS "${auth[@]}" "$api/medications/search?$filters" | jq '.data'
orders=$(curl -fsS "${auth[@]}" "$api/orders?$filters&page=1&per_page=15")
jq '.pagination' <<< "$orders"
jq '.data[] | {id, purchase_date, customer}' <<< "$orders"
order_id=$(jq -er '.data[0].id' <<< "$orders")
order=$(curl -fsS "${auth[@]}" "$api/orders/$order_id")
jq '.data' <<< "$order"
customer_id=$(jq -er '.data.customer_id' <<< "$order")
curl -fsS "${auth[@]}" "$api/customers/$customer_id" | jq '.data'
```

La búsqueda devuelve «Atorvastatina». Para el personal, cada pedido de `GET /api/orders` incluye la fecha, los datos de contacto del cliente y `lot_numbers`, una lista de todos sus lotes distintos. Por ejemplo, si un pedido contiene `951357` y `008246`, buscar `951357` devuelve el pedido con ambos lotes. Los números se conservan como texto para mantener los ceros iniciales.

`GET /api/orders` devuelve la lista de la página en `data`. En la raíz de la respuesta, `pagination` contiene `current_page`, `last_page`, `per_page` y `total`. Los valores predeterminados son `page=1` y `per_page=15`, con un máximo de 100 pedidos por página. Para buscar varios lotes, usa `lots[]=951357&lots[]=008246` en el listado, la exportación CSV o la búsqueda de medicamentos. El filtro individual `lot=951357` sigue disponible.

Las bandejas de clientes, medicamentos y usuarios también muestran 15 registros por página. Sus endpoints aceptan `page` y `per_page` (hasta 100) y devuelven los mismos metadatos. Por ejemplo, `GET /api/customers?page=2` devuelve la segunda página. Las consultas sin esos parámetros devuelven el listado completo para los selectores de los formularios.

Para descargar todos los pedidos que coinciden con los filtros, usa el mismo JWT en `GET /api/orders/export`. El CSV está en UTF-8 y contiene las columnas `Purchase date`, `Customer`, `Email` y `Phone`. La exportación incluye todas las coincidencias incluso si la URL lleva `page` y `per_page`.

Puedes [descargar la plantilla CSV](http://localhost:8083/templates/orders-template.csv) para ver los encabezados y una fila de ejemplo. Los datos de contacto que una hoja de cálculo podría interpretar como fórmula, como un teléfono con `+`, llevan un apóstrofo inicial en el CSV para que se lean como texto.

```bash
curl -fsS -H "Authorization: Bearer $token" -H 'Accept: text/csv' \
  "$api/orders/export?$filters&page=1&per_page=1" -o "orders-$lot.csv"
```

**3. Enviar la alerta y verificarla.** El ejemplo toma únicamente los IDs de la página guardada en `orders`. Con el seeder recién cargado y el intervalo de 60 días, esa página contiene tres pedidos de dos clientes. Para avisar solo al comprador del pedido abierto, cambia la expresión de `ids` por `[.data[0].id]`. El envío valida el lote y las mismas fechas de la consulta antes de contactar al proveedor.

```bash
ids=$(jq -c '[.data[].id]' <<< "$orders")
payload=$(jq -n --arg lot "$lot" --arg fromDate "$start" --arg toDate "$end" --argjson ids "$ids" \
  '{lot:$lot, start_date:$fromDate, end_date:$toDate, order_ids:$ids, channels:["email"], body:"Please contact the pharmacy about your purchase."}')
curl -sS "${auth[@]}" --json "$payload" "$api/alerts/send" | jq
```

Si los tres pedidos aún tienen pendiente el correo, la API responde con HTTP 202 y dos entradas `queued` en `data.deliveries`, una por cliente. Cuando la tarea procese la cola, aparecerán dos correos en Mailtrap y tres registros de correo en el historial, uno por pedido y medicamento. El historial también contiene la alerta de ejemplo de Marta para otro lote.

```bash
curl -fsS "${auth[@]}" "$api/alerts" | jq '.data'
```

## Estructura de la base de datos

La carpeta `entrega/` contiene el [dump de estructura de MySQL](../entrega/estructura_farmacovigilancia.sql) y el [diagrama entidad-relación](../entrega/Diagrama%20Entidad%20Relacion.pdf). Las migraciones crean las tablas y `DatabaseSeeder` carga los datos de demostración.

## Decisiones de implementación

- Los Form Requests validan las entradas, los controladores devuelven respuestas JSON, los servicios aplican las reglas de negocio y los repositorios consultan MySQL mediante Eloquent.
- Las fechas se interpretan en UTC e incluyen ambos extremos. El período por defecto comprende hoy y los 29 días anteriores. Indicar solo `end_date` desplaza esa ventana, e indicar solo `start_date` la extiende desde esa fecha hasta hoy.
- Los avisos se agrupan por cliente, lote y canal. La base registra cada combinación de pedido, medicamento y canal para que una repetición omita las entregas confirmadas. Las peticiones directas a la API que omiten `channels` utilizan el correo. El SMS requiere Twilio y un teléfono con prefijo internacional.

## Pruebas

Desde `app/`, ejecuta la suite con SQLite en memoria. Cubre el acceso por JWT, los permisos, los límites de fecha y los reintentos tras un fallo parcial. Las pruebas de envío usan transportes de prueba y pueden ejecutarse sin configurar Mailtrap ni Twilio.

```bash
docker compose exec app composer test
```

Para comprobar únicamente que el correo entra en la cola, que el comando lo procesa y que repetir el envío conserva un solo aviso por canal, ejecuta esta prueba con transportes simulados.

```bash
docker compose exec app php artisan test --filter=test_default_email_and_later_sms_each_group_purchases_without_duplicate_deliveries
```
