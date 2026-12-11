-- Usuarios de la API: transferencistas, supervisores y administradores.
-- SQL portable: funciona en PostgreSQL 9.6 y en versiones posteriores.
-- La contraseña se guarda solo como hash (password_hash de PHP, bcrypt).

CREATE TABLE users (
    id             uuid PRIMARY KEY,
    email          text NOT NULL UNIQUE,
    name           text NOT NULL,
    password_hash  text NOT NULL,
    role           text NOT NULL CHECK (role IN ('transferencista', 'supervisor', 'administrador')),
    zone           text,
    active         boolean NOT NULL DEFAULT true,
    created_at     timestamptz NOT NULL DEFAULT now()
);
