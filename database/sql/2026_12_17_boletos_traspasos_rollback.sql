DROP TABLE IF EXISTS `boletos_traspasos_detalle`;
DROP TABLE IF EXISTS `boletos_traspasos`;
DELETE FROM `eventos_funciones_boletos_status` WHERE `pk_evento_funcion_boleto_status` = 8;
