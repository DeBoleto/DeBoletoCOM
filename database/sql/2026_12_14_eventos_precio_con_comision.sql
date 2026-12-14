-- Precios del mapa de compra en DeBoletoCOM: 0 = solo el precio del boleto
-- (por defecto), 1 = precio con el cargo por servicio de DeBoleto. Lo activa
-- y desactiva deboletoadmin desde el detalle del evento. Solo cambia lo que se
-- muestra en el mapa; el cobro no cambia.
-- MariaDB 10.3+. Ejecutar una sola vez en cada ambiente; es idempotente.

ALTER TABLE `eventos`
  ADD COLUMN IF NOT EXISTS `precio_con_comision` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Mapa web: 1 = precios con cargo por servicio de DeBoleto' AFTER `msi`;
