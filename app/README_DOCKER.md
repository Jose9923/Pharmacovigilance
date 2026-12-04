# Entorno Docker local de Pharmacovigilance Alert System

Esta configuración añade PHP-FPM, Composer, Nginx, MySQL y Node a una aplicación Laravel existente. Los correos de prueba se reciben en Mailtrap Sandbox.

Ejecuta los comandos desde `app/`, donde están `artisan`, `composer.json` y `compose.yaml`. Para comprobar el envío automático desde la bandeja hasta Mailtrap, sigue la [prueba de correo con la tarea programada](README.md#probar-el-correo-con-la-tarea-programada).

## 1. Requisitos del computador

En Windows, instalar Docker Desktop con el motor WSL2 y contenedores Linux. Los comandos `docker compose` de esta guía pueden ejecutarse desde PowerShell o la terminal de VS Code. No es necesario instalar PHP, Composer, MySQL o Node en Windows para ejecutar estos pasos: se usan dentro de los contenedores.

En Linux, instalar Docker Engine y el complemento Docker Compose. En macOS, usar Docker Desktop. Git se utiliza para gestionar el repositorio.

Comprobar que Docker está abierto y el motor responde:

```bash
docker --version
docker compose version
docker info
```

En todos los pasos siguientes, trabajar desde la raíz de la aplicación Laravel.

## 2. Archivos incluidos

| Archivo | Función |
| --- | --- |
| `Dockerfile` | Construye PHP-FPM con sus extensiones y Composer. |
| `compose.yaml` | Define servicios, puertos, volúmenes y orden de arranque. |
| `docker/nginx/default.conf` | Sirve `public` y envía PHP al servicio `app`. |
| `.dockerignore` | Excluye dependencias, secretos y archivos generados del contexto de build. |
| `.env.example` | Plantilla para los servicios de este repositorio. |

La versión base propuesta es PHP 8.4. Comprobar los requisitos de `composer.json` y `composer.lock`; si exigen otra versión, ajustar `PHP_VERSION` en `.env` antes de construir. Node 24 es la base propuesta para las dependencias del frontend; revisar `package.json`, su campo `engines` si existe y el archivo de bloqueo.

Si ya existe otro archivo Compose de una configuración anterior, detener primero sus servicios desde su carpeta y conservarlo aparte. Usar solamente la configuración elegida para este entorno, evitando combinarla accidentalmente con un archivo de override anterior.

## 3. Preparar .env

Conservar el `.env` existente. Solo si falta, copiar `.env.example` a `.env`.

PowerShell:

```powershell
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

Bash:

```bash
if [ ! -f .env ]; then cp .env.example .env; fi
```

Utiliza los valores de `.env.example`. En este entorno local, Laravel se conecta a la base `pharmacovigilance` en `mysql:3306` con `DB_USERNAME=root` y `DB_PASSWORD` vacío. Nginx publica el puerto `8083` y MySQL el `3307`, ambos en la interfaz local.

La plantilla usa caché y sesiones en archivos y `QUEUE_CONNECTION=database`. Las alertas de correo se guardan en la cola `email-alerts` de la conexión `database`.

### Permisos en Linux o WSL

En Docker Desktop/Windows pueden conservarse `APP_UID=1000` y `APP_GID=1000`. En Linux o al trabajar con archivos dentro de WSL, consultar los IDs del usuario habitual:

```bash
id -u
id -g
```

Poner el primer valor en `APP_UID` y el segundo en `APP_GID`, antes del build. Utilizar el usuario normal de desarrollo, no root. PHP, Composer y Node escribirán como ese usuario. La configuración reutiliza el grupo de la imagen si el GID ya existe.

## 4. Construir PHP e instalar dependencias

Validar que Compose puede interpretar el archivo y sus variables, sin imprimir sus valores:

```bash
docker compose config --quiet
```

Construir la imagen PHP:

```bash
docker compose build app
```

Instalar las dependencias de la aplicación dentro de esa misma imagen:

```bash
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app composer check-platform-reqs
```

`check-platform-reqs` debe confirmar la compatibilidad de PHP y sus extensiones. Si no la confirma, ajustar la versión o la extensión indicada y reconstruir. No usar `--ignore-platform-reqs` para ocultar incompatibilidades.

Composer se ejecuta después del build porque el código de desarrollo se monta desde el computador. La carpeta `vendor` queda disponible tanto para Laravel como para el editor.

## 5. Levantar servicios e inicializar Laravel

```bash
docker compose up -d web
docker compose ps
```

Se inician `app`, `web` y `mysql`. Node está bajo el perfil `tools` y se ejecuta por comando. MySQL debe aparecer saludable antes de ejecutar las migraciones.

Limpiar la configuración anterior:

```bash
docker compose exec app php artisan config:clear
```

En un clon nuevo, genera una clave propia después de copiar la plantilla. Conserva la clave en instalaciones que ya tengan datos:

```bash
docker compose exec app php artisan key:generate
```

Generar la clave de firma de los tokens JWT en el `.env` de esta instalación. Si la clave ya existe, el comando la conserva.

```bash
docker compose exec app php artisan jwt:secret --always-no --quiet
```

Para inicializar o reiniciar la demostración, recrea la base de desarrollo desde la carpeta `app/`. Este comando elimina las tablas de la conexión configurada antes de aplicar las migraciones.

```bash
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan migrate:status
docker compose up -d scheduler
```

Desde una terminal dentro del contenedor `app`, el comando equivalente es `php artisan migrate:fresh --seed`. La opción `--seed` ejecuta `DatabaseSeeder`, que carga los roles y las fichas de cliente antes de crear las cuentas, y después los medicamentos, pedidos y alertas de ejemplo.

Usa `administrador` para gestionar usuarios y permisos, `operador` para consultar pedidos y enviar alertas, o `cliente` para ver y exportar los pedidos de Jose Luis Vargas. Los tres usan la contraseña inicial `password`.

Las cuentas nuevas reciben el rol `cliente` por defecto. Para crear una cuenta de cliente, incluye el `customer_id` de su ficha. El administrador puede cambiar esa asociación con `PATCH /api/users/{id}`. Al cambiar el rol a `operador` o `administrador`, se elimina el vínculo.

### Editar los permisos de un rol

Usa el JWT de un administrador para consultar y modificar los permisos desde la API. Los cambios se aplican en la siguiente petición de cada usuario del rol.

| Método y ruta | Acción |
| --- | --- |
| `GET /api/permissions` | Lista los permisos disponibles. |
| `GET /api/roles` | Muestra los roles con sus permisos actuales. |
| `PUT /api/roles/{role}/permissions` | Reemplaza la lista completa del rol indicado por nombre. |

Por ejemplo, enviar `{"permissions":["operations.read","alerts.send"]}` a `PUT /api/roles/operador/permissions` permite consultar datos y enviar alertas. Enviar `{"permissions":[]}` retira todos sus permisos.

El permiso `orders.own.read` es exclusivo del rol `cliente`. Habilita el listado, el detalle y la exportación CSV de los pedidos vinculados a su ficha. Las cuentas con ese rol solo admiten ese permiso.

### Enviar alertas por correo y SMS

Con la demo recién cargada, entra como `operador`. En **Orders**, busca el lote `951357` con las fechas vacías y comprueba que aparece resaltado en **Lot numbers** en los pedidos **#1** y **#4**. Con **View order** puedes revisar los medicamentos antes de enviar la alerta. La [guía de la bandeja](README.md#demostración-del-lote-951357) explica cómo consultar también los pendientes de todos los lotes.

Con el permiso `alerts.send`, llama a `POST /api/alerts/send` con el lote y los identificadores que devolvió la búsqueda. Si elegiste un intervalo, incluye los mismos `start_date` y `end_date`. Al omitir `channels` se utiliza el correo. El siguiente ejemplo ilustra el formato:

```json
{"lot":"951357","order_ids":[4],"channels":["email"],"body":"Contact the pharmacy about lot 951357 from your purchase."}
```

El campo `body` es obligatorio cuando el envío incluye correo y admite saltos de línea. La plantilla añade el cliente, el lote, los medicamentos y la indicación de contactar a la farmacia. El campo `subject` es opcional y su valor predeterminado es «Medication safety alert».

Para correo, usa `MAIL_MAILER=smtp`, `MAIL_HOST=sandbox.smtp.mailtrap.io` y `MAIL_PORT=2525` en el `.env`. Rellena `MAIL_USERNAME` y `MAIL_PASSWORD` con las credenciales SMTP de tu sandbox. Mailtrap captura allí los mensajes de prueba.

El pedido **#4** del ejemplo pertenece a Luis Antonio y tiene únicamente correo. Para probar también SMS, elige un pedido cuyo cliente tenga teléfono y envía `"channels":["email","sms"]`. Configura `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` y `TWILIO_FROM`. Con una cuenta de prueba, usa el remitente asignado por Twilio, un destinatario verificado en formato internacional y `TWILIO_TRIAL_MODE=true`. La aplicación envía el identificador de la plantilla de demostración `sms_customer_support` en el campo `Body`. [Plantillas admitidas por Twilio](https://www.twilio.com/docs/usage/trials/try-out-sms#send-an-sms)

Con una cuenta habilitada para texto personalizado, usa `TWILIO_TRIAL_MODE=false` para enviar el aviso de la farmacia con el número de lote. Después de cambiar el modo, ejecuta `docker compose exec app php artisan config:clear` y recarga la página. El cambio de modo conserva el historial de SMS del pedido.

La respuesta incluye `data.deliveries` con el cliente, el canal y el resultado si la petición tiene éxito. El primer envío del ejemplo devuelve HTTP 202 y `queued`. El servicio `scheduler` mantiene activo `php artisan schedule:work` y ejecuta `alerts:process-emails` cada minuto. Consulta la programación con `docker compose exec app php artisan schedule:list` y sus ejecuciones con `docker compose logs --tail=20 scheduler`. Una vez procesada la cola, comprueba el mensaje en Mailtrap y el registro en `GET /api/alerts`.

El SMS se procesa durante la petición y devuelve `sent` cuando Twilio lo acepta. `already_sent` indica que las compras ya tenían registro para ese canal. Un HTTP 207 indica un resultado parcial, por ejemplo un correo en cola y un SMS fallido.

## 6. Instalar y compilar el frontend

El repositorio incluye Vue, Vite y `package-lock.json`. Instala las versiones fijadas y compila desde `app/`.

```bash
docker compose run --rm --no-deps node npm ci
docker compose run --rm --no-deps node npm run build
```

Si se había usado un servidor Vite y quedó un `public/hot` obsoleto, detener ese servidor y eliminar solo ese archivo generado antes de volver al modo compilado:

```bash
docker compose exec app rm -f public/hot
```

Para trabajar inicialmente con recursos compilados, repetir `npm run build` al cambiar CSS o JavaScript.

## 7. Direcciones de acceso

| Servicio | Dirección |
| --- | --- |
| Aplicación | http://localhost:8083 |
| MySQL desde phpMyAdmin | http://localhost:8084 |
| MySQL desde HeidiSQL/DBeaver | Host `127.0.0.1`, puerto `3307` |
| MySQL desde Laravel | Host `mysql`, puerto `3306` |

Los servicios publicados se limitan a la interfaz local `127.0.0.1`.

Para abrir las tablas en el navegador, ejecuta `docker compose up -d phpmyadmin` desde `app/`. Entra con el usuario y la contraseña de MySQL indicados en `DB_USERNAME` y `DB_PASSWORD`, y selecciona la base `pharmacovigilance`. Puedes cambiar el puerto del visor con `PHPMYADMIN_PORT` en tu `.env`.

## 8. Uso cotidiano

```bash
docker compose up -d
docker compose ps
docker compose logs --tail=20 scheduler
docker compose exec app php artisan schedule:list
docker compose run --rm --no-deps node npm run build
docker compose stop
```

Para quitar los contenedores conservando los datos de MySQL:

```bash
docker compose down
```

No añadir `-v` en el uso normal: elimina el volumen de la base de datos.

## 9. Recarga automática con Vite (opcional)

Después de comprobar que el modo compilado funciona, incorporar este bloque `server` al objeto de configuración de Vite existente, conservando sus plugins, entradas y demás opciones:

```javascript
server: {
    host: '0.0.0.0',
    port: 5173,
    strictPort: true,
    hmr: {
        host: 'localhost',
    },
},
```

Iniciar Vite desde otra terminal y dejarla abierta:

```bash
docker compose run --rm --service-ports node npm run dev
```

`--service-ports` publica el puerto 5173 configurado. Continuar abriendo la aplicación en http://localhost:8083. Si los cambios en archivos de Windows no se detectan, añadir `watch: { usePolling: true }` dentro de `server`. Al terminar, detener Vite con Ctrl+C. Si un cierre abrupto deja `public/hot`, eliminarlo como se indica en el paso 6 antes de volver a `npm run build`.

## 10. Problemas concretos

| Problema | Comprobación |
| --- | --- |
| No se encuentra `artisan` o `composer.json` | Los archivos Docker deben estar en la raíz de una aplicación Laravel existente. |
| Docker no responde | Abrir Docker Desktop y verificar `docker info`. |
| Variable DB obligatoria ausente | Revisar `DB_DATABASE` y la conexión en `.env` frente a `.env.example`. |
| Error de PHP o extensiones | Leer `composer check-platform-reqs`, ajustar el Dockerfile y reconstruir. |
| MySQL no está saludable | Consultar `docker compose logs mysql`; comprobar usuario, contraseña y base. |
| Puerto ocupado | Cambiar `APP_PORT` o `FORWARD_DB_PORT` en `.env` y ejecutar `docker compose up -d`. Si cambia APP_PORT, actualizar APP_URL. |
| Permiso denegado al escribir | Verificar APP_UID/APP_GID y permisos de `storage` y `bootstrap/cache`. No aplicar chmod 777. |
| Manifest de Vite ausente | Instalar dependencias con Node y ejecutar `npm run build`. |
| Error 502 | Consultar `docker compose logs app web`; PHP-FPM debe estar activo. Si se recreó app con una IP nueva, reiniciar web. |

Las variables de inicialización de MySQL se aplican cuando el volumen está vacío. Cambiar contraseñas en `.env` después de crear la base no cambia las credenciales almacenadas: hay que actualizar el usuario en MySQL y mantenerlas coordinadas. No borrar el volumen como solución automática.

## 11. Versionado y reproducción

Guardar los archivos Docker, el código Laravel, `composer.json`, `composer.lock`, `package.json`, el archivo de bloqueo de NPM, `.env.example` y esta guía. Reflejar en `.env.example` los valores locales necesarios y dejar `APP_KEY` vacío.

Mantener `.env`, `vendor` y `node_modules` fuera de Git. Revisar y conservar el `.gitignore` que trae Laravel; este paquete no lo reemplaza. Si se descarga este paquete como ZIP, no es necesario agregar el ZIP al repositorio.

Después de clonar, copiar `.env.example` a `.env`, comprobar sus valores y repetir desde el paso 4.

## Referencias oficiales

- Docker Desktop en Windows: https://docs.docker.com/desktop/setup/install/windows-install/
- Imagen oficial PHP: https://hub.docker.com/_/php
- Imagen oficial Nginx: https://hub.docker.com/_/nginx
- Imagen oficial MySQL: https://hub.docker.com/_/mysql
- Imagen oficial Node: https://hub.docker.com/_/node
- Orden de inicio en Compose: https://docs.docker.com/compose/how-tos/startup-order/
- Perfiles de Compose: https://docs.docker.com/compose/how-tos/profiles/
- Requisitos y Nginx en Laravel: https://laravel.com/docs/13.x/deployment
- [Integración SMTP de Mailtrap Sandbox](https://docs.mailtrap.io/email-sandbox/setup/sandbox-smtp-integration)
