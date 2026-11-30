<?php
require_once __DIR__ . '/api_config.php';

/**
 * Integración con API de Facturación Electrónica SUNAT (UBL 2.1) de APIsPERU.
 * Documentación oficial: https://facturacion.apisperu.com/
 */

function facturacionEnsure(mysqli $conexion): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    try {
    $conexion->query("CREATE TABLE IF NOT EXISTS `facturacion_config` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conexion->query("CREATE TABLE IF NOT EXISTS `facturacion_electronica` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $check = $conexion->query('SELECT id FROM facturacion_config WHERE id = 1');
    if ($check && !$check->fetch_assoc()) {
        $stmt = $conexion->prepare('INSERT INTO facturacion_config
            (id, activo, auto_envio, api_url, api_token, empresa_ruc, empresa_razon, empresa_nombre_comercial,
             empresa_direccion, empresa_ubigueo, empresa_departamento, empresa_provincia, empresa_distrito)
            VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        if ($stmt) {
            stmtExecute($stmt, [
                FACTURACION_ACTIVA ? 1 : 0,
                FACTURACION_AUTO_ENVIO ? 1 : 0,
                FACTURACION_API_URL,
                FACTURACION_TOKEN,
                EMPRESA_RUC,
                EMPRESA_RAZON,
                EMPRESA_NOMBRE_COMERCIAL,
                EMPRESA_DIRECCION,
                EMPRESA_UBIGEO,
                EMPRESA_DEPARTAMENTO,
                EMPRESA_PROVINCIA,
                EMPRESA_DISTRITO,
            ]);
        }
    }

        $ensured = true;
    } catch (Throwable $e) {
        error_log('FacturacionEnsure: ' . $e->getMessage());
    }
}

function facturacionGetConfig(mysqli $conexion): array
{
    facturacionEnsure($conexion);
    $defaults = [
        'activo' => FACTURACION_ACTIVA,
        'auto_envio' => FACTURACION_AUTO_ENVIO,
        'api_url' => rtrim(trim(getenv('MINIMARKET_FACTURACION_URL') ?: FACTURACION_API_URL), '/'),
        'api_token' => trim(getenv('MINIMARKET_FACTURACION_TOKEN') ?: FACTURACION_TOKEN),
        'empresa_ruc' => EMPRESA_RUC,
        'empresa_razon' => EMPRESA_RAZON,
        'empresa_nombre_comercial' => EMPRESA_NOMBRE_COMERCIAL,
        'empresa_direccion' => EMPRESA_DIRECCION,
        'empresa_ubigueo' => EMPRESA_UBIGEO,
        'empresa_departamento' => EMPRESA_DEPARTAMENTO,
        'empresa_provincia' => EMPRESA_PROVINCIA,
        'empresa_distrito' => EMPRESA_DISTRITO,
    ];

    $res = @$conexion->query('SELECT * FROM facturacion_config WHERE id = 1');
    if (!$res) {
        return $defaults;
    }
    $row = $res->fetch_assoc();
    if (!$row) {
        return $defaults;
    }

    $dbToken = trim((string) ($row['api_token'] ?? ''));
    $envToken = trim((string) (getenv('MINIMARKET_FACTURACION_TOKEN') ?: ''));
    $finalToken = $dbToken !== '' ? $dbToken : ($envToken !== '' ? $envToken : trim(FACTURACION_TOKEN));

    return [
        'activo' => (bool) ($row['activo'] ?? 1),
        'auto_envio' => (bool) ($row['auto_envio'] ?? 1),
        'api_url' => rtrim(trim((string) ($row['api_url'] ?: FACTURACION_API_URL)), '/'),
        'api_token' => $finalToken,
        'empresa_ruc' => trim((string) ($row['empresa_ruc'] ?: EMPRESA_RUC)),
        'empresa_razon' => trim((string) ($row['empresa_razon'] ?: EMPRESA_RAZON)),
        'empresa_nombre_comercial' => trim((string) ($row['empresa_nombre_comercial'] ?: EMPRESA_NOMBRE_COMERCIAL)),
        'empresa_direccion' => trim((string) ($row['empresa_direccion'] ?: EMPRESA_DIRECCION)),
        'empresa_ubigueo' => trim((string) ($row['empresa_ubigueo'] ?: EMPRESA_UBIGEO)),
        'empresa_departamento' => trim((string) ($row['empresa_departamento'] ?: EMPRESA_DEPARTAMENTO)),
        'empresa_provincia' => trim((string) ($row['empresa_provincia'] ?: EMPRESA_PROVINCIA)),
        'empresa_distrito' => trim((string) ($row['empresa_distrito'] ?: EMPRESA_DISTRITO)),
    ];
}

function facturacionSaveConfig(mysqli $conexion, array $input): void
{
    facturacionEnsure($conexion);
    $stmt = $conexion->prepare('UPDATE facturacion_config SET
        activo = ?, auto_envio = ?, api_url = ?, api_token = ?,
        empresa_ruc = ?, empresa_razon = ?, empresa_nombre_comercial = ?,
        empresa_direccion = ?, empresa_ubigueo = ?, empresa_departamento = ?,
        empresa_provincia = ?, empresa_distrito = ?
        WHERE id = 1');
    if (!$stmt) {
        throw new RuntimeException('No se pudo preparar la actualización de configuración.');
    }
    stmtExecute($stmt, [
        !empty($input['activo']) ? 1 : 0,
        !empty($input['auto_envio']) ? 1 : 0,
        rtrim(trim((string) ($input['api_url'] ?: FACTURACION_API_URL)), '/'),
        trim((string) ($input['api_token'] ?? '')),
        trim((string) ($input['empresa_ruc'] ?: EMPRESA_RUC)),
        trim((string) ($input['empresa_razon'] ?: EMPRESA_RAZON)),
        trim((string) ($input['empresa_nombre_comercial'] ?: EMPRESA_NOMBRE_COMERCIAL)),
        trim((string) ($input['empresa_direccion'] ?: EMPRESA_DIRECCION)),
        trim((string) ($input['empresa_ubigueo'] ?: EMPRESA_UBIGEO)),
        trim((string) ($input['empresa_departamento'] ?: EMPRESA_DEPARTAMENTO)),
        trim((string) ($input['empresa_provincia'] ?: EMPRESA_PROVINCIA)),
        trim((string) ($input['empresa_distrito'] ?: EMPRESA_DISTRITO)),
    ]);
}

function facturacionMontoALetras(float $monto): string
{
    $centavosTotal = (int) round(abs($monto) * 100);
    $entero = intdiv($centavosTotal, 100);
    $centavos = str_pad((string) ($centavosTotal % 100), 2, '0', STR_PAD_LEFT);
    $u = [
        '', 'UN', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
        'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISEIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
        'VEINTE', 'VEINTIUN', 'VEINTIDOS', 'VEINTITRES', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISEIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE',
    ];
    $d = [3 => 'TREINTA', 4 => 'CUARENTA', 5 => 'CINCUENTA', 6 => 'SESENTA', 7 => 'SETENTA', 8 => 'OCHENTA', 9 => 'NOVENTA'];
    $c = [1 => 'CIENTO', 2 => 'DOSCIENTOS', 3 => 'TRESCIENTOS', 4 => 'CUATROCIENTOS', 5 => 'QUINIENTOS', 6 => 'SEISCIENTOS', 7 => 'SETECIENTOS', 8 => 'OCHOCIENTOS', 9 => 'NOVECIENTOS'];
    $grp = function (int $n) use ($u, $d, $c): string {
        if ($n === 0) return '';
        if ($n === 100) return 'CIEN';
        $t = $n >= 100 ? $c[intdiv($n, 100)] . ($n % 100 ? ' ' : '') : '';
        $r = $n % 100;
        if ($r > 0) {
            $t .= $r < 30 ? $u[$r] : $d[intdiv($r, 10)] . ($r % 10 ? ' Y ' . $u[$r % 10] : '');
        }
        return $t;
    };
    if ($entero === 0) {
        $txt = 'CERO';
    } else {
        $p = [];
        $mill = intdiv($entero, 1000000);
        $rest = $entero % 1000000;
        if ($mill > 0) $p[] = $mill === 1 ? 'UN MILLON' : $grp($mill) . ' MILLONES';
        $mil = intdiv($rest, 1000);
        $cen = $rest % 1000;
        if ($mil > 0) $p[] = $mil === 1 ? 'UN MIL' : $grp($mil) . ' MIL';
        if ($cen > 0) $p[] = $grp($cen);
        $txt = implode(' ', $p);
    }
    return "SON {$txt} CON {$centavos}/100 SOLES";
}

function facturacionLoadSale(mysqli $conexion, int $saleId, ?int $cashierId = null): ?array
{
    facturacionEnsure($conexion);
    $stmt = $conexion->prepare('SELECT v.*, c.nombre AS cliente, c.tipo_doc AS cliente_tipo_doc,
            c.numero_doc AS cliente_num_doc, c.direccion AS cliente_dir, u.nombre AS cajero
        FROM venta v
        JOIN cliente c ON c.id_cliente = v.CLIENTE_id_cliente
        JOIN usuario u ON u.id_usuario = v.USUARIO_id_usuario
        WHERE v.id_venta = ? AND (? IS NULL OR v.USUARIO_id_usuario = ?)');
    if (!$stmt || !stmtExecute($stmt, [$saleId, $cashierId, $cashierId])) {
        return null;
    }
    $sale = $stmt->get_result()->fetch_assoc();
    if (!$sale) {
        return null;
    }

    $detStmt = $conexion->prepare('SELECT d.id_detalle, d.cantidad, d.precio_unitario, d.subtotal,
            p.id_producto, p.nombre, p.codigo_barra
        FROM venta_detalle d
        JOIN producto p ON p.id_producto = d.PRODUCTO_id_producto
        WHERE d.VENTA_id_venta = ?
        ORDER BY d.id_detalle');
    $details = [];
    if ($detStmt && stmtExecute($detStmt, [$saleId])) {
        $details = $detStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    $facStmt = $conexion->prepare('SELECT * FROM facturacion_electronica WHERE VENTA_id_venta = ?');
    $facturacion = null;
    if ($facStmt && stmtExecute($facStmt, [$saleId])) {
        $facturacion = $facStmt->get_result()->fetch_assoc() ?: null;
    }

    return [
        'sale' => $sale,
        'details' => $details,
        'facturacion' => $facturacion,
    ];
}

function facturacionBuildPayload(array $sale, array $details, array $cfg): array
{
    $tipoComprobante = strtoupper((string) ($sale['tipo_comprobante'] ?? ''));
    if (!in_array($tipoComprobante, ['FACTURA', 'BOLETA'], true)) {
        throw new DomainException('Solo las Boletas y Facturas se emiten electrónicamente ante SUNAT.');
    }

    $tipoDoc = $tipoComprobante === 'FACTURA' ? '01' : '03';
    $serie = (string) ($sale['serie'] ?: ($tipoDoc === '01' ? 'F001' : 'B001'));
    $correlativo = (int) ($sale['correlativo'] ?? 0);
    if ($correlativo <= 0 && !empty($sale['numero_comprobante']) && strpos($sale['numero_comprobante'], '-') !== false) {
        $parts = explode('-', (string) $sale['numero_comprobante'], 2);
        $correlativo = (int) ltrim($parts[1], '0');
    }
    if ($correlativo <= 0) {
        $correlativo = (int) $sale['id_venta'];
    }

    $conIgv = (float) ($sale['igv'] ?? 0) > 0.0001;
    $clienteTipo = strtoupper((string) ($sale['cliente_tipo_doc'] ?? ''));
    $clienteNum = preg_replace('/\D+/', '', (string) ($sale['cliente_num_doc'] ?? ''));
    if ($tipoDoc === '01') {
        $sunatClientTipo = '6';
    } elseif ($clienteTipo === 'RUC' && strlen($clienteNum) === 11) {
        $sunatClientTipo = '6';
    } elseif ($clienteTipo === 'DNI' && strlen($clienteNum) === 8) {
        $sunatClientTipo = '1';
    } else {
        $sunatClientTipo = '0';
        $clienteNum = $clienteNum !== '' ? $clienteNum : '00000000';
    }

    $itemsPayload = [];
    $sumGravadas = 0.0;
    $sumExoneradas = 0.0;
    $sumIgv = 0.0;

    foreach ($details as $idx => $d) {
        $qty = (float) $d['cantidad'];
        $lineTotal = round((float) $d['subtotal'], 2);
        $unitPrice = round((float) $d['precio_unitario'], 2);
        $codProd = trim((string) ($d['codigo_barra'] ?? ''));
        if ($codProd === '') {
            $codProd = 'P' . str_pad((string) ($d['id_producto'] ?? ($idx + 1)), 4, '0', STR_PAD_LEFT);
        }

        if ($conIgv) {
            $valorVenta = round($lineTotal / 1.18, 2);
            $igvItem = round($lineTotal - $valorVenta, 2);
            $valorUnitario = $qty > 0 ? round($valorVenta / $qty, 6) : round($unitPrice / 1.18, 6);
            $sumGravadas = round($sumGravadas + $valorVenta, 2);
            $sumIgv = round($sumIgv + $igvItem, 2);

            $itemsPayload[] = [
                'codProducto' => $codProd,
                'unidad' => 'NIU',
                'descripcion' => mb_substr(trim((string) $d['nombre']), 0, 250, 'UTF-8'),
                'cantidad' => $qty,
                'mtoValorUnitario' => $valorUnitario,
                'mtoValorVenta' => $valorVenta,
                'mtoBaseIgv' => $valorVenta,
                'porcentajeIgv' => 18,
                'igv' => $igvItem,
                'tipAfeIgv' => 10,
                'totalImpuestos' => $igvItem,
                'mtoPrecioUnitario' => $unitPrice,
            ];
        } else {
            $valorVenta = $lineTotal;
            $valorUnitario = $unitPrice;
            $sumExoneradas = round($sumExoneradas + $valorVenta, 2);

            $itemsPayload[] = [
                'codProducto' => $codProd,
                'unidad' => 'NIU',
                'descripcion' => mb_substr(trim((string) $d['nombre']), 0, 250, 'UTF-8'),
                'cantidad' => $qty,
                'mtoValorUnitario' => $valorUnitario,
                'mtoValorVenta' => $valorVenta,
                'mtoBaseIgv' => $valorVenta,
                'porcentajeIgv' => 0,
                'igv' => 0,
                'tipAfeIgv' => 20,
                'totalImpuestos' => 0,
                'mtoPrecioUnitario' => $unitPrice,
            ];
        }
    }

    $valorVentaTotal = round($sumGravadas + $sumExoneradas, 2);
    $totalImpuestos = round($sumIgv, 2);
    $mtoImpVenta = round($valorVentaTotal + $totalImpuestos, 2);

    $fechaTs = strtotime((string) ($sale['fecha_hora'] ?? 'now')) ?: time();
    $fechaEmision = date('Y-m-d\TH:i:sP', $fechaTs);

    $legends = [
        [
            'code' => '1000',
            'value' => facturacionMontoALetras($mtoImpVenta),
        ],
    ];
    if (!$conIgv) {
        $legends[] = [
            'code' => '2001',
            'value' => 'BIENES TRANSFERIDOS EN LA AMAZONÍA REGIÓN SELVA PARA SER CONSUMIDOS EN LA MISMA',
        ];
    }

    $payload = [
        'ublVersion' => '2.1',
        'tipoOperacion' => '0101',
        'tipoDoc' => $tipoDoc,
        'serie' => $serie,
        'correlativo' => (string) $correlativo,
        'fechaEmision' => $fechaEmision,
        'formaPago' => [
            'moneda' => 'PEN',
            'tipo' => 'Contado',
        ],
        'tipoMoneda' => 'PEN',
        'client' => [
            'tipoDoc' => $sunatClientTipo,
            'numDoc' => $clienteNum,
            'rznSocial' => mb_substr(trim((string) ($sale['cliente'] ?: 'CLIENTE VARIOS')), 0, 145, 'UTF-8'),
            'address' => [
                'direccion' => mb_substr(trim((string) ($sale['cliente_dir'] ?: $cfg['empresa_direccion'])), 0, 145, 'UTF-8'),
                'provincia' => $cfg['empresa_provincia'],
                'departamento' => $cfg['empresa_departamento'],
                'distrito' => $cfg['empresa_distrito'],
                'ubigueo' => $cfg['empresa_ubigueo'],
            ],
        ],
        'company' => [
            'ruc' => $cfg['empresa_ruc'],
            'razonSocial' => $cfg['empresa_razon'],
            'nombreComercial' => $cfg['empresa_nombre_comercial'],
            'address' => [
                'direccion' => $cfg['empresa_direccion'],
                'provincia' => $cfg['empresa_provincia'],
                'departamento' => $cfg['empresa_departamento'],
                'distrito' => $cfg['empresa_distrito'],
                'ubigueo' => $cfg['empresa_ubigueo'],
            ],
        ],
        'mtoIGV' => $totalImpuestos,
        'valorVenta' => $valorVentaTotal,
        'totalImpuestos' => $totalImpuestos,
        'subTotal' => $mtoImpVenta,
        'mtoImpVenta' => $mtoImpVenta,
        'details' => $itemsPayload,
        'legends' => $legends,
    ];

    if ($conIgv) {
        $payload['mtoOperGravadas'] = $sumGravadas;
    } else {
        $payload['mtoOperExoneradas'] = $sumExoneradas;
    }

    return $payload;
}

function facturacionHttpRequest(string $method, string $url, string $token, ?array $payload = null, string $accept = 'application/json'): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http_code' => 0, 'body' => '', 'error' => 'La extensión cURL de PHP no está habilitada en XAMPP.'];
    }

    $headers = [
        'Authorization: Bearer ' . $token,
        'Accept: ' . $accept,
    ];
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
    }

    $ch = curl_init();
    $opts = [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => false,
    ];
    if (strtoupper($method) === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload ?? [], JSON_UNESCAPED_UNICODE);
    }

    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'http_code' => $code, 'body' => '', 'content_type' => $contentType, 'error' => 'Error de conexión con APIsPERU: ' . $err];
    }

    return [
        'ok' => $code >= 200 && $code < 300,
        'http_code' => $code,
        'body' => $raw,
        'content_type' => $contentType,
        'error' => '',
    ];
}

function facturacionBuildDemoXml(array $payload, string $hash): string
{
    $esc = static fn($v): string => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $fecha = substr((string) $payload['fechaEmision'], 0, 10);
    $hora = substr((string) $payload['fechaEmision'], 11, 8);
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">' . "\n";
    $xml .= '  <cbc:UBLVersionID>2.1</cbc:UBLVersionID>' . "\n";
    $xml .= '  <cbc:CustomizationID>2.0</cbc:CustomizationID>' . "\n";
    $xml .= '  <cbc:ID>' . $esc($payload['serie'] . '-' . $payload['correlativo']) . '</cbc:ID>' . "\n";
    $xml .= '  <cbc:IssueDate>' . $esc($fecha) . '</cbc:IssueDate>' . "\n";
    $xml .= '  <cbc:IssueTime>' . $esc($hora) . '</cbc:IssueTime>' . "\n";
    $xml .= '  <cbc:InvoiceTypeCode listID="0101">' . $esc($payload['tipoDoc']) . '</cbc:InvoiceTypeCode>' . "\n";
    $xml .= '  <cbc:DocumentCurrencyCode>PEN</cbc:DocumentCurrencyCode>' . "\n";
    $xml .= '  <!-- XML UBL 2.1 generado en Modo Demo local. Configura tu token de facturacion.apisperu.com para firma digital y CDR real SUNAT -->' . "\n";
    $xml .= '  <cac:AccountingSupplierParty><cac:Party><cac:PartyIdentification><cbc:ID schemeID="6">' . $esc($payload['company']['ruc']) . '</cbc:ID></cac:PartyIdentification><cac:PartyLegalEntity><cbc:RegistrationName>' . $esc($payload['company']['razonSocial']) . '</cbc:RegistrationName></cac:PartyLegalEntity></cac:Party></cac:AccountingSupplierParty>' . "\n";
    $xml .= '  <cac:AccountingCustomerParty><cac:Party><cac:PartyIdentification><cbc:ID schemeID="' . $esc($payload['client']['tipoDoc']) . '">' . $esc($payload['client']['numDoc']) . '</cbc:ID></cac:PartyIdentification><cac:PartyLegalEntity><cbc:RegistrationName>' . $esc($payload['client']['rznSocial']) . '</cbc:RegistrationName></cac:PartyLegalEntity></cac:Party></cac:AccountingCustomerParty>' . "\n";
    $xml .= '  <cac:LegalMonetaryTotal><cbc:LineExtensionAmount currencyID="PEN">' . number_format((float) $payload['valorVenta'], 2, '.', '') . '</cbc:LineExtensionAmount><cbc:PayableAmount currencyID="PEN">' . number_format((float) $payload['mtoImpVenta'], 2, '.', '') . '</cbc:PayableAmount></cac:LegalMonetaryTotal>' . "\n";
    $xml .= '  <!-- DigestValue Demo: ' . $esc($hash) . ' -->' . "\n";
    $xml .= '</Invoice>' . "\n";
    return $xml;
}

function facturacionUpsertRecord(mysqli $conexion, array $record): void
{
    facturacionEnsure($conexion);
    $sql = 'INSERT INTO facturacion_electronica
        (VENTA_id_venta, tipo_doc, serie, correlativo, estado_sunat, modo, codigo_sunat, mensaje_sunat,
         notas_sunat, hash_cpe, xml_contenido, cdr_zip_base64, payload_json, respuesta_json, enviado_en)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            tipo_doc = VALUES(tipo_doc),
            serie = VALUES(serie),
            correlativo = VALUES(correlativo),
            estado_sunat = VALUES(estado_sunat),
            modo = VALUES(modo),
            codigo_sunat = VALUES(codigo_sunat),
            mensaje_sunat = VALUES(mensaje_sunat),
            notas_sunat = VALUES(notas_sunat),
            hash_cpe = COALESCE(VALUES(hash_cpe), hash_cpe),
            xml_contenido = COALESCE(VALUES(xml_contenido), xml_contenido),
            cdr_zip_base64 = COALESCE(VALUES(cdr_zip_base64), cdr_zip_base64),
            payload_json = VALUES(payload_json),
            respuesta_json = VALUES(respuesta_json),
            enviado_en = VALUES(enviado_en)';

    $stmt = $conexion->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('No se pudo guardar el registro de facturación electrónica.');
    }
    stmtExecute($stmt, [
        $record['VENTA_id_venta'],
        $record['tipo_doc'],
        $record['serie'],
        $record['correlativo'],
        $record['estado_sunat'],
        $record['modo'],
        $record['codigo_sunat'],
        $record['mensaje_sunat'],
        $record['notas_sunat'],
        $record['hash_cpe'],
        $record['xml_contenido'],
        $record['cdr_zip_base64'],
        $record['payload_json'],
        $record['respuesta_json'],
        $record['enviado_en'],
    ]);
}

function facturacionEnviarVenta(mysqli $conexion, int $saleId): array
{
    $cfg = facturacionGetConfig($conexion);
    if (!$cfg['activo']) {
        return ['ok' => false, 'estado' => 'PENDIENTE', 'mensaje' => 'La facturación electrónica está desactivada en configuración.'];
    }

    $loaded = facturacionLoadSale($conexion, $saleId);
    if (!$loaded) {
        return ['ok' => false, 'estado' => 'ERROR', 'mensaje' => 'No se encontró la venta solicitada.'];
    }

    $sale = $loaded['sale'];
    $details = $loaded['details'];
    if (!in_array(strtoupper((string) $sale['tipo_comprobante']), ['FACTURA', 'BOLETA'], true)) {
        return ['ok' => false, 'estado' => 'PENDIENTE', 'mensaje' => 'Los tickets internos POS no se envían a SUNAT.'];
    }

    $payload = facturacionBuildPayload($sale, $details, $cfg);
    $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $now = date('Y-m-d H:i:s');

    // MODO DEMO cuando aún no se configuró el token de empresa de facturacion.apisperu.com
    if ($cfg['api_token'] === '') {
        $hashDemo = substr(base64_encode(hash('sha256', $payload['company']['ruc'] . '|' . $payload['tipoDoc'] . '|' . $payload['serie'] . '|' . $payload['correlativo'] . '|' . $payload['mtoImpVenta'], true)), 0, 28);
        $xmlDemo = facturacionBuildDemoXml($payload, $hashDemo);
        $msgDemo = 'Modo Demo activo: JSON UBL 2.1 y XML generados localmente. Pega tu token de facturacion.apisperu.com en Administración -> Facturación SUNAT para emitir a SUNAT.';
        $respDemo = json_encode([
            'modo' => 'DEMO',
            'hash' => $hashDemo,
            'sunatResponse' => [
                'success' => true,
                'cdrResponse' => [
                    'accepted' => true,
                    'code' => '0',
                    'description' => $msgDemo,
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);

        facturacionUpsertRecord($conexion, [
            'VENTA_id_venta' => $saleId,
            'tipo_doc' => $payload['tipoDoc'],
            'serie' => $payload['serie'],
            'correlativo' => (int) $payload['correlativo'],
            'estado_sunat' => 'DEMO',
            'modo' => 'DEMO',
            'codigo_sunat' => 'DEMO',
            'mensaje_sunat' => $msgDemo,
            'notas_sunat' => null,
            'hash_cpe' => $hashDemo,
            'xml_contenido' => $xmlDemo,
            'cdr_zip_base64' => null,
            'payload_json' => $payloadJson,
            'respuesta_json' => $respDemo,
            'enviado_en' => $now,
        ]);

        return [
            'ok' => true,
            'modo' => 'DEMO',
            'estado' => 'DEMO',
            'codigo' => 'DEMO',
            'hash' => $hashDemo,
            'mensaje' => $msgDemo,
        ];
    }

    // ENVÍO REAL A APIsPERU (https://facturacion.apisperu.com/api/v1/invoice/send)
    $endpoint = $cfg['api_url'] . '/invoice/send';
    $http = facturacionHttpRequest('POST', $endpoint, $cfg['api_token'], $payload, 'application/json');

    if ($http['error'] !== '') {
        facturacionUpsertRecord($conexion, [
            'VENTA_id_venta' => $saleId,
            'tipo_doc' => $payload['tipoDoc'],
            'serie' => $payload['serie'],
            'correlativo' => (int) $payload['correlativo'],
            'estado_sunat' => 'ERROR',
            'modo' => 'REAL',
            'codigo_sunat' => 'HTTP_ERR',
            'mensaje_sunat' => $http['error'],
            'notas_sunat' => null,
            'hash_cpe' => null,
            'xml_contenido' => null,
            'cdr_zip_base64' => null,
            'payload_json' => $payloadJson,
            'respuesta_json' => null,
            'enviado_en' => $now,
        ]);
        return ['ok' => false, 'modo' => 'REAL', 'estado' => 'ERROR', 'mensaje' => $http['error']];
    }

    $data = json_decode($http['body'], true);
    if (!is_array($data)) {
        $msg = 'Respuesta inválida de APIsPERU (HTTP ' . $http['http_code'] . ').';
        facturacionUpsertRecord($conexion, [
            'VENTA_id_venta' => $saleId,
            'tipo_doc' => $payload['tipoDoc'],
            'serie' => $payload['serie'],
            'correlativo' => (int) $payload['correlativo'],
            'estado_sunat' => 'ERROR',
            'modo' => 'REAL',
            'codigo_sunat' => (string) $http['http_code'],
            'mensaje_sunat' => $msg,
            'notas_sunat' => null,
            'hash_cpe' => null,
            'xml_contenido' => null,
            'cdr_zip_base64' => null,
            'payload_json' => $payloadJson,
            'respuesta_json' => substr($http['body'], 0, 65000),
            'enviado_en' => $now,
        ]);
        return ['ok' => false, 'modo' => 'REAL', 'estado' => 'ERROR', 'mensaje' => $msg];
    }

    if (!$http['ok']) {
        $errMsg = $data['message'] ?? $data['error'] ?? ('Error de APIsPERU (HTTP ' . $http['http_code'] . ').');
        if (is_array($errMsg)) {
            $errMsg = json_encode($errMsg, JSON_UNESCAPED_UNICODE);
        }
        facturacionUpsertRecord($conexion, [
            'VENTA_id_venta' => $saleId,
            'tipo_doc' => $payload['tipoDoc'],
            'serie' => $payload['serie'],
            'correlativo' => (int) $payload['correlativo'],
            'estado_sunat' => 'ERROR',
            'modo' => 'REAL',
            'codigo_sunat' => (string) $http['http_code'],
            'mensaje_sunat' => (string) $errMsg,
            'notas_sunat' => null,
            'hash_cpe' => null,
            'xml_contenido' => null,
            'cdr_zip_base64' => null,
            'payload_json' => $payloadJson,
            'respuesta_json' => $http['body'],
            'enviado_en' => $now,
        ]);
        return ['ok' => false, 'modo' => 'REAL', 'estado' => 'ERROR', 'mensaje' => (string) $errMsg];
    }

    $xml = isset($data['xml']) && is_string($data['xml']) ? $data['xml'] : null;
    $hash = isset($data['hash']) && is_string($data['hash']) ? $data['hash'] : null;
    $sunat = is_array($data['sunatResponse'] ?? null) ? $data['sunatResponse'] : [];
    $cdrZip = isset($sunat['cdrZip']) && is_string($sunat['cdrZip']) ? $sunat['cdrZip'] : null;
    $cdrResp = is_array($sunat['cdrResponse'] ?? null) ? $sunat['cdrResponse'] : [];
    $sunatErr = is_array($sunat['error'] ?? null) ? $sunat['error'] : [];

    $accepted = !empty($sunat['success']) && (!isset($cdrResp['accepted']) || !empty($cdrResp['accepted']));
    if ($accepted) {
        $estado = 'ACEPTADO';
        $codigo = (string) ($cdrResp['code'] ?? '0');
        $mensaje = (string) ($cdrResp['description'] ?? 'Comprobante aceptado por SUNAT.');
    } elseif (!empty($sunatErr)) {
        $estado = 'RECHAZADO';
        $codigo = (string) ($sunatErr['code'] ?? 'ERR');
        $mensaje = (string) ($sunatErr['message'] ?? 'SUNAT rechazó el comprobante.');
    } else {
        $estado = 'RECHAZADO';
        $codigo = (string) ($cdrResp['code'] ?? 'RECH');
        $mensaje = (string) ($cdrResp['description'] ?? 'No se obtuvo confirmación de aceptación de SUNAT.');
    }

    $notes = null;
    if (!empty($cdrResp['notes']) && is_array($cdrResp['notes'])) {
        $notes = implode(' | ', array_map('strval', $cdrResp['notes']));
    }

    facturacionUpsertRecord($conexion, [
        'VENTA_id_venta' => $saleId,
        'tipo_doc' => $payload['tipoDoc'],
        'serie' => $payload['serie'],
        'correlativo' => (int) $payload['correlativo'],
        'estado_sunat' => $estado,
        'modo' => 'REAL',
        'codigo_sunat' => $codigo,
        'mensaje_sunat' => $mensaje,
        'notas_sunat' => $notes,
        'hash_cpe' => $hash,
        'xml_contenido' => $xml,
        'cdr_zip_base64' => $cdrZip,
        'payload_json' => $payloadJson,
        'respuesta_json' => $http['body'],
        'enviado_en' => $now,
    ]);

    return [
        'ok' => $estado === 'ACEPTADO',
        'modo' => 'REAL',
        'estado' => $estado,
        'codigo' => $codigo,
        'hash' => $hash,
        'mensaje' => $mensaje,
        'notas' => $notes,
    ];
}

function facturacionConsultarEstado(mysqli $conexion, int $saleId): array
{
    $cfg = facturacionGetConfig($conexion);
    if ($cfg['api_token'] === '') {
        return ['ok' => false, 'mensaje' => 'Configura tu token de facturacion.apisperu.com para consultar el estado CDR en SUNAT.'];
    }
    $loaded = facturacionLoadSale($conexion, $saleId);
    if (!$loaded) {
        return ['ok' => false, 'mensaje' => 'Venta no encontrada.'];
    }
    $sale = $loaded['sale'];
    $payload = facturacionBuildPayload($sale, $loaded['details'], $cfg);
    $query = http_build_query([
        'tipo' => $payload['tipoDoc'],
        'serie' => $payload['serie'],
        'numero' => $payload['correlativo'],
        'ruc' => $cfg['empresa_ruc'],
    ]);
    $http = facturacionHttpRequest('GET', $cfg['api_url'] . '/invoice/status?' . $query, $cfg['api_token']);
    if ($http['error'] !== '') {
        return ['ok' => false, 'mensaje' => $http['error']];
    }
    $data = json_decode($http['body'], true);
    if (!is_array($data)) {
        return ['ok' => false, 'mensaje' => 'Respuesta inválida al consultar estado CDR (HTTP ' . $http['http_code'] . ').'];
    }

    $cdrResp = is_array($data['cdrResponse'] ?? null) ? $data['cdrResponse'] : [];
    $sunatErr = is_array($data['error'] ?? null) ? $data['error'] : [];
    $accepted = !empty($data['success']) && (!isset($cdrResp['accepted']) || !empty($cdrResp['accepted']));
    $estado = $accepted ? 'ACEPTADO' : (!empty($sunatErr) ? 'RECHAZADO' : 'PENDIENTE');
    $codigo = (string) ($cdrResp['code'] ?? $sunatErr['code'] ?? $data['code'] ?? '');
    $mensaje = (string) ($cdrResp['description'] ?? $sunatErr['message'] ?? 'Consulta de estado completada.');
    $notes = !empty($cdrResp['notes']) && is_array($cdrResp['notes']) ? implode(' | ', array_map('strval', $cdrResp['notes'])) : null;

    facturacionUpsertRecord($conexion, [
        'VENTA_id_venta' => $saleId,
        'tipo_doc' => $payload['tipoDoc'],
        'serie' => $payload['serie'],
        'correlativo' => (int) $payload['correlativo'],
        'estado_sunat' => $estado,
        'modo' => 'REAL',
        'codigo_sunat' => $codigo,
        'mensaje_sunat' => $mensaje,
        'notas_sunat' => $notes,
        'hash_cpe' => $loaded['facturacion']['hash_cpe'] ?? null,
        'xml_contenido' => $loaded['facturacion']['xml_contenido'] ?? null,
        'cdr_zip_base64' => !empty($data['cdrZip']) ? (string) $data['cdrZip'] : ($loaded['facturacion']['cdr_zip_base64'] ?? null),
        'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        'respuesta_json' => $http['body'],
        'enviado_en' => $loaded['facturacion']['enviado_en'] ?? date('Y-m-d H:i:s'),
    ]);

    return ['ok' => $accepted, 'estado' => $estado, 'codigo' => $codigo, 'mensaje' => $mensaje];
}

function facturacionObtenerPdf(mysqli $conexion, int $saleId): array
{
    $cfg = facturacionGetConfig($conexion);
    if ($cfg['api_token'] === '') {
        return ['ok' => false, 'error' => 'Para descargar el PDF oficial de APIsPERU configura tu token en Administración -> Facturación SUNAT. Mientras tanto puedes usar "Imprimir / PDF" local.'];
    }
    $loaded = facturacionLoadSale($conexion, $saleId);
    if (!$loaded) {
        return ['ok' => false, 'error' => 'Comprobante no encontrado.'];
    }
    $payload = facturacionBuildPayload($loaded['sale'], $loaded['details'], $cfg);
    $http = facturacionHttpRequest('POST', $cfg['api_url'] . '/invoice/pdf', $cfg['api_token'], $payload, 'application/pdf');
    if ($http['error'] !== '' || !$http['ok']) {
        $errData = json_decode($http['body'], true);
        $msg = is_array($errData) ? ($errData['message'] ?? $errData['error'] ?? 'No se pudo generar el PDF en APIsPERU.') : ($http['error'] ?: 'Error HTTP ' . $http['http_code']);
        return ['ok' => false, 'error' => is_string($msg) ? $msg : json_encode($msg, JSON_UNESCAPED_UNICODE)];
    }
    $filename = $cfg['empresa_ruc'] . '-' . $payload['tipoDoc'] . '-' . $payload['serie'] . '-' . $payload['correlativo'] . '.pdf';
    return ['ok' => true, 'content' => $http['body'], 'filename' => $filename];
}

function facturacionObtenerXml(mysqli $conexion, int $saleId): array
{
    $cfg = facturacionGetConfig($conexion);
    $loaded = facturacionLoadSale($conexion, $saleId);
    if (!$loaded) {
        return ['ok' => false, 'error' => 'Comprobante no encontrado.'];
    }
    $payload = facturacionBuildPayload($loaded['sale'], $loaded['details'], $cfg);
    $filename = $cfg['empresa_ruc'] . '-' . $payload['tipoDoc'] . '-' . $payload['serie'] . '-' . $payload['correlativo'] . '.xml';

    if (!empty($loaded['facturacion']['xml_contenido'])) {
        return ['ok' => true, 'content' => (string) $loaded['facturacion']['xml_contenido'], 'filename' => $filename];
    }

    if ($cfg['api_token'] === '') {
        $hashDemo = substr(base64_encode(hash('sha256', $payload['company']['ruc'] . '|' . $payload['tipoDoc'] . '|' . $payload['serie'] . '|' . $payload['correlativo'], true)), 0, 28);
        return ['ok' => true, 'content' => facturacionBuildDemoXml($payload, $hashDemo), 'filename' => $filename];
    }

    $http = facturacionHttpRequest('POST', $cfg['api_url'] . '/invoice/xml', $cfg['api_token'], $payload, 'application/xml');
    if ($http['error'] !== '' || !$http['ok']) {
        return ['ok' => false, 'error' => $http['error'] ?: 'No se pudo generar el XML en APIsPERU (HTTP ' . $http['http_code'] . ').'];
    }
    return ['ok' => true, 'content' => $http['body'], 'filename' => $filename];
}

function facturacionBadgeMeta(?string $estado, ?string $modo = null): array
{
    $estado = strtoupper((string) $estado);
    switch ($estado) {
        case 'ACEPTADO':
            return ['label' => 'Aceptado SUNAT', 'class' => 'bg-success-subtle text-success border border-success-subtle'];
        case 'DEMO':
            return ['label' => 'Emitido (Demo)', 'class' => 'bg-info-subtle text-info-emphasis border border-info-subtle'];
        case 'RECHAZADO':
            return ['label' => 'Rechazado SUNAT', 'class' => 'bg-danger-subtle text-danger border border-danger-subtle'];
        case 'ERROR':
            return ['label' => 'Error envío', 'class' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'];
        default:
            return ['label' => 'Sin enviar', 'class' => 'bg-light text-muted border'];
    }
}
