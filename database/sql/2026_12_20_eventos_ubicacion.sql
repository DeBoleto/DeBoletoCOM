-- Ubicación propia del evento, tomada del mapa (MapLibre + OpenStreetMap) y editable a mano
-- en el organizador, deboletoadmin y el admin de DeBoletoCOM. Cada campo vacío usa el dato del
-- escenario: lugar -> eventos.direccion o escenarios.escenario, dirección -> escenarios.direccion,
-- localidad -> ciudades.ciudad, estado -> estados.estado, coordenadas -> escenarios.latitud/longitud.
-- Al guardar el lugar también se copia a eventos.direccion (lo siguen leyendo deboletox y la taquilla).
-- Mismo script que deboletoadmin docs/sql/eventos_ubicacion.sql. Correr antes de desplegar los tres
-- proyectos: sus modelos ya leen estas columnas.

ALTER TABLE eventos
    ADD COLUMN IF NOT EXISTS ubicacion_lugar VARCHAR(150) NULL COMMENT 'Nombre del lugar (teatro, foro, parque)',
    ADD COLUMN IF NOT EXISTS ubicacion_direccion VARCHAR(255) NULL COMMENT 'Calle, número, colonia y C.P.',
    ADD COLUMN IF NOT EXISTS ubicacion_localidad VARCHAR(150) NULL COMMENT 'Ciudad, pueblo o localidad',
    ADD COLUMN IF NOT EXISTS ubicacion_municipio VARCHAR(150) NULL COMMENT 'Municipio o alcaldía',
    ADD COLUMN IF NOT EXISTS ubicacion_estado VARCHAR(150) NULL COMMENT 'Estado',
    ADD COLUMN IF NOT EXISTS ubicacion_latitud DECIMAL(9,6) NULL,
    ADD COLUMN IF NOT EXISTS ubicacion_longitud DECIMAL(9,6) NULL;
