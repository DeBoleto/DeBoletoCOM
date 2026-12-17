-- Respuesta del cajero a la observación de su corte de caja: la escribe desde
-- taquilla (Mis cortes) y el corte vuelve a quedar pendiente de revisión.
-- MariaDB 10.3+. Ejecutar una sola vez en cada ambiente; es idempotente.

ALTER TABLE `cajas_aperturas`
  ADD COLUMN IF NOT EXISTS `respuesta_cajero` varchar(1000) DEFAULT NULL COMMENT 'Cómo atendió el cajero la última observación' AFTER `revision_observacion`,
  ADD COLUMN IF NOT EXISTS `respuesta_fecha` datetime DEFAULT NULL AFTER `respuesta_cajero`;
