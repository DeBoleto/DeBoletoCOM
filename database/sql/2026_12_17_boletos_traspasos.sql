-- Traspaso de boletos digitales (DeBoletoCOM): el dueño de una compra pasa boletos a otra
-- persona; al aceptar se crea una compra nueva con boletos de folio nuevo y los originales
-- quedan en estatus 8 "Transferido". La compra cuyos boletos se transfirieron todos queda en
-- estatus 6 (los estatus de compra no tienen catálogo).
-- MariaDB 10.3+. Ejecutar una sola vez en cada ambiente; es idempotente.

INSERT IGNORE INTO `eventos_funciones_boletos_status` VALUES (8, 'Transferido');

CREATE TABLE IF NOT EXISTS `boletos_traspasos` (
  `pk_boleto_traspaso` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pk_evento` int(10) unsigned NOT NULL,
  `pk_evento_compra_origen` int(10) unsigned NOT NULL,
  `pk_usuario_origen` int(10) unsigned NOT NULL,
  `destino_correo` varchar(150) DEFAULT NULL,
  `destino_telefono` varchar(20) DEFAULT NULL,
  `pk_usuario_destino` int(10) unsigned DEFAULT NULL,
  `pk_evento_compra_destino` int(10) unsigned DEFAULT NULL,
  `token_hash` char(64) NOT NULL COMMENT 'sha256 del token del enlace',
  `estatus` varchar(20) NOT NULL DEFAULT 'pendiente' COMMENT 'pendiente, aceptado, cancelado, vencido',
  `vence_fecha` datetime NOT NULL,
  `aceptado_fecha` datetime DEFAULT NULL,
  `aceptado_ip` varchar(45) DEFAULT NULL,
  `aceptado_user_agent` varchar(255) DEFAULT NULL,
  `cancelado_fecha` datetime DEFAULT NULL,
  `creacion_fecha` datetime NOT NULL,
  PRIMARY KEY (`pk_boleto_traspaso`),
  UNIQUE KEY `boletos_traspasos_token_hash_unique` (`token_hash`),
  KEY `boletos_traspasos_compra_origen_index` (`pk_evento_compra_origen`),
  KEY `boletos_traspasos_compra_destino_index` (`pk_evento_compra_destino`),
  KEY `boletos_traspasos_estatus_index` (`estatus`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `boletos_traspasos_detalle` (
  `pk_boleto_traspaso_detalle` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pk_boleto_traspaso` int(10) unsigned NOT NULL,
  `pk_evento_funcion_boleto_origen` int(10) unsigned NOT NULL,
  `pk_evento_funcion_boleto_destino` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`pk_boleto_traspaso_detalle`),
  KEY `boletos_traspasos_detalle_traspaso_index` (`pk_boleto_traspaso`),
  KEY `boletos_traspasos_detalle_origen_index` (`pk_evento_funcion_boleto_origen`),
  KEY `boletos_traspasos_detalle_destino_index` (`pk_evento_funcion_boleto_destino`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
