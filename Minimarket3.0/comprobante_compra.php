<?php
require __DIR__ . '/includes/session.php';
requireAdmin();
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/includes/api_config.php';

function montoCompraALetras(float $monto): string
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
$compra = null;
$detalles = [];
$error = '';

if ($db_error) {
    http_response_code(503);
    $error = 'La base de datos no está disponible.';
} elseif ($id) {
    $stmt = $conexion->prepare('SELECT c.*, p.razon_social AS proveedor, p.ruc AS proveedor_ruc,
        p.direccion AS proveedor_dir, p.telefono AS proveedor_tel, u.nombre AS usuario
        FROM compra c
        JOIN proveedor p ON p.id_proveedor = c.PROVEEDOR_id_proveedor
        JOIN usuario u ON u.id_usuario = c.USUARIO_id_usuario
        WHERE c.id_compra = ?');
    if ($stmt && $stmt->execute([$id])) {
        $compra = $stmt->get_result()->fetch_assoc();
    }
    if ($compra) {
        $qDet = $conexion->prepare('SELECT d.cantidad, d.precio_compra, d.subtotal, pr.nombre AS producto
            FROM compra_detalle d
            JOIN producto pr ON pr.id_producto = d.PRODUCTO_id_producto
            WHERE d.COMPRA_id_compra = ? ORDER BY d.id_detalle');
        if ($qDet && $qDet->execute([$id])) {
            $detalles = $qDet->get_result()->fetch_all(MYSQLI_ASSOC);
        }
    }
}

if (!$compra && $error === '') {
    http_response_code(404);
    $error = 'No se encontró ese comprobante de compra.';
}

$numeroCompleto = $compra ? ($compra['serie'] . '-' . $compra['numero_comprobante']) : '';
$titulos = [
    'FACTURA' => 'FACTURA DE COMPRA',
    'BOLETA'  => 'BOLETA DE COMPRA',
    'GUIA'    => 'GUÍA DE COMPRA',
];
$tituloDoc = $compra ? ($titulos[$compra['tipo_comprobante']] ?? 'COMPROBANTE DE COMPRA') : 'COMPROBANTE DE COMPRA';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($numeroCompleto ?: 'Compra') ?> | <?= e(EMPRESA_RAZON) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
    <link rel="stylesheet" href="assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/fontawesome.min.css">
    <link rel="stylesheet" href="assets/css/a-la-vuelta.css">
    <style>
        .doc-a4 { max-width: 820px; margin: 16px auto; background: #fff; border: 1px solid #cfd4da; padding: 28px; color: #1f2937; font-size: 13px; border-radius: 6px; box-shadow: 0 4px 18px rgba(0,0,0,.06); }
        .doc-ruc-box { border: 2px solid #111827; border-radius: 6px; text-align: center; padding: 10px 14px; min-width: 250px; }
        .doc-ruc-title { background: #111827; color: #fff; font-weight: 700; padding: 6px 8px; margin: 6px -14px; font-size: 13px; letter-spacing: .3px; }
        .doc-box { border: 1px solid #9ca3af; border-radius: 4px; padding: 10px 14px; margin-bottom: 14px; }
        .doc-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .doc-table th { background: #1f2937; color: #fff; padding: 7px 8px; font-size: 12px; border: 1px solid #1f2937; }
        .doc-table td { padding: 7px 8px; border: 1px solid #d1d5db; }
        .doc-totals td { padding: 6px 8px; border: 1px solid #d1d5db; }
        @media print {
            .receipt-actions { display: none !important; }
            body.receipt-page { background: #fff !important; padding: 0 !important; }
            .doc-a4 { border: none; box-shadow: none; margin: 0; padding: 0; max-width: 100%; }
        }
    </style>
</head>
<body class="receipt-page">
    <nav class="receipt-actions" aria-label="Acciones del comprobante de compra">
        <a class="btn btn-light border" href="compras.php"><i class="fa-solid fa-arrow-left me-1"></i> Volver a compras</a>
        <?php if ($error === ''): ?>
            <button class="btn btn-brand-primary" type="button" onclick="window.print()">
                <i class="fa-solid fa-print me-1"></i> Imprimir / Guardar PDF
            </button>
        <?php endif; ?>
    </nav>

    <?php if ($error !== ''): ?>
        <p class="alert alert-warning" role="alert"><?= e($error) ?></p>
    <?php else: ?>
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
                    <div class="doc-ruc-title"><?= e($tituloDoc) ?></div>
                    <div class="fw-bold fs-6">N° <?= e($numeroCompleto) ?></div>
                </div>
            </div>

            <div class="doc-box">
                <div class="row g-2">
                    <div class="col-md-7"><strong>Proveedor:</strong> <?= e($compra['proveedor']) ?></div>
                    <div class="col-md-5"><strong>Fecha Emisión:</strong> <?= e(date('d/m/Y', strtotime($compra['fecha_emision']))) ?></div>
                    <div class="col-md-7"><strong>RUC Proveedor:</strong> <?= e($compra['proveedor_ruc']) ?></div>
                    <div class="col-md-5"><strong>Registrado por:</strong> <?= e($compra['usuario']) ?></div>
                    <div class="col-md-7"><strong>Dirección:</strong> <?= e($compra['proveedor_dir'] ?: '-') ?></div>
                    <div class="col-md-5"><strong>Teléfono:</strong> <?= e($compra['proveedor_tel'] ?: '-') ?></div>
                </div>
            </div>

            <table class="doc-table">
                <thead>
                    <tr>
                        <th style="width: 10%" class="text-center">CANT.</th>
                        <th style="width: 12%" class="text-center">UNIDAD</th>
                        <th>PRODUCTO</th>
                        <th style="width: 16%" class="text-end">P. COMPRA</th>
                        <th style="width: 16%" class="text-end">SUBTOTAL</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($detalles as $det): ?>
                        <tr>
                            <td class="text-center"><?= (int) $det['cantidad'] ?></td>
                            <td class="text-center">UNIDAD</td>
                            <td><?= e($det['producto']) ?></td>
                            <td class="text-end text-nowrap">S/ <?= number_format((float) $det['precio_compra'], 2) ?></td>
                            <td class="text-end text-nowrap">S/ <?= number_format((float) $det['subtotal'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="fw-semibold mb-3">SON: <?= e(montoCompraALetras((float) $compra['total'])) ?></div>

            <div class="row g-3 align-items-start">
                <div class="col-md-7">
                    <?php if (!empty($compra['observaciones'])): ?>
                        <div class="p-2 border rounded bg-light small">
                            <strong>Observaciones:</strong> <?= e($compra['observaciones']) ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="col-md-5">
                    <table class="w-100 doc-totals">
                        <tr class="table-dark fw-bold">
                            <td>TOTAL COMPRA (S/)</td>
                            <td class="text-end">S/ <?= number_format((float) $compra['total'], 2) ?></td>
                        </tr>
                    </table>
                </div>
            </div>

            <footer class="text-center small text-muted border-top mt-4 pt-2">
                Constancia interna de ingreso de mercadería · <?= e(EMPRESA_RAZON) ?>
            </footer>
        </main>
    <?php endif; ?>
</body>
</html>