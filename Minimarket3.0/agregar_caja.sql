-- Ejecutar una sola vez en una base ya instalada o actualizada.
USE `bd_minimarket`;

CREATE TABLE `caja_turno` (
  `id_turno` BIGINT NOT NULL AUTO_INCREMENT,
  `abierta_en` DATETIME NOT NULL,
  `abierta_por` INT NOT NULL,
  `fondo_inicial` DECIMAL(16,2) NOT NULL,
  `cerrada_en` DATETIME DEFAULT NULL,
  `cerrada_por` INT DEFAULT NULL,
  `efectivo_esperado` DECIMAL(16,2) DEFAULT NULL,
  `efectivo_contado` DECIMAL(16,2) DEFAULT NULL,
  `activa` TINYINT GENERATED ALWAYS AS (CASE WHEN `cerrada_en` IS NULL THEN 1 ELSE NULL END) STORED,
  PRIMARY KEY (`id_turno`),
  UNIQUE KEY `uq_caja_activa` (`activa`),
  CONSTRAINT `fk_caja_apertura_usuario` FOREIGN KEY (`abierta_por`) REFERENCES `usuario` (`id_usuario`),
  CONSTRAINT `fk_caja_cierre_usuario` FOREIGN KEY (`cerrada_por`) REFERENCES `usuario` (`id_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `venta`
  ADD COLUMN `caja_turno_id` BIGINT DEFAULT NULL,
  ADD INDEX `idx_venta_turno_estado` (`caja_turno_id`, `estado`),
  ADD CONSTRAINT `fk_venta_caja_turno` FOREIGN KEY (`caja_turno_id`) REFERENCES `caja_turno` (`id_turno`);
