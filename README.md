# API de transferencista

API en PHP 8.4 con Slim 4 y PostgreSQL. Se despliega por FTP en el servidor de cPanel.

## Configuración local

1. Instala dependencias:

   ```powershell
   composer install
   ```

2. Crea la base de datos (una sola vez):

   ```powershell
   & 'C:\Program Files\PostgreSQL\9.6\bin\psql.exe' -U postgres -c "CREATE DATABASE transferencista_dev;"
   ```

3. Copia `.env.example` a `.env` y completa `DB_PASSWORD`. El archivo `.env` no se sube a Git.

4. Aplica las migraciones:

   ```powershell
   php bin\migrate.php
   ```

5. Corre la prueba de integración (usa la base de `.env` y no deja datos):

   ```powershell
   php tests\integracion.php
   ```

## Estructura

- `migrations/`: esquema SQL versionado. Un archivo por cambio (`0001_nucleo.sql`, `0002_...`). No cambies un archivo ya aplicado: el migrador se detiene si detecta cambios.
- `src/Models/`: entidades inmutables del dominio.
- `src/Repositories/`: interfaces de acceso a datos y su implementación PDO. Las rutas deben depender de las interfaces.
- `src/Database/`: conexión, migrador y transacciones.
- `src/Support/`: lectura de `.env` y generación de UUID v4.
- `public/index.php`: punto de entrada HTTP (Slim).

## Compatibilidad SQL

Las migraciones deben funcionar en PostgreSQL 9.6 y en versiones posteriores:
- Identificadores UUID generados por PHP (`App\Support\Uuid`), sin `gen_random_uuid()` ni extensiones.
- Sin columnas `GENERATED ... AS IDENTITY` (desde la versión 10).
- Sin funciones o sintaxis que no existan en 9.6.
