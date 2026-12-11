-- Cada visita pertenece al transferencista que la registró.
-- Las visitas anteriores a esta migración quedan sin dueño (NULL): solo las ve un administrador.
-- SQL portable: funciona en PostgreSQL 9.6 y en versiones posteriores.

ALTER TABLE visits ADD COLUMN user_id uuid REFERENCES users (id);

CREATE INDEX visits_user_id_idx ON visits (user_id);
