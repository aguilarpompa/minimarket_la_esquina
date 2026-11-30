-- Facturación Electrónica SUNAT (APIsPERU - UBL 2.1)
-- Puede importarse en una base existente `bd_minimarket` sin borrar datos.
-- El sistema también crea estas tablas automáticamente al abrir Facturación SUNAT o registrar una venta.

CREATE TABLE IF NOT EXISTS `facturacion_config` (
  `id` TINYINT NOT NULL,
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `auto_envio` TINYINT(1) NOT NULL DEFAULT 1,
  `api_url` VARCHAR(255) NOT NULL DEFAULT 'https://facturacion.apisperu.com/api/v1',
  `api_token` TEXT DEFAULT NULL,
  `empresa_ruc` VARCHAR(11) NOT NULL,
  `empresa_razon` VARCHAR(160) NOT NULL,
  `empresa_nombre_comercial` VARCHAR(160) NOT NULL,
  `empresa_direccion` VARCHAR(200) NOT NULL,
  `empresa_ubigueo` VARCHAR(6) NOT NULL DEFAULT '010701',
  `empresa_departamento` VARCHAR(60) NOT NULL DEFAULT 'AMAZONAS',
  `empresa_provincia` VARCHAR(60) NOT NULL DEFAULT 'UTCUBAMBA',
  `empresa_distrito` VARCHAR(60) NOT NULL DEFAULT 'BAGUA GRANDE',
  `actualizado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `facturacion_electronica` (
  `id_facturacion` BIGINT NOT NULL AUTO_INCREMENT,
  `VENTA_id_venta` BIGINT(20) NOT NULL,
  `tipo_doc` CHAR(2) NOT NULL COMMENT '01=Factura, 03=Boleta',
  `serie` VARCHAR(10) NOT NULL,
  `correlativo` INT(10) UNSIGNED NOT NULL,
  `estado_sunat` ENUM('PENDIENTE','ACEPTADO','RECHAZADO','ERROR','DEMO') NOT NULL DEFAULT 'PENDIENTE',
  `modo` ENUM('REAL','DEMO') NOT NULL DEFAULT 'DEMO',
  `codigo_sunat` VARCHAR(20) DEFAULT NULL,
  `mensaje_sunat` TEXT DEFAULT NULL,
  `notas_sunat` TEXT DEFAULT NULL,
  `hash_cpe` VARCHAR(120) DEFAULT NULL,
  `xml_contenido` LONGTEXT DEFAULT NULL,
  `cdr_zip_base64` LONGTEXT DEFAULT NULL,
  `payload_json` LONGTEXT DEFAULT NULL,
  `respuesta_json` LONGTEXT DEFAULT NULL,
  `enviado_en` DATETIME DEFAULT NULL,
  `actualizado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_facturacion`),
  UNIQUE KEY `uq_facturacion_venta` (`VENTA_id_venta`),
  KEY `idx_facturacion_estado` (`estado_sunat`),
  CONSTRAINT `fk_facturacion_venta` FOREIGN KEY (`VENTA_id_venta`) REFERENCES `venta` (`id_venta`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
