<?php
require __DIR__ . '/includes/session.php';
requireLogin();
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/includes/api_config.php';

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
    if ($query && $query->execute([$id, $cashierId, $cashierId])) {
        $sale = $query->get_result()->fetch_assoc();
    }
    if ($sale) {
        $query = $conexion->prepare('SELECT d.cantidad, d.precio_unitario, d.subtotal, p.nombre
            FROM venta_detalle d JOIN producto p ON p.id_producto = d.PRODUCTO_id_producto
            WHERE d.VENTA_id_venta = ? ORDER BY d.id_detalle');
        $paymentQuery = $conexion->prepare('SELECT * FROM pago WHERE VENTA_id_venta = ? ORDER BY id_pago');
        $detailsResult = $query && $query->execute([$id]) ? $query->get_result() : false;
        $paymentResult = $paymentQuery && $paymentQuery->execute([$id]) ? $paymentQuery->get_result() : false;
        if ($detailsResult && $paymentResult) {
            $details = $detailsResult->fetch_all(MYSQLI_ASSOC);
            $payments = $paymentResult->fetch_all(MYSQLI_ASSOC);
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

$tipo = $sale['tipo_comprobante'] ?? 'TICKET';
$esFactura = $tipo === 'FACTURA';
$esBoleta  = $tipo === 'BOLETA';
$esA4      = ($esFactura || $esBoleta) && (($_GET['formato'] ?? 'a4') !== 'ticket');
$formaPago = $payments ? implode(', ', array_unique(array_column($payments, 'metodo_pago'))) : 'CONTADO';
$gravada   = $sale && (float) $sale['igv'] > 0 ? (float) $sale['subtotal'] : 0.00;
$exonerada = $sale && (float) $sale['igv'] == 0 ? (float) $sale['total'] : 0.00;
$hashDoc   = $sale ? substr(base64_encode(hash('sha256', $sale['numero_comprobante'] . '|' . $sale['total'], true)), 0, 28) : '';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($sale['numero_comprobante'] ?? 'Comprobante') ?> | <?= e(EMPRESA_RAZON) ?></title>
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
        @media print {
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
        <?php if ($sale && ($esFactura || $esBoleta)): ?>
            <a class="btn btn-outline-secondary" href="ticket.php?id=<?= (int) $sale['id_venta'] ?>&formato=<?= $esA4 ? 'ticket' : 'a4' ?>">
                <?= $esA4 ? 'Ver formato ticket' : 'Ver formato A4' ?>
            </a>
        <?php endif; ?>
        <?php if ($error === ''): ?>
            <button class="btn btn-brand-primary" type="button" onclick="window.print()">Imprimir / PDF</button>
        <?php endif; ?>
    </nav>

    <?php if ($error !== ''): ?>
        <p class="alert alert-warning" role="alert"><?= e($error) ?></p>
    <?php elseif ($esA4): ?>
        <main class="doc-a4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <img src="assets/img/logo-a-la-vuelta.png" alt="Logo" style="max-height: 58px;" class="mb-2">
                    <h1 class="h5 fw-bold mb-1"><?= e(EMPRESA_RAZON) ?></h1>
                    <div><?= e(EMPRESA_DIRECCION) ?></div>
                    <div>Telf: <?= e(EMPRESA_TELEFONO) ?> · Email: <?= e(EMPRESA_EMAIL) ?></div>
                </div>
                <div class="doc-ruc-box">
                    <div class="fw-bold">R.U.C. <?= e(EMPRESA_RUC) ?></div>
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
                    <div class="col-md-5"><strong>Forma de Pago:</strong> <?= e($formaPago) ?> · <strong>Moneda:</strong> Soles</div>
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
                    <div class="p-2 border rounded bg-light small mb-2">
                        <strong>"BIENES TRANSFERIDOS EN LA AMAZONÍA PARA SER CONSUMIDOS EN LA MISMA"</strong>
                    </div>
                    <div class="small text-muted">
                        <div><strong>VENDEDOR:</strong> <?= e($sale['cajero']) ?></div>
                        <div><strong>HASH:</strong> <?= e($hashDoc) ?></div>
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
                Representación Impresa de <?= $esFactura ? 'Factura Electrónica' : 'Boleta de Venta Electrónica' ?>.<br>
                ¡Gracias por su preferencia! Vuelva pronto.
            </footer>
        </main>
    <?php else: ?>
        <main class="receipt-sheet">
            <header class="text-center mb-3">
                <img src="assets/img/logo-a-la-vuelta.png" width="2172" height="724" alt="" class="receipt-logo">
                <h1 class="h5 fw-bold mt-2 mb-1">Minimarket A la Vuelta</h1>
                <div><?= e(ucfirst(strtolower($sale['tipo_comprobante']))) ?></div>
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
                <div class="d-flex justify-content-between"><span>Subtotal</span><span>S/ <?= number_format($sale['subtotal'], 2) ?></span></div>
                <div class="d-flex justify-content-between"><span><?= (float) $sale['igv'] > 0 ? 'IGV incluido' : 'IGV no cobrado' ?></span><span>S/ <?= number_format($sale['igv'], 2) ?></span></div>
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
            <p class="text-center border-top pt-2 mt-3 mb-0">Gracias por tu compra</p>
        </main>
    <?php endif; ?>
</body>
</html>
