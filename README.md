# Examen Complexivo

![Laravel 9](https://img.shields.io/badge/Laravel-9-C0392B) ![PHP 8.2](https://img.shields.io/badge/PHP-8.2-52619B) ![MySQL 8.0](https://img.shields.io/badge/MySQL-8.0-00618A) ![Docker Compose](https://img.shields.io/badge/Docker-Compose-1261A0) ![Gotenberg 8](https://img.shields.io/badge/Gotenberg-8-176B52)

Sistema para gestionar estudiantes, tribunales, rúbricas, calificaciones y actas del examen complexivo.

**¿Qué quieres hacer?** Elige una fila. Cada recorrido tiene su propio punto de partida.

| Objetivo | Empieza aquí | Qué necesitas |
| --- | --- | --- |
| Modificar el código y ver los cambios al guardar | [Desarrollo local](#2-desarrollo-local) | Repositorio, PHP, Composer, Node.js y MySQL |
| Probar la versión publicada sin instalar PHP | [Pruebas con Docker](#3-pruebas-con-docker) | Docker y la configuración del proyecto |
| Preparar una versión para el equipo | [Construcción y publicación](#5-construcción-y-publicación) | Repositorio completo y acceso de escritura a Docker Hub |
| Instalar en un servidor nuevo | [Producción](#6-producción) | Docker, acceso SSH y tres archivos |
| Actualizar una instalación que ya tiene datos | [Actualización](#7-actualización) | Acceso al despliegue existente y un respaldo verificado |

> [!IMPORTANT]
> Las migraciones preparan las tablas. Los *seeders* cargan los datos iniciales. Ejecuta el [comando de carga](#4-datos-iniciales) **una sola vez por base nueva y vacía**. Si restauraste un respaldo, reiniciaste los servicios o actualizaste la aplicación, omite ese paso.

## Índice

1. [Flujo de trabajo y ambientes](#1-flujo-de-trabajo-y-ambientes)
2. [Desarrollo local](#2-desarrollo-local)
3. [Pruebas con Docker](#3-pruebas-con-docker)
4. [Datos iniciales](#4-datos-iniciales)
5. [Construcción y publicación](#5-construcción-y-publicación)
6. [Producción](#6-producción)
7. [Actualización](#7-actualización)
8. [Operación y diagnóstico](#8-operación-y-diagnóstico)

## 1. Flujo de trabajo y ambientes

1. **Desarrolla** en Windows con Laragon o en Linux con WSL. Laravel lee el código y el archivo `.env` de tu equipo.
2. **Construye y publica** una imagen desde la raíz del repositorio. La imagen empaqueta la aplicación, PHP, las dependencias y los recursos compilados de Vite.
3. **Prueba la imagen publicada** con Docker Compose en tu equipo. Comprueba el acceso al panel y la generación de un acta.
4. **Despliega** esa misma imagen en el servidor. Compose descarga la aplicación desde Docker Hub y levanta los servicios que necesita.

Mantén la configuración de Docker en este repositorio. Si cambia, distribuye los archivos de la misma versión que la imagen. Los valores privados de producción se mantienen en el servidor.

| Desde dónde se conecta Laravel | Archivo de Laravel | MySQL | Conversión de Word a PDF |
| --- | --- | --- | --- |
| Windows o WSL con PHP local | `.env` | `127.0.0.1:3306` si MySQL está en el mismo entorno | `http://localhost:3000` |
| Contenedor de pruebas | `.env.docker` | `db:3306` | `http://gotenberg:3000` |
| Contenedor de producción | `.env.docker` del servidor | `db:3306` | `http://gotenberg:3000` |

Dentro de Docker, `db` y `gotenberg` son nombres de servicios. Allí `localhost` apunta al propio contenedor. Desde un cliente MySQL de Windows puedes acceder a la base de Docker en `127.0.0.1:33066` con la configuración de pruebas.

Compose monta `.env.docker` como `/var/www/html/.env` dentro de `app`. Conserva el `.env` local. Compose también puede leer variables de ese archivo para interpretar el YAML. Deja `DOCKER_ENV_FILE` sin definir si quieres usar el montaje predeterminado.

### Cómo leer los comandos

Los bloques marcados **PowerShell y Bash** funcionan en Windows PowerShell, Linux y WSL. Cuando haya dos opciones, ejecuta solo la de tu terminal. En WSL usa las herramientas de Linux dentro de la misma distribución. Si un comando falla, resuelve el error antes de continuar.

Para desarrollar o probar desde el repositorio, clónalo una vez. Si ya lo tienes, abre una terminal en la carpeta que contiene `artisan` y `docker-compose.yml`. En producción ve directamente a la [sección 6](#6-producción).

**PowerShell y Bash**

```sh
git clone https://github.com/CrisAcalo/ExamenComplexivo.git
cd ExamenComplexivo
```

## 2. Desarrollo local

En Windows inicia MySQL desde Laragon y abre PowerShell con PHP, Composer y MySQL en el `PATH`. En WSL inicia MySQL en tu distribución o indica en `DB_HOST` la dirección de tu servidor. Usa PHP 8.2 con PDO MySQL, GD, ZIP, XML y Mbstring, Composer 2, Node.js 18 o superior y npm.

**PowerShell y Bash** · Comprueba las herramientas e instala las dependencias.

```sh
php -v
composer --version
node -v
npm -v
mysql --version
composer install
npm install
```

### Preparar el entorno una sola vez

Copia la plantilla solo si no existe `.env`. Ajusta la conexión en el editor y guarda el archivo.

**Windows · PowerShell**

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
notepad.exe .env
```

**WSL o Linux · Bash**

```bash
test -e .env || cp .env.example .env
nano .env
```

Ejemplo para MySQL local con el usuario `root` sin contraseña. Si tienes contraseña, escríbela en `DB_PASSWORD`. Estas líneas van en el archivo.

```dotenv
APP_URL=http://localhost:8000
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ExamenComplexivo
DB_USERNAME=root
DB_PASSWORD=
GOTENBERG_URL=http://localhost:3000
```

**PowerShell y Bash** · Crea la base. Cuando MySQL pida la contraseña, pulsa Intro si está vacía. Si tu instalación de WSL usa autenticación del sistema para `root`, utiliza una cuenta MySQL con contraseña para Laravel.

```sh
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS ExamenComplexivo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Solo si acabas de copiar la plantilla, genera una clave propia. Conserva la clave original cuando trabajes con datos existentes.

```sh
php artisan key:generate
```

Prepara el enlace a los archivos públicos y aplica las migraciones. Si `public/storage` ya está enlazado, omite el primer comando.

```sh
php artisan storage:link
php artisan migrate
php artisan migrate:status
```

Si creaste una base vacía, completa la [carga inicial local](#4-datos-iniciales) y vuelve aquí.

### Iniciar una jornada de desarrollo

Para exportar Word a PDF, inicia únicamente Gotenberg con Docker. Si ya está activo, puedes reutilizarlo.

```sh
docker compose up -d gotenberg
```

**PowerShell y Bash** · Este comando inicia Laravel, el proceso de colas y Vite. Acepta la instalación de `concurrently` si `npx` la solicita.

```sh
composer run dev
```

Abre [el inicio de sesión local](http://localhost:8000/login). Con Ctrl+C detienes los procesos de desarrollo. Si quieres probar Docker en el mismo puerto, detén primero el servidor local. Para ejecutar ambos a la vez, abre dos terminales y usa `php artisan serve --port=8001` en una y `npm run dev` en la otra. Ajusta `APP_URL` local a `http://localhost:8001`.

## 3. Pruebas con Docker

Usa Docker Desktop con contenedores Linux en Windows o Docker Engine con Compose en Linux. Para WSL con Docker Desktop, habilita la integración con tu distribución. Los puertos de prueba son `8000`, `33066` y `3000`.

**PowerShell y Bash** · Desde la raíz del repositorio, comprueba que el motor responde y que Compose acepta la configuración.

```sh
docker version
docker compose version
docker compose config --quiet
docker compose ps -a
docker compose volumes
```

Si ya existe un volumen de código, sigue la [actualización](#7-actualización) para cambiar de versión. Si solo necesitas reiniciar la misma versión, usa `docker compose up -d`.

### Primera instalación con la imagen publicada

Git guarda [la plantilla de Docker](.env.docker.example) con la clave vacía. Crea el archivo privado una vez. Si vienes de una versión que incluía `.env.docker` en Git, respáldalo **antes de actualizar el repositorio** y restáuralo después con su clave original. Si ya tienes ese archivo configurado, omite la copia y la generación de clave.

**PowerShell**

```powershell
if (-not (Test-Path .env.docker)) { Copy-Item .env.docker.example .env.docker }
```

**Bash**

```bash
test -e .env.docker || cp .env.docker.example .env.docker
```

**PowerShell y Bash** · Descarga la imagen y genera la clave solo en una instalación nueva con `APP_KEY=` vacío. Conserva esa clave durante las actualizaciones.

```sh
docker compose pull
docker compose run --rm --no-deps --entrypoint php app artisan key:generate --force
```

Inicia los servicios.

```sh
docker compose up -d
docker compose ps
docker compose logs -f app
```

Espera el mensaje **Laravel listo. Iniciando PHP-FPM**. El primer inicio de MySQL puede tardar. Pulsa Ctrl+C para dejar de ver los registros. Los servicios siguen activos.

| Servicio | Qué hace | Cómo comprobarlo |
| --- | --- | --- |
| `app` | Ejecuta Laravel y aplica las migraciones pendientes | `docker compose exec app php artisan migrate:status` |
| `web` | Nginx recibe las solicitudes y sirve los archivos públicos | [Abrir el formulario de acceso](http://localhost:8000/login) |
| `db` | Guarda los datos en MySQL | `docker compose logs --tail=30 db` |
| `gotenberg` | Convierte documentos Word a PDF | [Verificar que LibreOffice indique up](http://localhost:3000/health) |

Si la base es nueva, sigue la sección 4. Si ya tiene datos, inicia sesión con una cuenta existente.

## 4. Datos iniciales

[DatabaseSeeder](database/seeders/DatabaseSeeder.php) ejecuta en orden `RoleSeeder`, `InitialSeeder` y `RubricaSeeder`. Crea roles, permisos, el administrador, departamentos, carreras y rúbricas. **El arranque de Docker ejecuta las migraciones automáticamente y deja esta carga como una acción manual.**

| Estado de la base | Acción |
| --- | --- |
| Recién creada, con tablas migradas y sin datos de la aplicación | Ejecuta una vez el comando correspondiente a tu entorno |
| Ya inicializada, importada o restaurada | Omite los dos comandos de carga |
| Carga anterior interrumpida o historial desconocido | Revisa los registros y los datos existentes antes de continuar |

Para consultar el número de usuarios en Docker desde PowerShell o Bash, ejecuta lo siguiente. Un resultado mayor que cero confirma que hay datos. Un cero por sí solo no garantiza que las demás tablas estén vacías.

```sh
echo 'SELECT COUNT(*) AS usuarios FROM users;' | docker compose exec -T db sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -uroot ExamenComplexivo'
```

**Opción A · Laravel local en Windows o WSL**

```sh
php artisan db:seed
```

**Opción B · Docker en pruebas o producción**

```sh
docker compose exec app php artisan db:seed --force
```

`--force` permite ejecutar el comando en producción sin pedir confirmación. Verifica la base de destino antes de usarlo. Cada instalación tiene su propia base, por lo que inicializar Laragon no inicializa Docker.

**Primer acceso.** Usa `admin@espe.edu.ec` y la contraseña temporal `password`. Cámbiala antes de abrir el acceso a otras personas. Si importaste datos, utiliza las credenciales de esa instalación.

> [!CAUTION]
> `migrate:fresh` elimina las tablas existentes. No lo uses para instalar, reiniciar ni actualizar este sistema.

## 5. Construcción y publicación

Esta sección corresponde a quien prepara una versión. Si solo quieres ejecutar una imagen publicada, puedes omitirla.

**PowerShell y Bash** · Desde la raíz del repositorio, comprueba qué cambios y archivos entrarán en la imagen.

```sh
git status --short
git ls-files --others --exclude-standard
docker compose config --quiet
```

- Comprueba que [Dockerfile](Dockerfile), [.dockerignore](.dockerignore), [docker/php/local.ini](docker/php/local.ini), [docker/entrypoint.sh](docker/entrypoint.sh) y las migraciones de la versión estén incluidos en Git. Un archivo sin seguimiento puede existir en tu equipo y faltar en un clon nuevo.
- De `storage/app` solo se empaquetan los cuatro fondos y logos institucionales indicados en `.dockerignore`. Las plantillas Word y las actas pertenecen a cada instalación. Carga las plantillas desde el panel o restaura el respaldo de archivos junto con la base de datos.
- Usa una copia limpia de la versión que vas a publicar. El punto final de `docker build` indica que la raíz actual es el contexto de construcción.

```sh
docker build -t crisacalo/examen_complexivo:latest .
```

Para probar la construcción local, utiliza los pasos de instalación o actualización **sin ejecutar `docker compose pull`**. Ese comando descargaría la versión del registro sobre la etiqueta local. Compose usa una imagen ya construida, así que editar PHP o Blade en tu equipo no cambia el código del contenedor.

Cuando la versión esté lista y tengas permiso de publicación, inicia sesión y súbela a Docker Hub.

```sh
docker login
docker push crisacalo/examen_complexivo:latest
```

Guarda el identificador `sha256` que devuelve la publicación. Prueba la imagen descargada mediante la [sección 3](#3-pruebas-con-docker) o la [sección 7](#7-actualización). Como `latest` puede cambiar, compara el identificador descargado en pruebas y en el servidor antes de actualizar.

```sh
docker image inspect crisacalo/examen_complexivo:latest --format '{{json .RepoDigests}}'
```

## 6. Producción

### Los tres archivos que necesita el servidor

La imagen publicada incluye el código de Laravel, las dependencias, los recursos de Vite, la configuración de PHP y el script de arranque. Para desplegarla necesitas Docker con Compose y **solo estos tres archivos del repositorio**.

```text
examencomplexivo/
├── docker-compose.yml
├── .env.docker
└── docker/
    └── nginx/
        └── default.conf
```

| Archivo | Función |
| --- | --- |
| [docker-compose.yml](docker-compose.yml) | Declara las imágenes, los servicios, los puertos y los volúmenes |
| `.env.docker` | Contiene la configuración privada de Laravel para ese servidor |
| [docker/nginx/default.conf](docker/nginx/default.conf) | Indica a Nginx cómo servir la aplicación y los archivos públicos |

El servidor puede prescindir de Git, PHP, Composer, Node.js, el Dockerfile y el resto del repositorio. Si trasladas una instalación existente, también necesitas sus datos, los archivos subidos y su `APP_KEY` original.

### Copiar desde tu equipo por SSH

Los comandos copian `.env.docker.example` con el nombre `.env.docker` en el servidor. Así evitas transferir las credenciales locales. Este paso es para un **servidor nuevo**. Ejecuta una de las dos opciones desde la raíz del repositorio. Requiere `ssh` y `scp`. Cuando se solicite el destino, escribe el usuario y el servidor, por ejemplo `deploy@servidor.ejemplo.com`. Se usará la carpeta `~/examencomplexivo`. Si ya existe, revisa la [sección 7](#7-actualización) antes de sobrescribir cualquier archivo.

**Windows · PowerShell**

```powershell
$destino = Read-Host "Usuario y servidor SSH"
ssh $destino 'mkdir -m 700 ~/examencomplexivo && mkdir -p ~/examencomplexivo/docker/nginx'
if ($LASTEXITCODE -eq 0) {
    scp docker-compose.yml "${destino}:examencomplexivo/"
    scp .env.docker.example "${destino}:examencomplexivo/.env.docker"
    scp docker/nginx/default.conf "${destino}:examencomplexivo/docker/nginx/"
}
```

**WSL o Linux · Bash**

```bash
read -rp "Usuario y servidor SSH: " destino
ssh "$destino" 'mkdir -m 700 ~/examencomplexivo && mkdir -p ~/examencomplexivo/docker/nginx' &&
  scp docker-compose.yml "$destino:examencomplexivo/" &&
  scp .env.docker.example "$destino:examencomplexivo/.env.docker" &&
  scp docker/nginx/default.conf "$destino:examencomplexivo/docker/nginx/"
```

**PowerShell y Bash** · En la misma terminal, abre la conexión al servidor.

```sh
ssh "$destino"
```

### Configurar el servidor antes del primer arranque

**Servidor Linux · Bash** · Comprueba los archivos, restringe su lectura y genera una clave de Laravel y una contraseña para MySQL. Conserva ambos valores en un lugar seguro. Estos comandos muestran los valores en tu terminal y todavía no modifican la configuración.

```bash
cd ~/examencomplexivo
ls -l docker-compose.yml .env.docker docker/nginx/default.conf
chmod 600 .env.docker docker-compose.yml
docker compose version
printf 'APP_KEY=base64:%s\n' "$(openssl rand -base64 32)"
printf 'DB_PASSWORD=%s\n' "$(openssl rand -hex 24)"
```

Edita los dos archivos. En `nano` guarda con Ctrl+O, confirma con Intro y sal con Ctrl+X. Si copiaste los archivos desde Windows, guarda los cambios en formato Unix cuando el editor te lo ofrezca.

```bash
nano .env.docker
nano docker-compose.yml
```

| Dónde | Qué debes configurar |
| --- | --- |
| `.env.docker` | `APP_ENV=production`, `APP_DEBUG=false` y `APP_URL` con la URL pública real, incluido `https://` |
| `.env.docker` | Sustituye `APP_KEY` y `DB_PASSWORD` por los valores generados. Conserva `DB_HOST=db`, `DB_PORT=3306`, `DB_DATABASE=ExamenComplexivo` y `GOTENBERG_URL=http://gotenberg:3000` |
| `docker-compose.yml`, servicio `db` | El ejemplo conecta con `DB_USERNAME=root`. Usa la misma contraseña de `DB_PASSWORD` en `MYSQL_ROOT_PASSWORD` y quita la línea `MYSQL_PASSWORD` si solo utilizas `root` |
| `docker-compose.yml`, servicios `db` y `gotenberg` | Elimina sus bloques `ports` si solo los usa la aplicación. La red interna sigue funcionando |
| `docker-compose.yml`, servicio `web` | Si el proxy HTTPS está en el mismo servidor, cambia `"8000:80"` por `"127.0.0.1:8000:80"` y dirige el proxy a `http://127.0.0.1:8000` |

La configuración incluida sirve HTTP en el puerto 8000. Configura el dominio, el certificado y el proxy HTTPS por separado antes de publicar el sitio. Mantén el acceso restringido mientras la contraseña del administrador sea la inicial. Las variables de inicialización de MySQL se aplican al crear el volumen de datos. Editar el YAML no cambia la contraseña de una cuenta existente.

### Arrancar y verificar

Si traes una base existente, sigue primero [la restauración de SQL](#restaurar-un-respaldo-sql-en-una-instalación-nueva) en lugar de arrancar todos los servicios.

**Servidor Linux · Bash**

```bash
docker compose config --quiet
docker compose pull
docker image inspect crisacalo/examen_complexivo:latest --format '{{json .RepoDigests}}'
```

Comprueba que la imagen coincide con la probada. Si el registro es privado, utiliza `docker login` con una cuenta autorizada antes de descargar.

```bash
docker compose up -d
docker compose logs -f app
```

Espera **Laravel listo. Iniciando PHP-FPM**, pulsa Ctrl+C y verifica el estado.

```bash
docker compose ps
docker compose exec app php artisan migrate:status
curl -sS -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8000/login
```

Debes ver cuatro servicios activos, las migraciones en `Ran` y una respuesta `200`. Si la base es nueva y está vacía, ejecuta la [opción B de datos iniciales](#4-datos-iniciales). Inicia sesión, cambia la contraseña y comprueba la descarga de un acta en PDF.

### Restaurar un respaldo SQL en una instalación nueva

Si vas a importar una base completa, hazlo **antes de iniciar la aplicación**. Usa una base de destino vacía y un respaldo de confianza. Conserva la clave original. Coloca el archivo `backup.sql` en la carpeta superior al despliegue. Si ya hay datos en el destino, detente y revisa el procedimiento de recuperación antes de importar.

**PowerShell y Bash** · Inicia solo MySQL y espera el mensaje `ready for connections` en el puerto 3306. Sal de los registros con Ctrl+C.

```sh
docker compose up -d db
docker compose logs -f db
```

Copia el archivo y ejecuta la importación dentro del contenedor para conservar la codificación.

```sh
docker compose cp ../backup.sql db:/tmp/backup.sql
docker compose exec -T db sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -uroot ExamenComplexivo < /tmp/backup.sql'
```

Si la importación termina correctamente, elimina la copia temporal y arranca los servicios. Laravel aplicará las migraciones pendientes. Restaura también el contenido de `storage/app` antes de abrir el acceso. Omite los seeders.

```sh
docker compose exec -T db rm /tmp/backup.sql
docker compose up -d
docker compose logs -f app
```

## 7. Actualización

Usa la misma carpeta y el mismo nombre de proyecto de Compose que en la instalación anterior. Un nombre distinto puede crear volúmenes nuevos y hacer que la aplicación parezca vacía. Programa una ventana sin escrituras y conserva la versión anterior de la imagen y de la configuración para poder recuperarla.

| Volumen | Qué contiene | Qué hacer al actualizar |
| --- | --- | --- |
| `code` | Laravel y los archivos compilados que comparten PHP y Nginx | Recrear para cargar la imagen nueva |
| `dbdata` | Datos de MySQL | Conservar |
| `storage_data` | `storage/app` con actas, logos y plantillas | Conservar |

### Verificar y respaldar

**PowerShell y Bash** · Desde la carpeta de la instalación en ejecución, comprueba los volúmenes y los puntos de montaje reales.

```sh
docker compose ps
docker compose volumes
docker inspect laravel_app --format '{{range .Mounts}}{{println .Name .Destination}}{{end}}'
```

> [!WARNING]
> Si `/var/www/html/storage/app` no tiene su propio volumen, los archivos pueden estar dentro de `code`. Detente antes de borrar nada. Copia los archivos fuera del proyecto y migra su contenido al volumen `storage_data`. Comprueba que puedas abrirlos desde la nueva instalación antes de retirar el volumen antiguo.

Estos comandos crean un respaldo de MySQL y copian los archivos subidos fuera del proyecto. Usa una carpeta nueva para cada respaldo. El volcado se genera dentro de MySQL para evitar diferencias de codificación entre Windows y Linux.

**Windows · PowerShell**

```powershell
$respaldo = "../respaldo-$(Get-Date -Format yyyyMMdd-HHmmss)"
New-Item -ItemType Directory -Path $respaldo
```

**WSL o servidor Linux · Bash**

```bash
respaldo="../respaldo-$(date +%Y%m%d-%H%M%S)"
mkdir -m 700 "$respaldo"
```

**PowerShell y Bash** · Continúa en la misma terminal.

```sh
docker compose exec -T db sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysqldump -uroot --single-transaction --no-tablespaces ExamenComplexivo > /tmp/complexivo.sql'
docker compose cp db:/tmp/complexivo.sql "$respaldo/complexivo.sql"
docker compose cp app:/var/www/html/storage/app "$respaldo/storage"
```

Comprueba que el SQL contiene tablas y datos, que puedes abrir los documentos copiados y que el respaldo se puede restaurar en un entorno separado. Guarda también la configuración privada y su `APP_KEY` de forma segura. Ante cualquier error, detén la actualización.

### Descargar y sustituir el código

Si la versión cambia Compose o Nginx, incorpora los cambios desde el repositorio conservando las credenciales, los puertos y el `.env.docker` del servidor. Omite `pull` si estás probando una imagen recién construida en tu equipo.

```sh
docker compose config --quiet
docker compose pull
docker image inspect crisacalo/examen_complexivo:latest --format '{{json .RepoDigests}}'
```

Comprueba el identificador de la imagen. Los bloques siguientes buscan el volumen terminado en `_code` del proyecto actual y comprueban que también exista `_storage_data`. Compara el nombre que aparece en pantalla con el montaje de `/var/www/html` que verificaste antes. Escribe `ACTUALIZAR` solo si coincide y tienes el respaldo.

> [!CAUTION]
> `docker compose down -v` eliminaría también los volúmenes de datos. Si algún paso falla, revisa el error antes de continuar.

**Windows · PowerShell**

```powershell
$volumenes = @(docker compose volumes -q app)
$codigo = @($volumenes | Where-Object { $_ -match '_code$' })
if ($codigo.Count -eq 1 -and $volumenes -contains ($codigo[0] -replace '_code$', '_storage_data')) {
    $confirmacion = Read-Host "Recrear $($codigo[0]). Escribe ACTUALIZAR"
    if ($confirmacion -eq 'ACTUALIZAR') {
        docker compose down
        if ($LASTEXITCODE -eq 0) { docker volume rm $codigo[0] }
        if ($LASTEXITCODE -eq 0) { docker compose up -d }
    }
} else { Write-Warning 'Revisa los volúmenes. No se hicieron cambios.' }
```

**WSL o servidor Linux · Bash**

```bash
volumenes=$(docker compose volumes -q app)
codigo=$(printf '%s\n' "$volumenes" | grep '_code$')
if [[ "$codigo" =~ ^[a-zA-Z0-9_.-]+_code$ ]] && grep -Fxq "${codigo%_code}_storage_data" <<< "$volumenes"; then
  read -rp "Recrear $codigo. Escribe ACTUALIZAR: " confirmacion
  if [[ "$confirmacion" == ACTUALIZAR ]]; then
    docker compose down && docker volume rm "$codigo" && docker compose up -d
  fi
else
  echo 'Revisa los volúmenes. No se hicieron cambios.'
fi
```

**PowerShell y Bash** · Observa el arranque de la nueva versión.

```sh
docker compose logs -f app
```

Al arrancar, Docker vuelve a llenar `code` desde la imagen y Laravel aplica las migraciones pendientes. Sal de los registros con Ctrl+C cuando Laravel esté listo.

```sh
docker compose ps
docker compose exec app php artisan migrate:status
```

Comprueba el acceso con una cuenta existente, abre un documento anterior y genera un PDF nuevo. **No vuelvas a ejecutar los seeders.**

## 8. Operación y diagnóstico

Ejecuta estos comandos desde la carpeta que contiene `docker-compose.yml`. Cada fila es una operación independiente.

| Necesito | Comando para PowerShell o Bash |
| --- | --- |
| Ver el estado de los servicios | `docker compose ps -a` |
| Ver los últimos mensajes de Laravel y MySQL | `docker compose logs --tail=80 app db` |
| Validar la configuración de Nginx | `docker compose exec web nginx -t` |
| Aplicar cambios en `.env.docker` y regenerar la configuración de Laravel | `docker compose up -d --force-recreate app web` |
| Detener sin eliminar datos | `docker compose stop` |
| Volver a iniciar | `docker compose up -d` |
| Ver las rutas de suplantación | `docker compose exec app php artisan route:list --path=impersonate` |

| Síntoma | Qué revisar |
| --- | --- |
| `502 Bad Gateway` al iniciar | Espera a que MySQL acepte conexiones y PHP-FPM esté listo. Si persiste, revisa los registros de `app` y `db` |
| Puerto 8000 ocupado | Detén el servidor local o ejecútalo en 8001. En Docker, el puerto de Nginx está definido en `web.ports` |
| La página sigue mostrando la versión anterior | Comprueba la imagen descargada y si se recreó el volumen `code` |
| La base parece vacía tras mover la carpeta | Comprueba el nombre del proyecto y los volúmenes antes de inicializar datos |
| Falla la conversión a PDF | Verifica `GOTENBERG_URL` según el ambiente y consulta `docker compose logs --tail=50 gotenberg` |
| Falla `route:cache` por `impersonate` | [Las rutas](routes/web.php) registran un nombre duplicado. El arranque limpia la caché de rutas y continúa |
| La construcción no encuentra `docker/php/local.ini` | Verifica que el archivo esté incluido en la versión descargada y construye desde la raíz del repositorio |
