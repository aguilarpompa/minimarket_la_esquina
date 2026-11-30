-- Ejecutar una sola vez sobre una copia de seguridad de la base original.
USE `bd_minimarket`;

ALTER TABLE `usuario` MODIFY `password` VARCHAR(255) NOT NULL;
ALTER TABLE `venta`
  ADD COLUMN `clave_operacion` CHAR(32) DEFAULT NULL,
  ADD UNIQUE KEY `uq_venta_clave_operacion` (`clave_operacion`);
ALTER TABLE `pago` ADD COLUMN `monto_recibido` DECIMAL(16,2) DEFAULT NULL;

ALTER TABLE `producto`
  DROP FOREIGN KEY `fk_producto_categoria`,
  DROP FOREIGN KEY `fk_producto_proveedor`;
ALTER TABLE `producto`
  ADD CONSTRAINT `fk_producto_categoria` FOREIGN KEY (`CATEGORIA_id_categoria`) REFERENCES `categoria` (`id_categoria`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_producto_proveedor` FOREIGN KEY (`PROVEEDOR_id_proveedor`) REFERENCES `proveedor` (`id_proveedor`) ON DELETE RESTRICT;
