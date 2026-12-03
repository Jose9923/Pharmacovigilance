# Entorno Docker local de Pharmacovigilance Alert System

Esta configuración añade PHP-FPM, Composer, Nginx, MySQL y Node a una aplicación Laravel existente. Los correos de prueba se reciben en Mailtrap Sandbox.

Los archivos se copian a la raíz de la aplicación, donde están `artisan`, `composer.json` y `package.json`. Este paquete no contiene la aplicación Laravel ni implementa sus módulos.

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
| `docker/env.local.example` | Valores que se deben incorporar al `.env` de Laravel. |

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

Incorporar los valores de `docker/env.local.example` actualizando las variables existentes, sin duplicarlas y conservando otras variables de la aplicación. Ese archivo de ejemplo no se carga automáticamente. Conservar `APP_KEY` si ya tiene un valor.

Las contraseñas incluidas son ejemplos para desarrollo local. `DB_USERNAME` corresponde a un usuario normal de MySQL, no a root. Las variables `DB_ROOT_PASSWORD`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` deben existir antes de ejecutar Compose.

Se propone caché y sesiones en archivos, y `QUEUE_CONNECTION=sync` para procesar los trabajos inmediatamente durante la puesta en marcha. Se incluyen `CACHE_STORE` y `CACHE_DRIVER` para cubrir convenciones de distintas versiones; el archivo `config/cache.php` determina cuál utiliza el proyecto.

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
docker compose up -d
docker compose ps
```

Se inician `app`, `web` y `mysql`. Node está bajo el perfil `tools` y se ejecuta por comando. MySQL debe aparecer saludable antes de ejecutar las migraciones.

Limpiar la configuración anterior:

```bash
docker compose exec app php artisan config:clear
```

Solo si `APP_KEY` está vacía, generar la clave de esta instalación:

```bash
docker compose exec app php artisan key:generate
```

Generar la clave de firma de los tokens JWT en el `.env` de esta instalación. Si la clave ya existe, el comando la conserva.

```bash
docker compose exec app php artisan jwt:secret --always-no --quiet
```

Ejecutar las migraciones existentes:

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan migrate:status
```

Estas migraciones crean las tablas definidas por el proyecto; la configuración Docker no implementa las entidades del módulo.

Para cargar solo las cuentas de ejemplo, ejecuta `docker compose exec app php artisan db:seed --class=UserSeeder`. Se crean `demo.admin` (administrador), `demo.operador` (operador) y `demo.farmacia` (consulta), las tres con la contraseña inicial `password`. Las cuentas existentes conservan su rol y su contraseña al repetir la carga.

Las cuentas nuevas reciben el rol de consulta por defecto. El administrador puede asignar un perfil con `PATCH /api/users/{id}` enviando, por ejemplo, `{"role":"operador"}`.

### Editar los permisos de un rol

Usa el JWT de un administrador para consultar y modificar los permisos desde la API. Los cambios se aplican en la siguiente petición de cada usuario del rol.

| Método y ruta | Acción |
| --- | --- |
| `GET /api/permissions` | Lista los permisos disponibles. |
| `GET /api/roles` | Muestra los roles con sus permisos actuales. |
| `PUT /api/roles/{role}/permissions` | Reemplaza la lista completa del rol indicado por nombre. |

Por ejemplo, enviar `{"permissions":["operations.read","alerts.send"]}` a `PUT /api/roles/operador/permissions` permite consultar datos y enviar alertas. Enviar `{"permissions":[]}` retira todos sus permisos.

### Enviar alertas por correo y SMS

Con el permiso `alerts.send`, llama a `POST /api/alerts/send` con un lote y los pedidos afectados. Omite `channels` para enviar únicamente correo o selecciona los canales de forma explícita.

```json
{"lot":"951357","order_ids":[1],"channels":["email","sms"],"subject":"Aviso sobre el lote 951357","body":"Comuníquese con la farmacia por el lote 951357 de su compra."}
```

`subject` y `body` son opcionales y solo afectan al correo. Puedes pasar cualquiera de los dos. Si omites `subject`, el asunto será «Alerta de farmacovigilancia». Si omites `body`, la plantilla incluye el cliente, el lote y los medicamentos de su compra. Un cuerpo personalizado se envía como texto y admite saltos de línea.

Para correo, usa `MAIL_MAILER=smtp`, `MAIL_HOST=sandbox.smtp.mailtrap.io` y `MAIL_PORT=2525` en el `.env`. Rellena `MAIL_USERNAME` y `MAIL_PASSWORD` con las credenciales SMTP de tu sandbox. Mailtrap captura allí los mensajes de prueba.

Para SMS, configura `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` y `TWILIO_FROM` con una cuenta y un remitente habilitados en Twilio. El teléfono del cliente debe incluir el prefijo internacional. Si la configuración está en caché, ejecuta `docker compose exec app php artisan config:clear`.

La respuesta incluye `deliveries` con el cliente, el canal y el resultado de cada intento. `sent` indica que el proveedor aceptó el mensaje. `already_sent` indica que las compras ya tenían registro para ese canal. Un `207` indica un envío parcial. Puedes repetir la selección para procesar los canales pendientes. Si falla la conexión después de enviar el mensaje, revisa el historial del proveedor antes de reintentar.

## 6. Instalar y compilar el frontend

Si existe `package-lock.json`:

```bash
docker compose run --rm node npm ci
```

Si no existe, usar:

```bash
docker compose run --rm node npm install
```

Compilar:

```bash
docker compose run --rm node npm run build
```

Esto compila el frontend que ya esté configurado. Instalar Vue y su plugin de Vite, si todavía faltan, es un paso del desarrollo de la aplicación. El contenedor Node permite ejecutar esas instalaciones sin Node en el anfitrión.

Si se había usado un servidor Vite y quedó un `public/hot` obsoleto, detener ese servidor y eliminar solo ese archivo generado antes de volver al modo compilado:

```bash
docker compose exec app rm -f public/hot
```

Para trabajar inicialmente con recursos compilados, repetir `npm run build` al cambiar CSS o JavaScript.

## 7. Direcciones de acceso

| Servicio | Dirección |
| --- | --- |
| Aplicación | http://localhost:8080 |
| MySQL desde HeidiSQL/DBeaver | Host `127.0.0.1`, puerto `3307` |
| MySQL desde Laravel | Host `mysql`, puerto `3306` |

MySQL usa la base `pharmacovigilance`, el usuario `pharma` y la contraseña local indicada en `.env`. Los servicios publicados se limitan a la interfaz local `127.0.0.1`.

## 8. Uso cotidiano

```bash
docker compose up -d
docker compose ps
docker compose logs -f app web mysql
docker compose exec app php artisan make:controller MedicationController
docker compose exec app php artisan migrate
docker compose run --rm node npm run build
docker compose stop
```

El comando `make:controller` es un ejemplo; ejecutarlo solo cuando se vaya a crear ese controlador.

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

`--service-ports` publica el puerto 5173 configurado. Continuar abriendo la aplicación en http://localhost:8080. Si los cambios en archivos de Windows no se detectan, añadir `watch: { usePolling: true }` dentro de `server`. Al terminar, detener Vite con Ctrl+C. Si un cierre abrupto deja `public/hot`, eliminarlo como se indica en el paso 6 antes de volver a `npm run build`.

## 10. Problemas concretos

| Problema | Comprobación |
| --- | --- |
| No se encuentra `artisan` o `composer.json` | Los archivos Docker deben estar en la raíz de una aplicación Laravel existente. |
| Docker no responde | Abrir Docker Desktop y verificar `docker info`. |
| Variable DB obligatoria ausente | Actualizar `.env` con los valores de `docker/env.local.example`. |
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

Después de clonar, copiar `.env.example` a `.env`, comprobar sus valores y repetir desde el paso 4. El archivo `docker/env.local.example` sirve como referencia al actualizarlo.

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
