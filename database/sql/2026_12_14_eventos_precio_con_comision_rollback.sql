-- Revierte 2026_12_14_eventos_precio_con_comision.sql. Antes, desplegar una
-- versión de DeBoletoCOM y deboletoadmin que ya no lea la columna.

ALTER TABLE `eventos` DROP COLUMN IF EXISTS `precio_con_comision`;
