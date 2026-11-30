<?php
/**
 * Configuración de API DNI/RUC y datos de la empresa para Boletas y Facturas.
 *
 * Proveedores soportados:
 *  - 'apisperu' => https://apisperu.com/servicios/dniruc
 *  - 'apiperu'  => https://apiperu.pe/
 */

const EMPRESA_RUC       = '20603027613';
const EMPRESA_RAZON     = 'MINIMARKET A LA VUELTA S.A.C.';
const EMPRESA_DIRECCION = 'Bagua Grande, Utcubamba, Amazonas';
const EMPRESA_TELEFONO  = '989 563 651';
const EMPRESA_EMAIL     = 'ventas@minimarketalavuelta.com';

// Selecciona 'apisperu' (apisperu.com) o 'apiperu' (apiperu.pe) y pega tu token
const API_PROVEEDOR = 'apisperu';
const API_TOKEN     = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJlbWFpbCI6ImdlaXNlbmFndWlsYXJwb21wYTA3QGdtYWlsLmNvbSIsImp0aSI6IjBlYTAxNWY0OGE5MDMzZmEifQ.AevjqMLzH9ZobFU4SYzmocr4u7nJK4rkn1zpb_oj3Xw'; // <--- PEGA AQUÍ TU TOKEN DE apisperu.com O apiperu.pe
