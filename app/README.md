# Sistema de alertas de farmacovigilancia

Módulo de Laravel, Blade y Vue 3 para identificar a quienes compraron un lote de medicamentos, consultar sus pedidos y enviarles una alerta. La demostración recorre el lote `951357` desde el inicio de sesión hasta la verificación del correo en Mailtrap.

## Levantar el proyecto

En un clon nuevo, abre una terminal Bash o WSL en la carpeta `app/` y ejecuta estos comandos con Docker y el complemento Compose instalados. El último comando elimina las tablas de la base de desarrollo, las crea con las migraciones actuales y ejecuta `DatabaseSeeder` para cargar la demostración completa.

```bash
cp .env.example .env
docker compose build app
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps node npm ci
docker compose run --rm --no-deps node npm run build
docker compose up -d
docker compose exec app php artisan key:generate
docker compose exec app php artisan jwt:secret --always-no --quiet
docker compose exec app php artisan migrate:fresh --seed
```

Si ya estás dentro del contenedor `app`, el comando para reiniciar la demostración es `php artisan migrate:fresh --seed`. La API queda en `http://localhost:8083/api`. Compose usa PHP 8.4, Nginx y MySQL 8.4. Los detalles de puertos y permisos de archivos están en la [guía de Docker](README_DOCKER.md).

Para ver los correos, abre tu sandbox de Mailtrap y copia sus credenciales SMTP en `MAIL_USERNAME` y `MAIL_PASSWORD` del `.env` local. La plantilla ya usa `MAIL_MAILER=smtp`, `MAIL_HOST=sandbox.smtp.mailtrap.io` y `MAIL_PORT=2525`. Si cambias la configuración, ejecuta `docker compose exec app php artisan config:clear`. Los mensajes de esta demo quedan en el sandbox.

## Demostración del lote 951357

Para probarlo en el navegador, abre [Pharmacovigilance](http://localhost:8083/pharmacovigilance/login). Entra con el usuario `operador` y la contraseña de demostración `password`. La pantalla carga los últimos 30 días del lote `951357`. Desde la tabla puedes ver el pedido o el comprador, exportar los resultados y confirmar el envío de una alerta.

En **Lot search**, abre **Send alert** y confirma con el botón de enviar. Si el cliente tiene teléfono, **Email** y **SMS** ya están seleccionados. El correo incluye el medicamento y el lote. Con `TWILIO_TRIAL_MODE=true`, el SMS usa la plantilla de atención al cliente `sms_customer_support`. Si el cliente no tiene teléfono, se envía solo el correo.

Para alertar a varios compradores, marca los pedidos en **Lot search**. Puedes marcar una página completa y seguir seleccionando en otras páginas de la misma búsqueda. Pulsa **Alert selected**, revisa el número de pedidos y clientes y confirma los canales. Un cliente con varios pedidos en la selección recibe una alerta por canal. Si algún envío falla, puedes reintentar los pendientes.

El menú incluye las bandejas **Customers**, **Medications**, **Orders** y **Users**. Cada bandeja tiene un formulario de creación y acciones para ver, editar y eliminar registros según los permisos de la cuenta. En **Orders**, elige el cliente, la fecha y al menos un medicamento por nombre y lote. **View** muestra los datos del pedido. Desde **Edit** puedes agregar o cambiar medicamentos y, con permiso de eliminación, quitar líneas. El pedido debe conservar al menos una línea.

Las tres cuentas de demostración usan la contraseña inicial `password`. Al entrar como `cliente` se abre **My orders**, con las compras de Jose Luis Vargas. Desde allí puedes abrir un pedido o descargar todos sus pedidos en CSV. El `operador` gestiona clientes, medicamentos y pedidos y puede enviar alertas. El `administrador` tiene además acceso a **Users** y a las acciones de eliminación.

Para dar acceso a otro comprador, abre **Users**, crea o edita su cuenta, elige el rol **Customer** y selecciona su ficha en **Linked customer**. Al iniciar sesión, esa cuenta verá los pedidos de la ficha asignada.

La [plantilla Blade](resources/views/layouts/pharmacovigilance.blade.php) carga los recursos de Vite. Las vistas autenticadas se muestran dentro de [AppLayout.vue](resources/js/layouts/AppLayout.vue), que reúne la barra superior, el menú lateral y el pie de página. El menú lateral muestra las secciones permitidas para la cuenta y se despliega con un botón en móvil.

Los [componentes Vue](resources/js/components) comparten los [estilos del módulo](resources/css/app.css). Cada botón usa `BaseButton`. La acción determina su icono y su color, y el título sirve de nombre accesible. Por ejemplo, `<BaseButton action="edit" title="Edit customer" />` muestra el lápiz azul de edición. Las confirmaciones y los detalles usan `BaseDialog`.

Para probar la API desde la terminal, ejecuta los siguientes bloques en la misma sesión Bash con `curl` y `jq`.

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

La búsqueda devuelve «Atorvastatina». Cada pedido muestra la fecha y los datos de contacto del cliente. El detalle incluye todos los medicamentos de ese pedido. Los lotes se tratan como texto para conservar los ceros iniciales.

`GET /api/orders` devuelve la lista de la página en `data`. En la raíz de la respuesta, `pagination` contiene `current_page`, `last_page`, `per_page` y `total`. Los valores predeterminados son `page=1` y `per_page=15`, con un máximo de 100 pedidos por página.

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
  '{lot:$lot, start_date:$fromDate, end_date:$toDate, order_ids:$ids, channels:["email"]}')
curl -sS "${auth[@]}" --json "$payload" "$api/alerts/send" | jq
curl -fsS "${auth[@]}" "$api/alerts" | jq '.data'
```

Con los datos nuevos y SMTP configurado, espera dos entradas `sent` en `data.deliveries` y dos mensajes en Mailtrap, uno por cliente. Cada correo incluye el cliente, el lote, los medicamentos afectados y la indicación de contactar a la farmacia. Puedes añadir `subject` y `body` al JSON. El texto de `body` se agrega a ese contenido obligatorio.

Repite el mismo envío para obtener `already_sent` y comprobar que no aparecen correos nuevos. El historial registra el usuario, el cliente, el pedido, el medicamento, el canal y la fecha. Si un canal funciona y otro falla, la API responde con `207` y el estado de cada intento. Si el proveedor devuelve un resultado incierto, comprueba su historial antes de reintentar.

## Decisiones de implementación

- Los Form Requests validan las entradas, los controladores devuelven respuestas JSON, los servicios aplican las reglas de negocio y los repositorios consultan MySQL mediante Eloquent.
- Las fechas se interpretan en UTC e incluyen ambos extremos. El período por defecto comprende hoy y los 29 días anteriores. Indicar solo `end_date` desplaza esa ventana, e indicar solo `start_date` la extiende desde esa fecha hasta hoy.
- Los pedidos seleccionados se agrupan por cliente y canal. La base registra cada combinación de pedido, medicamento y canal para que una repetición omita las entregas confirmadas. Las peticiones directas a la API que omiten `channels` utilizan el correo. El SMS requiere Twilio y un teléfono con prefijo internacional.

## Pruebas

Desde `app/`, ejecuta la suite con SQLite en memoria. Cubre el acceso por JWT, los permisos, los límites de fecha y los reintentos tras un fallo parcial. Las pruebas de envío usan transportes de prueba y pueden ejecutarse sin configurar Mailtrap ni Twilio.

```bash
docker compose exec app composer test
```
