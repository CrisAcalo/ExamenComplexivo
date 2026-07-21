# Guía de Configuración y Despliegue con Docker

Este documento detalla el procedimiento paso a paso para levantar el proyecto **Examen Complexivo** utilizando la imagen de Docker preconfigurada (`crisacalo/examen_complexivo`).

---

## 1. Requisitos Previos

* **Docker Desktop**: Debe estar instalado y ejecutándose correctamente en tu sistema (con el motor/Engine activo).
* **Git / Terminal**: Una terminal para ejecutar comandos básicos en la raíz del proyecto.

---

## 2. Pasos de Configuración y Despliegue

### Paso 1: Configurar el Archivo de Entorno (`.env`)
El proyecto incluye un archivo `.env.docker` preparado con las credenciales y configuraciones correctas para los contenedores (como la conexión a la base de datos `db` y el caché). Debemos usar este archivo como nuestro `.env` principal:

```bash
# En PowerShell (Windows)
Copy-Item .env.docker .env -Force

# En Linux/Mac/Git Bash
cp .env.docker .env
```

---

### Paso 2: Descargar las Imágenes de Docker
Utilizaremos `docker-compose` para descargar (hacer *pull*) de las imágenes definidas en `docker-compose.yml`, incluyendo la imagen de la aplicación, el servidor web (Nginx) y la base de datos (MySQL).

```bash
docker-compose pull
```

---

### Paso 3: Levantar los Contenedores
Inicia los servicios en segundo plano (`-d` / detached mode):

```bash
docker-compose up -d
```
Este comando levantará tres servicios:
- `laravel_app` (La aplicación PHP con la imagen crisacalo/examen_complexivo)
- `laravel_web` (El servidor Nginx)
- `laravel_db` (La base de datos MySQL 8.0)

---

### Paso 4: Migrar y Sembrar la Base de Datos (Primera vez)
Si es la primera vez que levantas el contenedor de base de datos o si el volumen está vacío, necesitarás ejecutar las migraciones y seeders **dentro del contenedor de la aplicación**:

```bash
# Ejecutar migraciones y sembrar datos iniciales
docker exec -it laravel_app php artisan migrate:fresh --seed
```
*Nota: El seeder principal ejecutará automáticamente la creación del Super Administrador, roles, departamentos, carreras y rúbricas.*

---

## 3. Acceso al Sistema

Una vez que los contenedores estén corriendo y la base de datos esté lista, puedes acceder a la aplicación desde cualquier navegador:

* **URL de Acceso**: [http://localhost:8000](http://localhost:8000)
* **Correo Electrónico (Super Admin)**: `admin@admin.com`
* **Contraseña**: `password` (o `12345678` según esté configurado tu seeder base).

---

## 4. Comandos Útiles de Mantenimiento

**Detener los contenedores (sin borrar datos):**
```bash
docker-compose stop
```

**Bajar los contenedores y eliminar redes:**
```bash
docker-compose down
```

**Ver los logs en tiempo real (útil para debugging):**
```bash
docker-compose logs -f
```

**Ingresar a la terminal del contenedor principal (App):**
```bash
docker exec -it laravel_app sh
```
