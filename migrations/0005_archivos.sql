-- Archivos subidos desde la app (fotos y firmas). Cada archivo pertenece a quien lo subió;
-- una visita solo puede referenciar archivos propios. El contenido vive en el disco del servidor,
-- fuera de public/, y esta tabla guarda la clave, el dueño y el tipo.
CREATE TABLE archivos (
    clave       text PRIMARY KEY,
    user_id     uuid NOT NULL REFERENCES users (id),
    tipo        text NOT NULL CHECK (tipo IN ('foto', 'firma')),
    mime        text NOT NULL,
    tamano      integer NOT NULL CHECK (tamano > 0),
    created_at  timestamp with time zone NOT NULL DEFAULT now()
);

CREATE INDEX archivos_user_id_idx ON archivos (user_id);
