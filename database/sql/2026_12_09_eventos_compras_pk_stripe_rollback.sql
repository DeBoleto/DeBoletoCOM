-- Revierte 2026_12_09_eventos_compras_pk_stripe.sql.
-- Antes de ejecutarlo, confirmar que ninguna compra pagada con Stripe se
-- necesita (las compras conservarán su estatus pero perderán el id de Stripe).

DROP INDEX IF EXISTS `idx_eventos_compras_pk_stripe` ON `eventos_compras`;

ALTER TABLE `eventos_compras` DROP COLUMN IF EXISTS `pk_stripe`;
