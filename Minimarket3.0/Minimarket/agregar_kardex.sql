-- Kardex por cantidades. Puede importarse en una base existente sin borrar datos.
-- El sistema crea estas tablas automáticamente si la cuenta tiene permiso CREATE.
-- El saldo inicial se captura una sola vez al abrir el módulo o registrar un movimiento.
-- No vuelve a descontar ventas ni vuelve a ingresar compras anteriores.

CREATE TABLE IF NOT EXISTS `kardex_control` (
  `id` TINYINT NOT NULL,
  `iniciado_en` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `kardex_movimiento` (
  `id_movimiento` BIGINT NOT NULL AUTO_INCREMENT,
  `PRODUCTO_id_producto` INT NOT NULL,
  `fecha_hora` DATETIME NOT NULL,
  `tipo` VARCHAR(24) NOT NULL,
  `referencia` VARCHAR(100) NOT NULL,
  `detalle` VARCHAR(255) NOT NULL,
  `entrada` INT UNSIGNED NOT NULL DEFAULT 0,
  `salida` INT UNSIGNED NOT NULL DEFAULT 0,
  `saldo` INT NOT NULL,
  `USUARIO_id_usuario` INT DEFAULT NULL,
  `clave_origen` VARCHAR(80) NOT NULL,
  PRIMARY KEY (`id_movimiento`),
  UNIQUE KEY `uq_kardex_origen` (`clave_origen`),
  KEY `idx_kardex_producto_fecha` (`PRODUCTO_id_producto`, `fecha_hora`, `id_movimiento`),
  KEY `idx_kardex_fecha` (`fecha_hora`, `id_movimiento`),
  CONSTRAINT `fk_kardex_producto` FOREIGN KEY (`PRODUCTO_id_producto`) REFERENCES `producto` (`id_producto`) ON DELETE RESTRICT,
  CONSTRAINT `fk_kardex_usuario` FOREIGN KEY (`USUARIO_id_usuario`) REFERENCES `usuario` (`id_usuario`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
