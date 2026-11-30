<?php
require __DIR__ . '/includes/session.php';
requireLogin();
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/includes/api_config.php';
require_once __DIR__ . '/includes/facturacion_apisperu.php';

function montoALetrasSoles(float $monto): string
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
    return "{$txt} CON {$centavos}/100 SOLES";
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$sale = null;
$details = [];
$payments = [];
$facturacion = null;
$facConfig = null;
$error = '';
if ($db_error) {
    http_response_code(503);
    $error = 'La base de datos no está disponible.';
} elseif ($id) {
    $cashierId = isAdmin() ? null : (int) $_SESSION['id_usuario'];
    $query = $conexion->prepare('SELECT v.*, c.nombre AS cliente, c.tipo_doc, c.numero_doc, c.direccion AS cliente_dir, u.nombre AS cajero
        FROM venta v JOIN cliente c ON c.id_cliente = v.CLIENTE_id_cliente
        JOIN usuario u ON u.id_usuario = v.USUARIO_id_usuario WHERE v.id_venta = ?
        AND (? IS NULL OR v.USUARIO_id_usuario = ?)');
    if ($query && stmtExecute($query, [$id, $cashierId, $cashierId])) {
        $sale = $query->get_result()->fetch_assoc();
    }
    if ($sale) {
        $query = $conexion->prepare('SELECT d.cantidad, d.precio_unitario, d.subtotal, p.nombre
            FROM venta_detalle d JOIN producto p ON p.id_producto = d.PRODUCTO_id_producto
            WHERE d.VENTA_id_venta = ? ORDER BY d.id_detalle');
        $paymentQuery = $conexion->prepare('SELECT * FROM pago WHERE VENTA_id_venta = ? ORDER BY id_pago');
        $detailsResult = $query && stmtExecute($query, [$id]) ? $query->get_result() : false;
        $paymentResult = $paymentQuery && stmtExecute($paymentQuery, [$id]) ? $paymentQuery->get_result() : false;
        if ($detailsResult && $paymentResult) {
            $details = $detailsResult->fetch_all(MYSQLI_ASSOC);
            $payments = $paymentResult->fetch_all(MYSQLI_ASSOC);
            if (in_array($sale['tipo_comprobante'], ['FACTURA', 'BOLETA'], true)) {
                facturacionEnsure($conexion);
                $facConfig = facturacionGetConfig($conexion);
                $facQ = $conexion->prepare('SELECT * FROM facturacion_electronica WHERE VENTA_id_venta = ?');
                if ($facQ && stmtExecute($facQ, [$id])) {
                    $facturacion = $facQ->get_result()->fetch_assoc() ?: null;
                }
            }
        } else {
            http_response_code(503);
            $error = 'No se pudo cargar el detalle del comprobante.';
        }
    }
}
if (!$sale && $error === '') {
    http_response_code(404);
    $error = 'No se encontró ese comprobante.';
}

$tipo      = $sale['tipo_comprobante'] ?? 'TICKET';
$esFactura = $tipo === 'FACTURA';
$esBoleta  = $tipo === 'BOLETA';
$esCpe     = $esFactura || $esBoleta;
$esA4      = $esCpe && (($_GET['formato'] ?? 'a4') !== 'ticket');
$formaPago = $payments ? implode(', ', array_unique(array_column($payments, 'metodo_pago'))) : 'CONTADO';
$gravada   = $sale && (float) $sale['igv'] > 0 ? (float) $sale['subtotal'] : 0.00;
$exonerada = $sale && (float) $sale['igv'] == 0 ? (float) $sale['total'] : 0.00;
$hashDoc   = !empty($facturacion['hash_cpe'])
    ? (string) $facturacion['hash_cpe']
    : ($sale ? substr(base64_encode(hash('sha256', $sale['numero_comprobante'] . '|' . $sale['total'], true)), 0, 28) : '');
$facBadge  = $esCpe ? facturacionBadgeMeta($facturacion['estado_sunat'] ?? null, $facturacion['modo'] ?? null) : null;

// Datos del emisor y cadena oficial QR SUNAT (R.S. N° 309-2018/SUNAT y 193-2020/SUNAT)
$rucEmisor   = $facConfig['empresa_ruc'] ?? EMPRESA_RUC;
$razonEmisor = $facConfig['empresa_razon'] ?? EMPRESA_RAZON;
$dirEmisor   = $facConfig['empresa_direccion'] ?? EMPRESA_DIRECCION;
$qrSunatText = '';
if ($sale && $esCpe) {
    $tipoSunat = $esFactura ? '01' : '03';
    $serieDoc  = (string) ($sale['serie'] ?? ($esFactura ? 'F001' : 'B001'));
    $corrDoc   = str_pad((string) ($sale['correlativo'] ?? $sale['id_venta']), 8, '0', STR_PAD_LEFT);
    $fechaQr   = date('Y-m-d', strtotime($sale['fecha_hora']));
    $cTipoDoc  = strtoupper((string) ($sale['tipo_doc'] ?? ''));
    $cNumDoc   = preg_replace('/\D+/', '', (string) ($sale['numero_doc'] ?? '')) ?: '00000000';
    $cSunatTip = $esFactura ? '6' : ($cTipoDoc === 'RUC' ? '6' : ($cTipoDoc === 'DNI' ? '1' : '0'));
    $qrSunatText = implode('|', [
        $rucEmisor,
        $tipoSunat,
        $serieDoc,
        $corrDoc,
        number_format((float) $sale['igv'], 2, '.', ''),
        number_format((float) $sale['total'], 2, '.', ''),
        $fechaQr,
        $cSunatTip,
        $cNumDoc,
        $hashDoc,
        '',
    ]);
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($sale['numero_comprobante'] ?? 'Comprobante') ?> | <?= e($razonEmisor) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
    <link rel="stylesheet" href="assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/a-la-vuelta.css">
    <style>
        .doc-a4 { max-width: 820px; margin: 16px auto; background: #fff; border: 1px solid #cfd4da; padding: 28px; color: #1f2937; font-size: 13px; border-radius: 6px; box-shadow: 0 4px 18px rgba(0,0,0,.06); }
        .doc-ruc-box { border: 2px solid #111827; border-radius: 6px; text-align: center; padding: 10px 14px; min-width: 250px; }
        .doc-ruc-title { background: #111827; color: #fff; font-weight: 700; padding: 6px 8px; margin: 6px -14px; font-size: 13px; letter-spacing: .3px; }
        .doc-box { border: 1px solid #9ca3af; border-radius: 4px; padding: 10px 14px; margin-bottom: 14px; }
        .doc-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .doc-table th { background: #1f2937; color: #fff; padding: 7px 8px; font-size: 12px; border: 1px solid #1f2937; }
        .doc-table td { padding: 7px 8px; border: 1px solid #d1d5db; }
        .doc-totals td { padding: 5px 8px; border: 1px solid #d1d5db; }
        .sunat-qr-box { display: inline-flex; flex-direction: column; align-items: center; padding: 6px; border: 1px solid #d1d5db; border-radius: 6px; background: #fff; }
        @media print {
            @page { margin: 10mm; }
            .receipt-actions { display: none !important; }
            body.receipt-page { background: #fff !important; padding: 0 !important; }
            .doc-a4 { border: none; box-shadow: none; margin: 0; padding: 0; max-width: 100%; }
        }
    </style>
</head>
<body class="receipt-page">
    <nav class="receipt-actions" aria-label="Acciones del comprobante">
        <a class="btn btn-light border" href="historial.php"><?= isAdmin() ? 'Historial' : 'Mis ventas' ?></a>
        <a class="btn btn-light border" href="ventas.php">Nueva venta</a>
        <?php if ($sale && $esCpe): ?>
            <a class="btn btn-outline-secondary" href="ticket.php?id=<?= (int) $sale['id_venta'] ?>&formato=<?= $esA4 ? 'ticket' : 'a4' ?>">
                <?= $esA4 ? 'Ver formato ticket' : 'Ver formato A4' ?>
            </a>
            <button class="btn btn-primary" type="button" id="btnEnviarSunatTicket" onclick="enviarComprobanteSunat(<?= (int) $sale['id_venta'] ?>)">
                <?= ($facturacion['estado_sunat'] ?? '') === 'ACEPTADO' ? 'Reenviar SUNAT' : 'Enviar a SUNAT' ?>
            </button>
            <a class="btn btn-outline-danger" href="api_facturacion.php?accion=pdf&id=<?= (int) $sale['id_venta'] ?>" target="_blank" rel="noopener">PDF APIsPERU</a>
            <a class="btn btn-outline-dark" href="api_facturacion.php?accion=xml&id=<?= (int) $sale['id_venta'] ?>">XML</a>
            <?php if (!empty($facturacion['cdr_zip_base64'])): ?>
                <a class="btn btn-outline-success" href="api_facturacion.php?accion=cdr&id=<?= (int) $sale['id_venta'] ?>">CDR (.zip)</a>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($error === ''): ?>
            <button class="btn btn-brand-primary" type="button" onclick="window.print()">Imprimir / PDF</button>
        <?php endif; ?>
    </nav>

    <?php if ($sale && $esCpe && $facBadge): ?>
        <div class="receipt-actions py-2 px-3 mb-2 bg-white border rounded small d-flex flex-wrap justify-content-between align-items-center gap-2" style="max-width: 820px; margin: 0 auto;">
            <div>
                <strong>APIsPERU SUNAT:</strong>
                <span class="badge <?= e($facBadge['class']) ?> ms-1"><?= e($facBadge['label']) ?></span>
                <?php if (!empty($facturacion['mensaje_sunat'])): ?>
                    <span class="text-muted ms-2"><?= e($facturacion['mensaje_sunat']) ?></span>
                <?php endif; ?>
            </div>
            <?php if (isAdmin()): ?>
                <a href="facturacion.php" class="text-decoration-none fw-semibold">Panel Facturación →</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <p class="alert alert-warning" role="alert"><?= e($error) ?></p>
    <?php elseif ($esA4): ?>
        <main class="doc-a4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <img src="assets/img/logo-a-la-vuelta.png" alt="Logo" style="max-height: 58px;" class="mb-2">
                    <h1 class="h5 fw-bold mb-1"><?= e($razonEmisor) ?></h1>
                    <div><?= e($dirEmisor) ?></div>
                    <div>Telf: <?= e(EMPRESA_TELEFONO) ?> · Email: <?= e(EMPRESA_EMAIL) ?></div>
                </div>
                <div class="doc-ruc-box">
                    <div class="fw-bold">R.U.C. <?= e($rucEmisor) ?></div>
                    <div class="doc-ruc-title"><?= $esFactura ? 'FACTURA ELECTRÓNICA' : 'BOLETA DE VENTA ELECTRÓNICA' ?></div>
                    <div class="fw-bold fs-6">N° <?= e($sale['numero_comprobante']) ?></div>
                    <?php if ($sale['estado'] !== 'Completada'): ?>
                        <div class="badge bg-danger mt-1"><?= e($sale['estado']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="doc-box">
                <div class="row g-2">
                    <div class="col-md-7"><strong><?= $esFactura ? 'Cliente:' : 'Nombre:' ?></strong> <?= e($sale['cliente']) ?></div>
                    <div class="col-md-5"><strong>Fecha Emisión:</strong> <?= e(date('d/m/Y h:i:s A', strtotime($sale['fecha_hora']))) ?></div>
                    <div class="col-md-7"><strong><?= $esFactura ? 'RUC:' : 'D.N.I.:' ?></strong> <?= e($sale['numero_doc'] ?: '-') ?></div>
                    <div class="col-md-5"><strong>Forma de Pago:</strong> <?= e($formaPago) ?> · <strong>Moneda:</strong> Soles (PEN)</div>
                    <div class="col-12"><strong>Dirección:</strong> <?= e($sale['cliente_dir'] ?: '-') ?></div>
                </div>
            </div>

            <table class="doc-table">
                <thead>
                    <tr>
                        <th style="width: 8%" class="text-center">CANT.</th>
                        <th style="width: 12%" class="text-center">UNIDAD</th>
                        <th>DESCRIPCIÓN</th>
                        <th style="width: 14%" class="text-center">AFECT. IGV</th>
                        <th style="width: 14%" class="text-end">P. UNIT.</th>
                        <th style="width: 14%" class="text-end">IMPORTE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($details as $detail): ?>
                        <tr>
                            <td class="text-center"><?= (int) $detail['cantidad'] ?></td>
                            <td class="text-center">UNIDAD</td>
                            <td><?= e($detail['nombre']) ?></td>
                            <td class="text-center"><?= (float) $sale['igv'] > 0 ? 'Gravado' : 'Exonerado' ?></td>
                            <td class="text-end text-nowrap">S/ <?= number_format($detail['precio_unitario'], 2) ?></td>
                            <td class="text-end text-nowrap">S/ <?= number_format($detail['subtotal'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="fw-semibold mb-3">SON: <?= e(montoALetrasSoles((float) $sale['total'])) ?></div>

            <div class="row g-3 align-items-start">
                <div class="col-md-7">
                    <?php if ((float) $sale['igv'] == 0): ?>
                        <div class="p-2 border rounded bg-light small mb-2">
                            <strong>"BIENES TRANSFERIDOS EN LA AMAZONÍA PARA SER CONSUMIDOS EN LA MISMA"</strong>
                        </div>
                    <?php endif; ?>
                    <div class="d-flex align-items-center gap-3">
                        <div class="sunat-qr-box" id="sunatQrBox" title="Código QR SUNAT"></div>
                        <div class="small text-muted">
                            <div><strong>VENDEDOR:</strong> <?= e($sale['cajero']) ?></div>
                            <div><strong>HASH / VALOR RESUMEN:</strong><br><span class="font-monospace"><?= e($hashDoc) ?></span></div>
                            <div class="mt-1"><strong>ESTADO:</strong> <?= e($facBadge['label'] ?? 'Registrado') ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-5">
                    <table class="w-100 doc-totals">
                        <tr><td>OP. GRAVADA (S/)</td><td class="text-end"><?= number_format($gravada, 2) ?></td></tr>
                        <tr><td>OP. INAFECTA (S/)</td><td class="text-end">0.00</td></tr>
                        <tr><td>OP. EXONERADA (S/)</td><td class="text-end"><?= number_format($exonerada, 2) ?></td></tr>
                        <tr><td>TOTAL IGV (18.00%)</td><td class="text-end"><?= number_format((float) $sale['igv'], 2) ?></td></tr>
                        <tr class="table-dark fw-bold"><td>IMPORTE TOTAL (S/)</td><td class="text-end">S/ <?= number_format((float) $sale['total'], 2) ?></td></tr>
                    </table>
                </div>
            </div>

            <footer class="text-center small text-muted border-top mt-4 pt-2">
                Representación Impresa de la <?= $esFactura ? 'Factura Electrónica' : 'Boleta de Venta Electrónica' ?>.<br>
                Autorizado mediante Resolución de Superintendencia N° 193-2020/SUNAT · Consulte su comprobante en <strong>www.sunat.gob.pe</strong>
            </footer>
        </main>
    <?php else: ?>
        <main class="receipt-sheet">
            <header class="text-center mb-3">
                <img src="assets/img/logo-a-la-vuelta.png" width="2172" height="724" alt="" class="receipt-logo">
                <h1 class="h5 fw-bold mt-2 mb-1"><?= e($esCpe ? $razonEmisor : 'Minimarket A la Vuelta') ?></h1>
                <?php if ($esCpe): ?>
                    <div class="small">RUC: <?= e($rucEmisor) ?></div>
                    <div class="small"><?= e($dirEmisor) ?></div>
                    <div class="fw-bold mt-1"><?= $esFactura ? 'FACTURA ELECTRÓNICA' : 'BOLETA DE VENTA ELECTRÓNICA' ?></div>
                <?php else: ?>
                    <div><?= e(ucfirst(strtolower($sale['tipo_comprobante']))) ?></div>
                <?php endif; ?>
                <div class="fw-bold mt-1"><?= e($sale['numero_comprobante']) ?></div>
                <?php if ($sale['estado'] !== 'Completada'): ?><div class="fw-bold"><?= e($sale['estado']) ?></div><?php endif; ?>
            </header>
            <div class="border-top pt-2 mb-2">
                <div>Fecha: <?= e(date('d/m/Y H:i', strtotime($sale['fecha_hora']))) ?></div>
                <div>Cajero: <?= e($sale['cajero']) ?></div>
                <div>Cliente: <?= e($sale['cliente']) ?></div>
                <?php if (in_array($sale['tipo_doc'], ['DNI', 'RUC'], true) && $sale['numero_doc']): ?>
                    <div><?= e($sale['tipo_doc']) ?>: <?= e($sale['numero_doc']) ?></div>
                <?php endif; ?>
            </div>
            <table class="receipt-table w-100 mb-2">
                <thead><tr><th scope="col">Cant.</th><th scope="col">Producto</th><th scope="col" class="text-end">Importe</th></tr></thead>
                <tbody>
                    <?php foreach ($details as $detail): ?>
                        <tr>
                            <td><?= (int) $detail['cantidad'] ?></td>
                            <td><?= e($detail['nombre']) ?></td>
                            <td class="text-end text-nowrap">S/ <?= number_format($detail['subtotal'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="border-top pt-2">
                <?php if ($esCpe): ?>
                    <div class="d-flex justify-content-between"><span>Op. Gravada</span><span>S/ <?= number_format($gravada, 2) ?></span></div>
                    <div class="d-flex justify-content-between"><span>Op. Exonerada</span><span>S/ <?= number_format($exonerada, 2) ?></span></div>
                    <div class="d-flex justify-content-between"><span>IGV (18%)</span><span>S/ <?= number_format((float) $sale['igv'], 2) ?></span></div>
                <?php else: ?>
                    <div class="d-flex justify-content-between"><span>Subtotal</span><span>S/ <?= number_format($sale['subtotal'], 2) ?></span></div>
                    <div class="d-flex justify-content-between"><span><?= (float) $sale['igv'] > 0 ? 'IGV incluido' : 'IGV no cobrado' ?></span><span>S/ <?= number_format($sale['igv'], 2) ?></span></div>
                <?php endif; ?>
                <div class="d-flex justify-content-between fw-bold fs-6"><span>Total</span><span>S/ <?= number_format($sale['total'], 2) ?></span></div>
            </div>
            <div class="border-top pt-2 mt-2">
                <?php foreach ($payments as $payment): ?>
                    <div class="d-flex justify-content-between"><span><?= e($payment['metodo_pago']) ?></span><span>S/ <?= number_format($payment['monto'], 2) ?></span></div>
                    <?php if (isset($payment['monto_recibido'])): ?>
                        <div class="d-flex justify-content-between"><span>Recibido</span><span>S/ <?= number_format($payment['monto_recibido'], 2) ?></span></div>
                        <div class="d-flex justify-content-between"><span>Vuelto</span><span>S/ <?= number_format($payment['monto_recibido'] - $payment['monto'], 2) ?></span></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <?php if ($esCpe): ?>
                <div class="border-top pt-2 mt-2 text-center small">
                    <div class="fw-semibold mb-1">SON: <?= e(montoALetrasSoles((float) $sale['total'])) ?></div>
                    <?php if ((float) $sale['igv'] == 0): ?>
                        <div class="mb-2">BIENES TRANSFERIDOS EN LA AMAZONÍA PARA SER CONSUMIDOS EN LA MISMA</div>
                    <?php endif; ?>
                    <div class="sunat-qr-box mx-auto mb-1" id="sunatQrBox" title="Código QR SUNAT"></div>
                    <div class="font-monospace" style="font-size: 10px;">Hash: <?= e($hashDoc) ?></div>
                    <div class="mt-1" style="font-size: 11px;">Representación Impresa de <?= $esFactura ? 'Factura Electrónica' : 'Boleta de Venta Electrónica' ?>.<br>Consulte en www.sunat.gob.pe</div>
                </div>
            <?php else: ?>
                <p class="text-center border-top pt-2 mt-3 mb-0">Gracias por tu compra</p>
            <?php endif; ?>
        </main>
    <?php endif; ?>

    <?php if ($sale && $esCpe): ?>
    <script>
    // Generador QR SUNAT autocontenido (ISO/IEC 18004 Byte Mode ECC-L, offline)
    function makeSunatQrSvg(text, sizePx) {
        const bytes = Array.from(new TextEncoder().encode(text));
        const VERS = [
            [1, 19, 7, 1, []],
            [2, 34, 10, 1, [6, 18]],
            [3, 55, 15, 1, [6, 22]],
            [4, 80, 20, 1, [6, 26]],
            [5, 108, 26, 1, [6, 30]],
            [6, 136, 18, 2, [6, 34]]
        ];
        const cfg = VERS.find(v => bytes.length + 2 <= v[1]) || VERS[VERS.length - 1];
        const [ver, totalData, eccPerBlk, numBlks, alignPos] = cfg;
        const size = ver * 4 + 17;

        const bits = [];
        const pushBits = (val, len) => { for (let i = len - 1; i >= 0; i--) bits.push((val >>> i) & 1); };
        pushBits(0b0100, 4);
        pushBits(bytes.length, 8);
        bytes.forEach(b => pushBits(b, 8));
        const maxBits = totalData * 8;
        pushBits(0, Math.min(4, maxBits - bits.length));
        while (bits.length % 8 !== 0) bits.push(0);
        let pad = 0;
        while (bits.length < maxBits) pushBits((pad++ & 1) ? 0x11 : 0xEC, 8);

        const dataCw = [];
        for (let i = 0; i < totalData; i++) {
            let b = 0;
            for (let j = 0; j < 8; j++) b = (b << 1) | bits[i * 8 + j];
            dataCw.push(b);
        }

        const EXP = new Uint8Array(512), LOG = new Uint8Array(256);
        let x = 1;
        for (let i = 0; i < 255; i++) { EXP[i] = x; LOG[x] = i; x <<= 1; if (x & 0x100) x ^= 0x11D; }
        for (let i = 255; i < 512; i++) EXP[i] = EXP[i - 255];
        const gfMul = (a, b) => (a === 0 || b === 0) ? 0 : EXP[LOG[a] + LOG[b]];
        let gen = [1];
        for (let i = 0; i < eccPerBlk; i++) {
            const next = new Array(gen.length + 1).fill(0);
            const root = EXP[i];
            for (let j = 0; j < gen.length; j++) { next[j] ^= gen[j]; next[j + 1] ^= gfMul(gen[j], root); }
            gen = next;
        }
        const rsEncode = (msg) => {
            const res = msg.concat(new Array(eccPerBlk).fill(0));
            for (let i = 0; i < msg.length; i++) {
                const coef = res[i];
                if (coef !== 0) for (let j = 0; j < gen.length; j++) res[i + j] ^= gfMul(gen[j], coef);
            }
            return res.slice(msg.length);
        };

        const shortBlks = numBlks - (totalData % numBlks);
        const shortLen = Math.floor(totalData / numBlks);
        const blocks = [], eccBlocks = [];
        let offset = 0;
        for (let b = 0; b < numBlks; b++) {
            const len = shortLen + (b >= shortBlks ? 1 : 0);
            const blk = dataCw.slice(offset, offset + len);
            offset += len;
            blocks.push(blk);
            eccBlocks.push(rsEncode(blk));
        }
        const finalCw = [];
        const maxBlkLen = shortLen + (totalData % numBlks ? 1 : 0);
        for (let i = 0; i < maxBlkLen; i++) blocks.forEach(b => { if (i < b.length) finalCw.push(b[i]); });
        for (let i = 0; i < eccPerBlk; i++) eccBlocks.forEach(e => finalCw.push(e[i]));

        const mod = Array.from({ length: size }, () => new Int8Array(size).fill(-1));
        const isFunc = Array.from({ length: size }, () => new Uint8Array(size));
        const setF = (r, c, v) => { if (r >= 0 && r < size && c >= 0 && c < size) { mod[r][c] = v ? 1 : 0; isFunc[r][c] = 1; } };
        const drawFinder = (r, c) => {
            for (let dr = -1; dr <= 7; dr++) for (let dc = -1; dc <= 7; dc++) {
                const dist = Math.max(Math.abs(dr - 3), Math.abs(dc - 3));
                setF(r + dr, c + dc, dist !== 2 && dist !== 4);
            }
        };
        drawFinder(0, 0); drawFinder(0, size - 7); drawFinder(size - 7, 0);
        for (let i = 8; i < size - 8; i++) { setF(6, i, i % 2 === 0); setF(i, 6, i % 2 === 0); }
        for (const r of alignPos) for (const c of alignPos) {
            if ((r === 6 && (c === 6 || c === size - 7)) || (c === 6 && r === size - 7)) continue;
            for (let dr = -2; dr <= 2; dr++) for (let dc = -2; dc <= 2; dc++) setF(r + dr, c + dc, Math.max(Math.abs(dr), Math.abs(dc)) !== 1);
        }
        setF(size - 8, 8, 1);
        for (let i = 0; i <= 8; i++) { if (i !== 6) { setF(8, i, 0); setF(i, 8, 0); } }
        for (let i = 0; i < 8; i++) { setF(8, size - 1 - i, 0); setF(size - 1 - i, 8, 0); }

        const allBits = [];
        finalCw.forEach(cw => { for (let i = 7; i >= 0; i--) allBits.push((cw >>> i) & 1); });
        let bi = 0, up = true;
        for (let col = size - 1; col >= 1; col -= 2) {
            if (col === 6) col--;
            for (let i = 0; i < size; i++) {
                const r = up ? size - 1 - i : i;
                for (let dc = 0; dc < 2; dc++) {
                    const c = col - dc;
                    if (!isFunc[r][c]) {
                        const bit = bi < allBits.length ? allBits[bi++] : 0;
                        mod[r][c] = bit ^ (((r + c) % 2 === 0) ? 1 : 0);
                    }
                }
            }
            up = !up;
        }

        const fmt = 0x77C4;
        for (let i = 0; i < 6; i++) { const b = (fmt >>> i) & 1; setF(i, 8, b); setF(8, size - 1 - i, b); }
        setF(7, 8, (fmt >>> 6) & 1); setF(8, size - 7, (fmt >>> 6) & 1);
        setF(8, 8, (fmt >>> 7) & 1); setF(8, size - 8, (fmt >>> 7) & 1);
        setF(8, 7, (fmt >>> 8) & 1); setF(size - 7, 8, (fmt >>> 8) & 1);
        for (let i = 9; i < 15; i++) { const b = (fmt >>> i) & 1; setF(8, 14 - i, b); setF(size - 15 + i, 8, b); }

        let paths = '';
        for (let r = 0; r < size; r++) {
            for (let c = 0; c < size; c++) {
                if (mod[r][c] === 1) paths += `M${c + 2},${r + 2}h1v1h-1z`;
            }
        }
        const vb = size + 4;
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${vb} ${vb}" width="${sizePx}" height="${sizePx}" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path d="${paths}" fill="#000"/></svg>`;
    }

    const qrContainer = document.getElementById('sunatQrBox');
    const qrText = <?= json_encode($qrSunatText, JSON_UNESCAPED_UNICODE) ?>;
    if (qrContainer && qrText) {
        qrContainer.innerHTML = makeSunatQrSvg(qrText, <?= $esA4 ? 104 : 112 ?>);
    }

    async function enviarComprobanteSunat(idVenta) {
        const btn = document.getElementById('btnEnviarSunatTicket');
        if (!btn) return;
        const original = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Enviando...';
        try {
            const res = await fetch('api_facturacion.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': <?= json_encode(formToken()) ?> },
                body: JSON.stringify({ accion: 'enviar', id: idVenta })
            });
            const data = await res.json();
            alert((data.estado ? '[' + data.estado + '] ' : '') + (data.mensaje || data.error || 'Proceso finalizado.'));
            window.location.reload();
        } catch (e) {
            alert('No se pudo conectar con api_facturacion.php.');
            btn.disabled = false;
            btn.textContent = original;
        }
    }
    </script>
    <?php endif; ?>
</body>
</html>