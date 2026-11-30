<?php
/**
 * Configuración de API DNI/RUC, API de Facturación Electrónica (APIsPERU)
 * y datos de la empresa para Boletas y Facturas.
 *
 * Proveedores DNI/RUC soportados:
 *  - 'apisperu' => https://apisperu.com/servicios/dniruc
 *  - 'apiperu'  => https://apiperu.pe/
 *
 * Facturación Electrónica SUNAT (UBL 2.1):
 *  - https://apisperu.com/servicios/facturacion
 *  - Documentación: https://facturacion.apisperu.com/
 */

const EMPRESA_RUC              = '20603027613';
const EMPRESA_RAZON            = 'MINIMARKET A LA VUELTA S.A.C.';
const EMPRESA_NOMBRE_COMERCIAL = 'MINIMARKET A LA VUELTA';
const EMPRESA_DIRECCION        = 'Bagua Grande, Utcubamba, Amazonas';
const EMPRESA_UBIGEO           = '010701';
const EMPRESA_DEPARTAMENTO     = 'AMAZONAS';
const EMPRESA_PROVINCIA        = 'UTCUBAMBA';
const EMPRESA_DISTRITO         = 'BAGUA GRANDE';
const EMPRESA_TELEFONO         = '989 563 651';
const EMPRESA_EMAIL            = 'ventas@minimarketalavuelta.com';

// --- API Consulta DNI / RUC ---
// Selecciona 'apisperu' (apisperu.com) o 'apiperu' (apiperu.pe) y pega tu token
const API_PROVEEDOR = 'apisperu';
const API_TOKEN     = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJlbWFpbCI6ImdlaXNlbmFndWlsYXJwb21wYTA3QGdtYWlsLmNvbSIsImp0aSI6IjBlYTAxNWY0OGE5MDMzZmEifQ.AevjqMLzH9ZobFU4SYzmocr4u7nJK4rkn1zpb_oj3Xw';

// --- API Facturación Electrónica APIsPERU (https://apisperu.com/servicios/facturacion) ---
// También puedes configurar el token desde el menú: Administración -> Facturación SUNAT.
// Si FACTURACION_TOKEN queda vacío, el sistema funciona en Modo Demo (simulación UBL 2.1).
const FACTURACION_ACTIVA     = true;
const FACTURACION_AUTO_ENVIO = true;
const FACTURACION_API_URL    = 'https://facturacion.apisperu.com/api/v1';
const FACTURACION_TOKEN      = ''; // <--- PEGA AQUÍ EL TOKEN DE EMPRESA DE facturacion.apisperu.com
