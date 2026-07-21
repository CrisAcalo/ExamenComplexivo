# Examen Complexivo

Este proyecto utiliza **Laravel 9.x**.

## Requisitos Generales

- **Git** para clonar el repositorio.
- **Node.js y npm** (>= v18).
- **Composer** (Para manejar dependencias PHP).

Puedes levantar este proyecto de dos maneras: utilizando un entorno local nativo como **Laragon** (Recomendado para desarrollo) o utilizando **Docker** (Recomendado para pruebas o despliegue).

---

## Opción 1: Instalación en Local (Laragon / XAMPP) - Recomendado para Desarrollo

1. **Clona el repositorio:**
   ```sh
   git clone https://github.com/CrisAcalo/ExamenComplexivo.git
   cd ExamenComplexivo
   ```

2. **Instala dependencias de PHP y Node:**
   ```sh
   composer install
   npm install
   ```

3. **Configura el archivo de entorno:**
   Copia el archivo `.env.example` a `.env` y configura tus variables locales (Base de datos MySQL, puerto, etc.).
   ```sh
   cp .env.example .env
   ```

4. **Genera la clave de la aplicación y el Storage Link:**
   ```sh
   php artisan key:generate
   php artisan storage:link
   ```

5. **Ejecuta las migraciones y seeders:**
   ```sh
   php artisan migrate:fresh --seed
   ```
   *(Nota: `DatabaseSeeder` ejecuta automáticamente `RoleSeeder`, `InitialSeeder` y `RubricaSeeder`).*

6. **Inicia el servidor de desarrollo (Vite + Laravel):**
   ```sh
   composer run dev
   ```

---

## Opción 2: Instalación con Docker (Pruebas / Producción)

El proyecto cuenta con una imagen Docker preconfigurada (`crisacalo/examen_complexivo:latest`) que incluye PHP 8.2, Nginx y MySQL 8.0.

1. **Configura el entorno Docker:**
   Copia el archivo de configuración preparado para Docker:
   ```sh
   cp .env.docker .env
   ```

2. **Descarga y levanta los contenedores:**
   ```sh
   docker-compose pull
   docker-compose up -d
   ```

3. **Migraciones iniciales (Solo la primera vez):**
   Si es la primera vez que levantas la base de datos en Docker, ejecuta:
   ```sh
   docker exec -it laravel_app php artisan migrate:fresh --seed
   ```

*(Para más detalles sobre Docker, consulta el archivo `MD/setup_docker.md`).*

---

## Credenciales por Defecto (Super Admin)

Independientemente del entorno que utilices, el seeder crea el siguiente usuario administrador por defecto:

- **Correo:** `admin@admin.com`
- **Contraseña:** `password` 
*(Nota: Aunque anteriormente era 12345678, el seeder actual establece la contraseña como 'password').*

## Documentación Adicional

En la carpeta `MD/` encontrarás guías más detalladas sobre los ambientes y la auditoría del proyecto.
