-- Revierte 2026_12_04_cajas_aperturas_revision.sql.

DELETE up FROM `usuarios_privilegios` up
  JOIN `privilegios` p ON p.`pk_privilegio` = up.`pk_privilegio`
 WHERE p.`privilegio` = 'cortes-caja-revision';

DELETE FROM `privilegios` WHERE `privilegio` = 'cortes-caja-revision';

ALTER TABLE `cajas_aperturas`
  DROP INDEX IF EXISTS `cajas_aperturas_revision_estatus_index`,
  DROP INDEX IF EXISTS `cajas_aperturas_cierre_fecha_index`,
  DROP COLUMN IF EXISTS `revision_observacion`,
  DROP COLUMN IF EXISTS `revision_fecha`,
  DROP COLUMN IF EXISTS `revision_pk_usuario`,
  DROP COLUMN IF EXISTS `revision_estatus`;
