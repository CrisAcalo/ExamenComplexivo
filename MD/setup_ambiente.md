# Guía de Configuración y Despliegue en Ambiente Local (Laragon)

Este documento detalla el procedimiento paso a paso y los comandos ejecutados para preparar y levantar el proyecto **Examen Complexivo** en un entorno local utilizando **Laragon** en Windows.

---

## 1. Requisitos Previos

- **Servidor Web / Entorno**: Laragon (Apache / Nginx + MySQL)
- **PHP**: >= 8.2 (Ubicación por defecto en Laragon: `C:\laragon\bin\php\php-8.2.12-nts-Win32-vs16-x64\php.exe`)
- **Base de Datos**: MySQL 8.0+ (Servidor local `127.0.0.1:3306`)
- **Composer**: En `C:\laragon\bin\composer\composer.phar`
- **Node.js & NPM**: Node >= v18+

---

## 2. Pasos de Configuración Ejecutados

### Paso 1: Configuración del Archivo de Entorno (`.env`)

Se creó el archivo `.env` en la raíz del proyecto a partir de `.env.example`, configurando los parámetros de conexión a MySQL para Laragon:

```env
APP_NAME="Examen Complexivo"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ExamenComplexivo
DB_USERNAME=root
DB_PASSWORD=
```

---

### Paso 2: Instalación de Dependencias de PHP (Composer)

Se ejecutó el comando de Composer utilizando el ejecutable PHP de Laragon:

```bash
php C:\laragon\bin\composer\composer.phar install
```

---

### Paso 3: Generación de Clave y Enlace de Almacenamiento (Storage Link)

Se generó la clave criptográfica de la aplicación y se vinculó la carpeta pública de almacenamiento:

```bash
php artisan key:generate
php artisan storage:link
```

---

### Paso 4: Creación de la Base de Datos en MySQL

Se verificó que el servicio MySQL estuviera activo en Laragon y se creó la base de datos de manera automatizada:

```sql
CREATE DATABASE IF NOT EXISTS ExamenComplexivo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

---

### Paso 5: Instalación de Dependencias de Frontend y Compilación de Assets

Se instalaron los paquetes de Node.js y se compilaron los recursos con Vite:

```cmd
cmd /c "npm install && npm run build"
```

---

### Paso 6: Ejecución de Migraciones y Seeders (Datos Iniciales)

Se ejecutaron las migraciones para estructurar las tablas de la base de datos y se poblaron los seeders correspondientes a roles, usuarios, carreras, departamentos y rúbricas:

```bash
# Migración limpia de tablas
php artisan migrate:fresh

# Carga de Seeders (ejecutará RoleSeeder, InitialSeeder y RubricaSeeder automáticamente)
php artisan db:seed
```

> **Resultado del Seeding**:
>
> - **Usuarios Creados**: 81
> - **Roles Creados**: 5
> - **Carreras Creadas**: 40
> - **Rúbricas Base Creadas**: 3

---

## 3. Credenciales por Defecto (Super Admin)

Para ingresar al sistema con el rol de máxima administración:

- **URL de Ingreso**: `http://localhost:8000` (o `http://examencomplexivo.test` si utilizas VirtualHosts de Laragon)
- **Correo Electrónico**: `admin@admin.com`
- **Contraseña**: `password` _(Nota: El código en `InitialSeeder.php` asigna la clave "password" por defecto, aunque el archivo README.md indique "12345678")_

---

## 4. Comandos para Iniciar el Proyecto Localmente

Para levantar el servidor de desarrollo en cualquier momento:

### Opción A: Usando Artisan Server

```bash
php artisan serve
```

### Opción B: Modo Desarrollo con Live Reload (Vite + Server + Queue)

```bash
composer run dev
```

### Opción C: Usando Laragon directamente

1. Abre el panel de **Laragon**.
2. Haz clic en **Start All** (Inicia Apache/Nginx y MySQL).
3. Accede desde tu navegador a `http://examencomplexivo.test` o `http://localhost/ExamenComplexivo/public`.
