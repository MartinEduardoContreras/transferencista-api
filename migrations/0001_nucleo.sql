-- Esquema inicial: farmacias, plan, visitas y sus detalles.
-- SQL portable: funciona en PostgreSQL 9.6 y en versiones posteriores.
-- Los UUID los genera la aplicación (no se usa gen_random_uuid ni extensiones).
-- Las rutas de fotos y firma del teléfono no se guardan: en la fase de sincronización
-- se suben como archivos y la base guarda solo la clave de almacenamiento (`*_key`).

CREATE TABLE pharmacies (
    id          uuid PRIMARY KEY,
    name        text NOT NULL,
    chain       text NOT NULL,
    zone        text NOT NULL,
    address     text NOT NULL DEFAULT '',
    manager     text NOT NULL DEFAULT '',
    priority    integer NOT NULL,
    updated_at  timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE plan_items (
    plan_date    date NOT NULL,
    position     integer NOT NULL,
    pharmacy_id  uuid NOT NULL REFERENCES pharmacies (id) ON DELETE CASCADE,
    PRIMARY KEY (plan_date, position)
);

CREATE TABLE visits (
    id                uuid PRIMARY KEY,
    pharmacy_id       uuid NOT NULL REFERENCES pharmacies (id),
    arrival_at        timestamptz NOT NULL,
    departure_at      timestamptz,
    finalized         boolean NOT NULL DEFAULT false,
    competitors       text NOT NULL DEFAULT '',
    notes             text NOT NULL DEFAULT '',
    training_notes    text NOT NULL DEFAULT '',
    check_in_lat      double precision,
    check_in_lng      double precision,
    check_in_acc      double precision,
    check_out_lat     double precision,
    check_out_lng     double precision,
    check_out_acc     double precision,
    tracking_consent  boolean NOT NULL DEFAULT false,
    signer_name       text NOT NULL DEFAULT '',
    signature_key     text,
    updated_at        timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX visits_pharmacy_idx ON visits (pharmacy_id);
CREATE INDEX visits_arrival_idx ON visits (arrival_at);

CREATE TABLE visit_products (
    visit_id         uuid NOT NULL REFERENCES visits (id) ON DELETE CASCADE,
    product          text NOT NULL,
    displayed        boolean NOT NULL DEFAULT false,
    price_visible    boolean NOT NULL DEFAULT false,
    product_visible  boolean NOT NULL DEFAULT false,
    units            integer NOT NULL DEFAULT 0 CHECK (units BETWEEN 0 AND 999999),
    competition      boolean NOT NULL DEFAULT false,
    pop              boolean NOT NULL DEFAULT false,
    out_of_stock     boolean NOT NULL DEFAULT false,
    photo_key        text,
    PRIMARY KEY (visit_id, product)
);

CREATE TABLE visit_transfers (
    id           uuid PRIMARY KEY,
    visit_id     uuid NOT NULL REFERENCES visits (id) ON DELETE CASCADE,
    product      text NOT NULL,
    distributor  text NOT NULL,
    quantity     integer NOT NULL CHECK (quantity BETWEEN 1 AND 999999)
);

CREATE INDEX visit_transfers_visit_idx ON visit_transfers (visit_id);

CREATE TABLE visit_promotions (
    id              uuid PRIMARY KEY,
    visit_id        uuid NOT NULL REFERENCES visits (id) ON DELETE CASCADE,
    kind            text NOT NULL CHECK (kind IN ('promocion', 'bonificacion', 'obsequio')),
    description     text NOT NULL,
    product         text,
    quantity        integer,
    bonus_quantity  integer
);

CREATE INDEX visit_promotions_visit_idx ON visit_promotions (visit_id);

CREATE TABLE visit_photos (
    id          uuid PRIMARY KEY,
    visit_id    uuid NOT NULL REFERENCES visits (id) ON DELETE CASCADE,
    kind        text NOT NULL CHECK (kind IN ('before', 'after')),
    taken_at    timestamptz NOT NULL,
    storage_key text
);

CREATE INDEX visit_photos_visit_idx ON visit_photos (visit_id);

CREATE TABLE track_points (
    id           uuid PRIMARY KEY,
    visit_id     uuid NOT NULL REFERENCES visits (id) ON DELETE CASCADE,
    time_at      timestamptz NOT NULL,
    lat          double precision NOT NULL,
    lng          double precision NOT NULL,
    acc          double precision NOT NULL,
    distance_m   double precision NOT NULL
);

CREATE INDEX track_points_visit_idx ON track_points (visit_id);
