-- Ruta de las carreras: una fila por distancia (5K, 10K…) con su trazo y sus
-- marcadores. La capturan deboletoadmin (tab "Ruta" del detalle del evento) y
-- DeBoleto Organizer (al publicar o cambiar la ruta); DeBoletoCOM la dibuja
-- en la página del evento. deboletox no la usa.
--   trazo:  JSON [[lng, lat], …] de una vuelta, en orden de recorrido.
--   puntos: JSON [{"tipo", "nombre", "lng", "lat"}, …]; tipo es salida, meta,
--           salida_meta, hidratacion, medico, bano o interes.
--   distancia_m: metros de una vuelta (la calcula quien guarda el trazo).
-- MariaDB 10.3+. Ejecutar una sola vez en cada ambiente; es idempotente.

CREATE TABLE IF NOT EXISTS `eventos_rutas` (
  `pk_evento_ruta` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pk_evento` int(10) unsigned NOT NULL,
  `pk_evento_localidad` int(10) unsigned DEFAULT NULL COMMENT 'Zona que se vende con esta distancia',
  `nombre` varchar(60) NOT NULL,
  `vueltas` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `color` varchar(9) NOT NULL DEFAULT '#f5b82e',
  `distancia_m` int(10) unsigned NOT NULL DEFAULT 0,
  `trazo` longtext NOT NULL,
  `puntos` longtext NOT NULL,
  `orden` smallint(5) unsigned NOT NULL DEFAULT 0,
  `creacion_pk_usuario` int(10) unsigned NOT NULL,
  `creacion_fecha` datetime NOT NULL DEFAULT current_timestamp(),
  `modificacion_pk_usuario` int(10) unsigned NOT NULL,
  `modificacion_fecha` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `eliminado` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`pk_evento_ruta`) USING BTREE,
  KEY `eventos_rutas_pk_evento_index` (`pk_evento`, `eliminado`, `orden`) USING BTREE,
  KEY `eventos_rutas_pk_evento_localidad_index` (`pk_evento_localidad`) USING BTREE,
  KEY `eventos_rutas_creacion_pk_usuario_foreign` (`creacion_pk_usuario`) USING BTREE,
  KEY `eventos_rutas_modificacion_pk_usuario_foreign` (`modificacion_pk_usuario`) USING BTREE,
  CONSTRAINT `eventos_rutas_pk_evento_foreign` FOREIGN KEY (`pk_evento`) REFERENCES `eventos` (`pk_evento`),
  CONSTRAINT `eventos_rutas_creacion_pk_usuario_foreign` FOREIGN KEY (`creacion_pk_usuario`) REFERENCES `usuarios` (`pk_usuario`),
  CONSTRAINT `eventos_rutas_modificacion_pk_usuario_foreign` FOREIGN KEY (`modificacion_pk_usuario`) REFERENCES `usuarios` (`pk_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
