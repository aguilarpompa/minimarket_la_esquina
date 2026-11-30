-- Instalación nueva. Para una base existente, usa actualizar_base_existente.sql.
-- ==============================================================
-- SISTEMA MINIMARKET - BASE DE DATOS `bd_minimarket`
-- ==============================================================

CREATE DATABASE IF NOT EXISTS `bd_minimarket` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `bd_minimarket`;
SET NAMES utf8mb4;
SET time_zone = '-05:00';

-- 1. TABLA USUARIO
CREATE TABLE `usuario` (
  `id_usuario` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(145) NOT NULL,
  `login` varchar(45) NOT NULL UNIQUE,
  `password` varchar(255) NOT NULL,
  `estado` varchar(45) NOT NULL DEFAULT 'ACTIVO',
  `rol` enum('Administrador','Cajero') NOT NULL DEFAULT 'Cajero',
  PRIMARY KEY (`id_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `usuario` (`id_usuario`, `nombre`, `login`, `password`, `estado`, `rol`) VALUES
(1, 'Administrador del Sistema', 'admin', '$2y$10$f2.iHt8HWguhTQBd7dbLY.Cikq1FxgjR1l0HT0PEcKcoIuBWenQVW', 'ACTIVO', 'Administrador'),
(2, 'Cajero Principal', 'cajero', '$2y$10$XAM/03kdl14HRA3VAEJtn.2jFvkjht.cw04SMa1F1tH8mERxbw7MC', 'ACTIVO', 'Cajero');

-- 2. TABLA CATEGORIA
CREATE TABLE `categoria` (
  `id_categoria` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) NOT NULL,
  PRIMARY KEY (`id_categoria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `categoria` (`id_categoria`, `nombre`) VALUES
(1, 'Abarrotes'),
(2, 'Lácteos y Embutidos'),
(3, 'Bebidas y Aguas'),
(4, 'Snacks y Golosinas'),
(5, 'Limpieza y Hogar'),
(6, 'Cuidado Personal');

-- 3. TABLA PROVEEDOR
CREATE TABLE `proveedor` (
  `id_proveedor` int(11) NOT NULL AUTO_INCREMENT,
  `ruc` varchar(11) NOT NULL,
  `razon_social` varchar(100) NOT NULL,
  `telefono` varchar(15) NOT NULL,
  `direccion` varchar(145) NOT NULL,
  PRIMARY KEY (`id_proveedor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `proveedor` (`id_proveedor`, `ruc`, `razon_social`, `telefono`, `direccion`) VALUES
(1, '20100070970', 'Alicorp S.A.A.', '912345678', 'Av. Central 200, Callao'),
(2, '20100190797', 'Leche Gloria S.A.', '945678123', 'Av. República de Panamá 2461, Lima'),
(3, '20415932376', 'Arca Continental Lindley S.A.', '998877665', 'Av. Javier Prado Este 4200, Lima'),
(4, '20501234567', 'Distribuidora Global S.A.C.', '987654321', 'Av. Industrial 502, Lima');

-- 4. TABLA CLIENTE
CREATE TABLE `cliente` (
  `id_cliente` int(11) NOT NULL AUTO_INCREMENT,
  `tipo_doc` enum('DNI','RUC','VARIOS') NOT NULL DEFAULT 'DNI',
  `numero_doc` varchar(15) DEFAULT NULL,
  `nombre` varchar(145) NOT NULL,
  `telefono` varchar(15) DEFAULT NULL,
  `direccion` varchar(145) DEFAULT NULL,
  PRIMARY KEY (`id_cliente`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `cliente` (`id_cliente`, `tipo_doc`, `numero_doc`, `nombre`, `telefono`, `direccion`) VALUES
(1, 'VARIOS', '00000000', 'Clientes Varios / Público General', '900000000', 'Ciudad'),
(2, 'DNI', '74859612', 'Carlos Mendoza Silva', '987112233', 'Av. Los Próceres 450'),
(3, 'DNI', '45871236', 'María Fernanda Torres', '998334455', 'Jr. Las Flores 182'),
(4, 'RUC', '20601234567', 'Comercial Don Pepe E.I.R.L.', '911223344', 'Av. Grau 820');

-- 5. TABLA PRODUCTO
CREATE TABLE `producto` (
  `id_producto` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(145) NOT NULL,
  `precio_compra` double NOT NULL,
  `precio_venta` double NOT NULL,
  `stock` int(11) NOT NULL,
  `stock_minimo` int(11) NOT NULL DEFAULT 5,
  `fecha_vencimiento` date DEFAULT NULL,
  `estado` enum('ACTIVO','INACTIVO') NOT NULL DEFAULT 'ACTIVO',
  `codigo_barra` varchar(50) DEFAULT NULL,
  `CATEGORIA_id_categoria` int(11) NOT NULL,
  `PROVEEDOR_id_proveedor` int(11) NOT NULL,
  PRIMARY KEY (`id_producto`),
  CONSTRAINT `fk_producto_categoria` FOREIGN KEY (`CATEGORIA_id_categoria`) REFERENCES `categoria` (`id_categoria`) ON DELETE RESTRICT,
  CONSTRAINT `fk_producto_proveedor` FOREIGN KEY (`PROVEEDOR_id_proveedor`) REFERENCES `proveedor` (`id_proveedor`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `producto` (`id_producto`, `nombre`, `precio_compra`, `precio_venta`, `stock`, `stock_minimo`, `fecha_vencimiento`, `estado`, `codigo_barra`, `CATEGORIA_id_categoria`, `PROVEEDOR_id_proveedor`) VALUES
(1, 'Arroz Costeño Extra 1kg', 3.80, 4.80, 45, 10, '2026-12-31', 'ACTIVO', '7750123456781', 1, 1),
(2, 'Aceite Primor Clásico 900ml', 7.50, 9.20, 30, 8, '2026-11-20', 'ACTIVO', '7750123456782', 1, 1),
(3, 'Leche Gloria Azul Entera 400g', 3.40, 4.20, 52, 12, '2027-01-15', 'ACTIVO', '7750123456784', 2, 2),
(4, 'Gaseosa Inka Kola 1.5L', 4.50, 6.00, 24, 6, '2026-09-30', 'ACTIVO', '7750123456785', 3, 3),
(5, 'Gaseosa Coca Cola 1.5L', 4.50, 6.00, 20, 6, '2026-09-30', 'ACTIVO', '7750123456786', 3, 3),
(6, 'Galletas Oreo 6 unidades', 1.20, 1.80, 8, 15, '2026-08-10', 'ACTIVO', '7750123456787', 4, 4),
(7, 'Detergente Ariel 1kg', 8.20, 10.50, 18, 5, '2028-05-01', 'ACTIVO', '7750123456788', 5, 4),
(8, 'Papel Higiénico Suave x4', 4.10, 5.50, 4, 10, '2029-01-01', 'ACTIVO', '7750123456789', 5, 4);

-- CAJA POR TURNOS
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

-- 6. TABLA VENTA
CREATE TABLE `venta` (
  `id_venta` bigint(20) NOT NULL AUTO_INCREMENT,
  `serie` varchar(10) NOT NULL DEFAULT 'T001',
  `correlativo` int(10) unsigned NOT NULL DEFAULT 0,
  `numero_comprobante` varchar(20) NOT NULL,
  `tipo_comprobante` enum('TICKET','BOLETA','FACTURA') NOT NULL DEFAULT 'TICKET',
  `fecha_hora` datetime NOT NULL,
  `subtotal` double NOT NULL,
  `igv` double DEFAULT 0,
  `total` double NOT NULL,
  `estado` enum('Completada','Anulada') NOT NULL DEFAULT 'Completada',
  `CLIENTE_id_cliente` int(11) NOT NULL,
  `USUARIO_id_usuario` int(11) NOT NULL,
  `clave_operacion` char(32) DEFAULT NULL,
  `caja_turno_id` BIGINT DEFAULT NULL,
  PRIMARY KEY (`id_venta`),
  UNIQUE KEY `uq_venta_clave_operacion` (`clave_operacion`),
  KEY `idx_venta_turno_estado` (`caja_turno_id`, `estado`),
  CONSTRAINT `fk_venta_caja_turno` FOREIGN KEY (`caja_turno_id`) REFERENCES `caja_turno` (`id_turno`),
  CONSTRAINT `fk_venta_cliente` FOREIGN KEY (`CLIENTE_id_cliente`) REFERENCES `cliente` (`id_cliente`),
  CONSTRAINT `fk_venta_usuario` FOREIGN KEY (`USUARIO_id_usuario`) REFERENCES `usuario` (`id_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `venta` (`id_venta`, `serie`, `correlativo`, `numero_comprobante`, `tipo_comprobante`, `fecha_hora`, `subtotal`, `igv`, `total`, `estado`, `CLIENTE_id_cliente`, `USUARIO_id_usuario`) VALUES
(1, 'T001', 1, 'T001-00000001', 'TICKET', NOW() - INTERVAL 2 DAY, 20.17, 3.63, 23.80, 'Completada', 1, 1),
(2, 'B001', 1, 'B001-00000001', 'BOLETA', NOW() - INTERVAL 1 DAY, 33.05, 5.95, 39.00, 'Completada', 2, 1),
(3, 'F001', 1, 'F001-00000001', 'FACTURA', NOW(), 84.75, 15.25, 100.00, 'Completada', 4, 1);

-- 7. TABLA VENTA_DETALLE
CREATE TABLE `venta_detalle` (
  `id_detalle` int(11) NOT NULL AUTO_INCREMENT,
  `cantidad` int(11) NOT NULL,
  `precio_unitario` double NOT NULL,
  `subtotal` double NOT NULL,
  `VENTA_id_venta` bigint(20) NOT NULL,
  `PRODUCTO_id_producto` int(11) NOT NULL,
  PRIMARY KEY (`id_detalle`),
  CONSTRAINT `fk_detalle_venta` FOREIGN KEY (`VENTA_id_venta`) REFERENCES `venta` (`id_venta`) ON DELETE CASCADE,
  CONSTRAINT `fk_detalle_producto` FOREIGN KEY (`PRODUCTO_id_producto`) REFERENCES `producto` (`id_producto`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `venta_detalle` (`id_detalle`, `cantidad`, `precio_unitario`, `subtotal`, `VENTA_id_venta`, `PRODUCTO_id_producto`) VALUES
(1, 2, 4.80, 9.60, 1, 1),
(2, 1, 9.20, 9.20, 1, 2),
(3, 1, 5.00, 5.00, 1, 4),
(4, 5, 4.20, 21.00, 2, 3),
(5, 3, 6.00, 18.00, 2, 5),
(6, 10, 10.00, 100.00, 3, 7);

-- 8. TABLA PAGO
CREATE TABLE `pago` (
  `id_pago` bigint(20) NOT NULL AUTO_INCREMENT,
  `fecha_hora` datetime NOT NULL,
  `monto` double NOT NULL,
  `metodo_pago` enum('Efectivo','Yape','Plin','Tarjeta','Transferencia') NOT NULL DEFAULT 'Efectivo',
  `VENTA_id_venta` bigint(20) NOT NULL,
  `monto_recibido` decimal(16,2) DEFAULT NULL,
  PRIMARY KEY (`id_pago`),
  CONSTRAINT `fk_pago_venta` FOREIGN KEY (`VENTA_id_venta`) REFERENCES `venta` (`id_venta`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `pago` (`id_pago`, `fecha_hora`, `monto`, `metodo_pago`, `VENTA_id_venta`) VALUES
(1, NOW() - INTERVAL 2 DAY, 23.80, 'Efectivo', 1),
(2, NOW() - INTERVAL 1 DAY, 39.00, 'Yape', 2),
(3, NOW(), 100.00, 'Tarjeta', 3);

-- 9. TABLA SERIE_COMPROBANTE (CORRELATIVOS AUTOMATICOS)
CREATE TABLE `serie_comprobante` (
  `id_serie` int(11) NOT NULL AUTO_INCREMENT,
  `tipo_comprobante` enum('TICKET','BOLETA','FACTURA') NOT NULL UNIQUE,
  `serie` varchar(10) NOT NULL UNIQUE,
  `correlativo_actual` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_serie`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `serie_comprobante` (`tipo_comprobante`, `serie`, `correlativo_actual`) VALUES
('TICKET',  'T001', 1),
('BOLETA',  'B001', 1),
('FACTURA', 'F001', 1);

-- 10. TABLA COMPRA Y COMPRA_DETALLE
CREATE TABLE `compra` (
  `id_compra` bigint(20) NOT NULL AUTO_INCREMENT,
  `tipo_comprobante` enum('FACTURA','BOLETA','GUIA') NOT NULL DEFAULT 'FACTURA',
  `serie` varchar(10) NOT NULL,
  `numero_comprobante` varchar(20) NOT NULL,
  `fecha_emision` date NOT NULL,
  `fecha_registro` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `observaciones` varchar(255) DEFAULT NULL,
  `estado` enum('Registrada','Anulada') NOT NULL DEFAULT 'Registrada',
  `PROVEEDOR_id_proveedor` int(11) NOT NULL,
  `USUARIO_id_usuario` int(11) NOT NULL,
  PRIMARY KEY (`id_compra`),
  KEY `idx_compra_comprobante` (`serie`, `numero_comprobante`),
  CONSTRAINT `fk_compra_proveedor` FOREIGN KEY (`PROVEEDOR_id_proveedor`) REFERENCES `proveedor` (`id_proveedor`) ON DELETE RESTRICT,
  CONSTRAINT `fk_compra_usuario` FOREIGN KEY (`USUARIO_id_usuario`) REFERENCES `usuario` (`id_usuario`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `compra_detalle` (
  `id_detalle` bigint(20) NOT NULL AUTO_INCREMENT,
  `cantidad` int(11) NOT NULL,
  `precio_compra` decimal(12,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  `COMPRA_id_compra` bigint(20) NOT NULL,
  `PRODUCTO_id_producto` int(11) NOT NULL,
  PRIMARY KEY (`id_detalle`),
  CONSTRAINT `fk_compra_det_compra` FOREIGN KEY (`COMPRA_id_compra`) REFERENCES `compra` (`id_compra`) ON DELETE CASCADE,
  CONSTRAINT `fk_compra_det_producto` FOREIGN KEY (`PRODUCTO_id_producto`) REFERENCES `producto` (`id_producto`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- KARDEX DE INVENTARIO (por cantidades)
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
