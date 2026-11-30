# Integración API de Facturación Electrónica — APIsPERU (UBL 2.1)

Este sistema incluye la integración completa con la **API de Facturación Electrónica SUNAT de APIsPERU** (`https://apisperu.com/servicios/facturacion` · Documentación: `https://facturacion.apisperu.com/`).

## ¿Qué se agregó?

- **`includes/facturacion_apisperu.php`**: Motor UBL 2.1 que construye el JSON oficial para Boletas (`03`) y Facturas (`01`) —soportando operaciones **Gravadas (IGV 18%)** y **Exoneradas (Ley de la Amazonía)**—, envía el comprobante a `POST /api/v1/invoice/send`, consulta el estado CDR en `GET /api/v1/invoice/status`, y descarga **PDF oficial** (`POST /api/v1/invoice/pdf`), **XML firmado** (`POST /api/v1/invoice/xml`) y **CDR (.zip)**.
- **`facturacion.php`** (**Administración → Facturación SUNAT**): Panel para pegar tu **Token de Empresa** de APIsPERU, configurar datos fiscales (RUC, Razón Social, Ubigeo), ver el estado de todas las Boletas y Facturas, emitir/reenviar a SUNAT, consultar CDR, descargar PDF/XML/CDR e inspeccionar el **JSON UBL 2.1**.
- **`api_facturacion.php`**: Endpoint autenticado con protección CSRF para envío a SUNAT, consulta de estado CDR y descarga de archivos.
- **Integración automática en `registrar_venta.php`, `ticket.php` e `historial.php`**: Al registrar una Boleta o Factura, el sistema la emite automáticamente a APIsPERU (sin bloquear la venta si hay fallo de red) y muestra el estado SUNAT, hash CPE y botones de descarga directamente en el comprobante y el historial.
- **Tablas automáticas (`agregar_facturacion.sql` y `database.sql`)**: Las tablas `facturacion_config` y `facturacion_electronica` se crean automáticamente al abrir el módulo o registrar una venta (también puedes importar `agregar_facturacion.sql` manualmente en phpMyAdmin sin borrar tus datos).

## Cómo activar el envío real a SUNAT (Beta o Producción)

1. Crea una cuenta gratuita en [apisperu.com/servicios/facturacion](https://apisperu.com/servicios/facturacion) (el plan gratuito permite hasta **200 comprobantes**).
2. Registra tu empresa en el panel de APIsPERU usando el ambiente **`beta`** (para pruebas SUNAT con el docente) o **`produccion`**. Al crear la empresa, APIsPERU genera un **Token de Empresa** que no caduca.
3. En Minimarket A la Vuelta, inicia sesión como **Administrador** (`admin`), entra a **Administración → Facturación SUNAT**, pega el **Token de Empresa** y pulsa **Guardar configuración** (también puedes pegarlo en `FACTURACION_TOKEN` dentro de `includes/api_config.php`).

> **Modo Demo automático**: Si aún no pegas tu token, el sistema funciona en **Modo Demo** generando el JSON UBL 2.1 y un XML de vista previa para que puedas demostrar el flujo completo sin errores durante tu presentación.
