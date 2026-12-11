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

5. Corre las pruebas (usan la base de `.env` y no dejan datos):

   ```powershell
   php tests\integracion.php
   php tests\rutas.php
   ```

6. Crea el primer administrador. Si no defines `PASSWORD`, se genera una contraseña y se muestra una sola vez:

   ```powershell
   php bin\crear_usuario.php admin@tuempresa.com "Nombre" administrador
   ```

## Panel de administración

Está en `/admin` y solo entran usuarios con rol `administrador`. Para probarlo en tu PC:

```powershell
php -S localhost:8080 -t public
```

Luego abre `http://localhost:8080/admin/login`.

Desde el panel se crean usuarios (la contraseña temporal se muestra una vez), se activan o desactivan, y se crean y editan farmacias. Los formularios llevan token CSRF. La sesión del panel es la cookie `admin_sesion` (HttpOnly, SameSite=Strict, 12 horas).

El cierre de sesión invalida todos los tokens del administrador, también los de la API. Lo mismo pasa al desactivar a un usuario: pierde el acceso de inmediato.

El inicio de sesión (API y panel) se bloquea 15 minutos tras 5 intentos fallidos con el mismo correo, o tras 20 fallos desde la misma IP. El umbral por IP es más alto para no castigar a varias personas detrás de la misma conexión.

## Autenticación

- `POST /api/sesion` con `{"email": "...", "password": "..."}` devuelve un token JWT (válido 12 horas).
- Las demás rutas de `/api` exigen el encabezado `Authorization: Bearer <token>`.
- `JWT_SECRETO` en `.env` firma los tokens. Debe tener al menos 32 caracteres y ser distinto en PC y servidor.
- Roles y permisos (ver `src/Auth/Permisos.php`):
  - `administrador`: ve y edita todo.
  - `supervisor`: ve farmacias y visitas de su zona; no edita visitas.
  - `transferencista`: edita farmacias de su zona; ve y edita solo sus visitas.
- Las visitas anteriores a la migración `0003` no tienen dueño y solo las ve el administrador.
- Cada petición revisa en la base que el usuario siga activo y que su versión de sesión (`sesion_version`) coincida con el token.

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
