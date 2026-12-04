-- Revisión de cortes de caja: el cajero cierra su caja sin supervisor y
-- después un administrador (o quien tenga el privilegio "Cortes de caja")
-- le da el visto bueno o le aplica una observación desde el panel.
-- MariaDB 10.3+. Ejecutar una sola vez en cada ambiente; es idempotente.

ALTER TABLE `cajas_aperturas`
  ADD COLUMN IF NOT EXISTS `revision_estatus` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '0 pendiente, 1 visto bueno, 2 con observación' AFTER `comentario_cierre`,
  ADD COLUMN IF NOT EXISTS `revision_pk_usuario` int(10) unsigned DEFAULT NULL COMMENT 'Quién revisó el corte' AFTER `revision_estatus`,
  ADD COLUMN IF NOT EXISTS `revision_fecha` datetime DEFAULT NULL AFTER `revision_pk_usuario`,
  ADD COLUMN IF NOT EXISTS `revision_observacion` varchar(1000) DEFAULT NULL AFTER `revision_fecha`,
  ADD INDEX IF NOT EXISTS `cajas_aperturas_cierre_fecha_index` (`cierre_fecha`),
  ADD INDEX IF NOT EXISTS `cajas_aperturas_revision_estatus_index` (`revision_estatus`);

-- Los cierres que ya autorizó un supervisor quedan con visto bueno de esa persona.
UPDATE `cajas_aperturas`
   SET `revision_estatus` = 1,
       `revision_pk_usuario` = `cierre_pk_usuario_autoriza`,
       `revision_fecha` = `cierre_fecha`
 WHERE `estatus` = 2
   AND `cierre_pk_usuario_autoriza` IS NOT NULL
   AND `revision_pk_usuario` IS NULL;

-- Privilegio de menú del panel (/dashboard/cortes-caja). Se crea en la misma
-- categoría que "Eventos"; asígnalo a los usuarios que deban revisar cortes.
-- Los administradores entran aunque no lo tengan.
INSERT INTO `privilegios` (`pk_privilegio_categoria`, `privilegio`, `etiqueta`, `menu`, `menu_orden`, `menu_url`, `activo`)
SELECT p.`pk_privilegio_categoria`, 'cortes-caja-revision', 'Cortes de caja', 1, 90, 'cortes-caja', 1
  FROM `privilegios` p
 WHERE p.`menu_url` = 'eventos'
   AND NOT EXISTS (SELECT 1 FROM `privilegios` x WHERE x.`privilegio` = 'cortes-caja-revision')
 LIMIT 1;
