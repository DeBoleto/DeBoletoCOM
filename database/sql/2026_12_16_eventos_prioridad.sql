-- Prioridad del evento en los listados de DeBoletoCOM (carrusel y "Cerca de ti").
-- 1 = alta (va primero), 2 = normal (por omisión), 3 = baja (eventos del organizador).
-- Se edita en deboletoadmin y viaja en Redis (campo "prioridad"). Mismo script que
-- deboletoadmin docs/sql/eventos_prioridad.sql.

ALTER TABLE eventos
    ADD COLUMN IF NOT EXISTS prioridad TINYINT UNSIGNED NOT NULL DEFAULT 2
    COMMENT 'Orden en DeBoletoCOM: 1 alta, 2 normal, 3 baja (organizador)';
