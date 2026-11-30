-- Ejecutar una sola vez en phpMyAdmin sobre tu base existente `bd_minimarket`.
USE `bd_minimarket`;

-- 1. Agregar N° de serie y correlativo a la tabla venta
ALTER TABLE `venta`
  ADD COLUMN `serie` VARCHAR(10) NOT NULL DEFAULT 'T001' AFTER `id_venta`,
  ADD COLUMN `correlativo` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `serie`;

UPDATE `venta` SET `serie` = 'T001', `correlativo` = 1, `numero_comprobante` = 'T001-00000001' WHERE `id_venta` = 1;
UPDATE `venta` SET `serie` = 'B001', `correlativo` = 1, `numero_comprobante` = 'B001-00000001' WHERE `id_venta` = 2;
UPDATE `venta` SET `serie` = 'F001', `correlativo` = 1, `numero_comprobante` = 'F001-00000001' WHERE `id_venta` = 3;

-- 2. Tabla de series y correlativos automáticos para Boletas, Facturas y Tickets
CREATE TABLE IF NOT EXISTS `serie_comprobante` (
  `id_serie` INT AUTO_INCREMENT PRIMARY KEY,
  `tipo_comprobante` ENUM('TICKET','BOLETA','FACTURA') NOT NULL UNIQUE,
  `serie` VARCHAR(10) NOT NULL UNIQUE,
  `correlativo_actual` INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `serie_comprobante` (`tipo_comprobante`, `serie`, `correlativo_actual`) VALUES
('TICKET',  'T001', 1),
('BOLETA',  'B001', 1),
('FACTURA', 'F001', 1);

-- 3. Tablas de Compras con N° de Serie y N° de Comprobante
CREATE TABLE IF NOT EXISTS `compra` (
  `id_compra` BIGINT NOT NULL AUTO_INCREMENT,
  `tipo_comprobante` ENUM('FACTURA','BOLETA','GUIA') NOT NULL DEFAULT 'FACTURA',
  `serie` VARCHAR(10) NOT NULL,
  `numero_comprobante` VARCHAR(20) NOT NULL,
  `fecha_emision` DATE NOT NULL,
  `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `observaciones` VARCHAR(255) DEFAULT NULL,
  `estado` ENUM('Registrada','Anulada') NOT NULL DEFAULT 'Registrada',
  `PROVEEDOR_id_proveedor` INT NOT NULL,
  `USUARIO_id_usuario` INT NOT NULL,
  PRIMARY KEY (`id_compra`),
  KEY `idx_compra_comprobante` (`serie`, `numero_comprobante`),
  CONSTRAINT `fk_compra_proveedor` FOREIGN KEY (`PROVEEDOR_id_proveedor`) REFERENCES `proveedor` (`id_proveedor`) ON DELETE RESTRICT,
  CONSTRAINT `fk_compra_usuario` FOREIGN KEY (`USUARIO_id_usuario`) REFERENCES `usuario` (`id_usuario`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `compra_detalle` (
  `id_detalle` BIGINT NOT NULL AUTO_INCREMENT,
  `cantidad` INT NOT NULL,
  `precio_compra` DECIMAL(12,2) NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  `COMPRA_id_compra` BIGINT NOT NULL,
  `PRODUCTO_id_producto` INT NOT NULL,
  PRIMARY KEY (`id_detalle`),
  CONSTRAINT `fk_compra_det_compra` FOREIGN KEY (`COMPRA_id_compra`) REFERENCES `compra` (`id_compra`) ON DELETE CASCADE,
  CONSTRAINT `fk_compra_det_producto` FOREIGN KEY (`PRODUCTO_id_producto`) REFERENCES `producto` (`id_producto`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
