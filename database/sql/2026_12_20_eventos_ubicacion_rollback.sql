ALTER TABLE eventos
    DROP COLUMN IF EXISTS ubicacion_lugar,
    DROP COLUMN IF EXISTS ubicacion_direccion,
    DROP COLUMN IF EXISTS ubicacion_localidad,
    DROP COLUMN IF EXISTS ubicacion_municipio,
    DROP COLUMN IF EXISTS ubicacion_estado,
    DROP COLUMN IF EXISTS ubicacion_latitud,
    DROP COLUMN IF EXISTS ubicacion_longitud;
