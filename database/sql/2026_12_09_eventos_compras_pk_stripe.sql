-- Pago con Stripe Checkout como respaldo de OpenPay en la compra web: guarda el
-- id de la sesión de Stripe (cs_…) de la compra. pk_openpay sigue siendo el
-- cargo de OpenPay; una compra usa una u otra pasarela.
-- MariaDB 10.3+. Ejecutar una sola vez en cada ambiente; es idempotente.

ALTER TABLE `eventos_compras`
  ADD COLUMN IF NOT EXISTS `pk_stripe` varchar(255) DEFAULT NULL COMMENT 'Sesión de Stripe Checkout (cs_…)' AFTER `pk_openpay`;

CREATE INDEX IF NOT EXISTS `idx_eventos_compras_pk_stripe` ON `eventos_compras` (`pk_stripe`);
