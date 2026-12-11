-- Seguridad de sesiones e inicio de sesión.
-- sesion_version: al subirlo, se invalidan todos los tokens del usuario (cierre de sesión o desactivación).
-- intentos_login: fallos recientes de inicio de sesión, para limitar intentos por correo.
-- SQL portable: funciona en PostgreSQL 9.6 y en versiones posteriores.

ALTER TABLE users ADD COLUMN sesion_version integer NOT NULL DEFAULT 0;

CREATE TABLE login_attempts (
    id       bigserial PRIMARY KEY,
    email    text NOT NULL,
    ip       text NOT NULL DEFAULT '',
    failed_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX login_attempts_email_failed_at_idx ON login_attempts (email, failed_at);
