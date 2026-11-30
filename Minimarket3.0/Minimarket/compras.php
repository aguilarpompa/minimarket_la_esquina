<?php
require_once __DIR__ . '/includes/session.php';
requireAdmin();
require_once __DIR__ . '/includes/kardex.php';
require __DIR__ . '/includes/header.php';

$msg = '';
$msgType = '';
$ultimaCompraId = 0;
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$validPost = $isPost && validFormToken($_POST['csrf'] ?? null);

$seriesPorTipo = [
    'FACTURA' => 'F001',
    'BOLETA'  => 'B001',
    'GUIA'    => 'G001',
];

function obtenerSiguienteComprobanteCompra(mysqli $conexion, string $tipo, array $seriesPorTipo): array
{
    $serie = $seriesPorTipo[$tipo] ?? 'F001';
    $siguiente = 1;
    $stmt = @$conexion->prepare('SELECT MAX(CAST(numero_comprobante AS UNSIGNED)) AS max_num FROM compra WHERE tipo_comprobante = ? AND serie = ?');
    if ($stmt && stmtExecute($stmt, [$tipo, $serie])) {
        $row = $stmt->get_result()->fetch_assoc();
        $siguiente = ((int) ($row['max_num'] ?? 0)) + 1;
    }
    return [
        'serie' => $serie,
        'numero' => str_pad((string) $siguiente, 8, '0', STR_PAD_LEFT),
    ];
}

if ($isPost && !$validPost) {
    $msg = 'El formulario venció. Vuelve a intentar desde esta página.';
    $msgType = 'danger';
}

if ($validPost && ($_POST['action'] ?? '') === 'add') {
    $provId = (int) ($_POST['proveedor_id'] ?? 0);
    $tipo   = in_array($_POST['tipo_comprobante'] ?? '', ['FACTURA', 'BOLETA', 'GUIA'], true) ? $_POST['tipo_comprobante'] : 'FACTURA';
    $fecha  = kardexDate($_POST['fecha_emision'] ?? date('Y-m-d'));
    $obs    = trim((string) ($_POST['observaciones'] ?? ''));

    $prodIds = $_POST['producto_id'] ?? [];
    $cants   = $_POST['cantidad'] ?? [];
    $precios = $_POST['precio_compra'] ?? [];

    $items = [];
    $invalidItems = !is_array($prodIds) || !is_array($cants) || !is_array($precios);
    if (!$invalidItems) {
        for ($i = 0; $i < count($prodIds); $i++) {
            $pid = (int) ($prodIds[$i] ?? 0);
            $qty = filter_var($cants[$i] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999999]]);
            $priceValue = $precios[$i] ?? null;
            $prc = is_scalar($priceValue) && is_numeric($priceValue) ? (float) $priceValue : -1;
            if ($pid > 0 && $qty !== false && $qty !== null && is_finite($prc) && $prc >= 0 && $prc * $qty <= 9999999999.99) {
                $items[] = [
                    'producto_id' => $pid,
                    'cantidad' => $qty,
                    'precio' => round($prc, 2),
                    'subtotal' => round($qty * $prc, 2),
                ];
            } else {
                $invalidItems = true;
            }
        }
    }

    if ($provId > 0 && count($items) > 0 && !$invalidItems && $fecha !== null && strlen($obs) <= 255) {
        $total = 0.0;
        foreach ($items as $it) {
            $total += $it['subtotal'];
        }
        $total = round($total, 2);

        try {
            kardexEnsure($conexion);
            kardexBegin($conexion);
            // Serializar el correlativo de compras antes de bloquear los productos.
            kardexStatement($conexion, 'SELECT id FROM kardex_control WHERE id = 1 FOR UPDATE');
            $productIds = array_unique(array_column($items, 'producto_id'));
            sort($productIds, SORT_NUMERIC);
            $stocks = [];
            foreach ($productIds as $productId) {
                $product = kardexStatement($conexion, 'SELECT stock, estado FROM producto WHERE id_producto = ? FOR UPDATE', [$productId])->get_result()->fetch_assoc();
                if (!$product || $product['estado'] !== 'ACTIVO') {
                    throw new DomainException('Un producto de la compra ya no existe o está inactivo. Revisa la selección.');
                }
                $stocks[$productId] = (int) $product['stock'];
            }
            // Generar serie y número automáticamente en el servidor
            $auto = obtenerSiguienteComprobanteCompra($conexion, $tipo, $seriesPorTipo);
            $serie = $auto['serie'];
            $num   = $auto['numero'];

            $uid = (int) $_SESSION['id_usuario'];
            $obsVal = $obs !== '' ? $obs : null;
            kardexStatement($conexion, 'INSERT INTO compra (tipo_comprobante, serie, numero_comprobante, fecha_emision, total, observaciones, PROVEEDOR_id_proveedor, USUARIO_id_usuario) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$tipo, $serie, $num, $fecha, $total, $obsVal, $provId, $uid]);
            $compraId = $conexion->insert_id;

            foreach ($items as $it) {
                $pid = $it['producto_id'];
                $before = $stocks[$pid];
                $after = $before + $it['cantidad'];
                if ($after > 2147483647) {
                    throw new DomainException('La cantidad de la compra supera el límite de stock permitido.');
                }
                $detStmt = kardexStatement($conexion, 'INSERT INTO compra_detalle (cantidad, precio_compra, subtotal, COMPRA_id_compra, PRODUCTO_id_producto) VALUES (?, ?, ?, ?, ?)',
                    [$it['cantidad'], $it['precio'], $it['subtotal'], $compraId, $pid]);
                $detailId = $detStmt->insert_id;
                kardexStatement($conexion, 'UPDATE producto SET stock = stock + ?, precio_compra = ? WHERE id_producto = ?', [$it['cantidad'], $it['precio'], $pid]);
                kardexRecord($conexion, $pid, 'COMPRA', $before, $after, $uid, $serie . '-' . $num,
                    'Ingreso por compra. Fecha de emisión: ' . $fecha . '.', 'COMPRA:' . $detailId);
                $stocks[$pid] = $after;
            }

            kardexCommit($conexion);
            $ultimaCompraId = $compraId;
            $msg = "Compra registrada con comprobante {$serie}-{$num}. Stock actualizado.";
            $msgType = 'success';
        } catch (Throwable $ex) {
            $conexion->rollback();
            error_log('Compra e inventario: ' . $ex->getMessage());
            $msg = $ex instanceof DomainException ? $ex->getMessage() : 'No se pudo guardar la compra y su movimiento de inventario. No se modificó el stock. Revisa los datos e intenta nuevamente.';
            $msgType = 'danger';
        }
    } else {
        $msg = 'Revisa el proveedor, la fecha, las cantidades y los precios de todos los productos de la compra.';
        $msgType = 'warning';
    }
}

$proveedores = [];
$resProv = @$conexion->query('SELECT id_proveedor, ruc, razon_social FROM proveedor ORDER BY razon_social');
if ($resProv) $proveedores = $resProv->fetch_all(MYSQLI_ASSOC);

$productos = [];
$resProd = @$conexion->query("SELECT id_producto, nombre, stock, precio_compra FROM producto WHERE estado = 'ACTIVO' ORDER BY nombre");
if ($resProd) $productos = $resProd->fetch_all(MYSQLI_ASSOC);

$compras = [];
$tableMissing = false;
$resComp = @$conexion->query('SELECT c.*, p.razon_social AS proveedor, p.ruc AS proveedor_ruc, u.nombre AS usuario
    FROM compra c
    JOIN proveedor p ON p.id_proveedor = c.PROVEEDOR_id_proveedor
    JOIN usuario u ON u.id_usuario = c.USUARIO_id_usuario
    ORDER BY c.id_compra DESC LIMIT 50');
if ($resComp) {
    $compras = $resComp->fetch_all(MYSQLI_ASSOC);
} else {
    $tableMissing = true;
}

// Calcular los siguientes números automáticos para cada tipo
$siguientes = [
    'FACTURA' => obtenerSiguienteComprobanteCompra($conexion, 'FACTURA', $seriesPorTipo),
    'BOLETA'  => obtenerSiguienteComprobanteCompra($conexion, 'BOLETA', $seriesPorTipo),
    'GUIA'    => obtenerSiguienteComprobanteCompra($conexion, 'GUIA', $seriesPorTipo),
];
?>

<header class="module-heading">
    <div>
        <span class="section-label">Inventario</span>
        <h1>Registro de compras</h1>
        <p class="text-muted small mb-0">Registra ingresos de mercadería con N° de serie y N° de comprobante automáticos.</p>
    </div>
</header>

<?php if ($tableMissing): ?>
    <div class="alert alert-warning">
        <i class="fa-solid fa-database me-2"></i>
        Aún no existen las tablas de compras en tu base de datos. Importa <strong>actualizar_comprobantes_compras.sql</strong> en phpMyAdmin.
    </div>
<?php endif; ?>

<?php if ($msg !== ''): ?>
    <div class="alert alert-<?= e($msgType) ?> alert-dismissible fade show d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
        <span><?= e($msg) ?></span>
        <?php if ($ultimaCompraId > 0): ?>
            <a href="comprobante_compra.php?id=<?= (int) $ultimaCompraId ?>" target="_blank" class="btn btn-sm btn-dark">
                <i class="fa-solid fa-print me-1"></i> Imprimir / PDF
            </a>
        <?php endif; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<section class="modern-card p-4 mb-4">
    <h2 class="h6 fw-bold mb-3"><i class="fa-solid fa-file-invoice me-2 text-primary"></i>Nueva compra a proveedor</h2>
    <form method="POST" action="compras.php" id="compraForm">
        <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
        <input type="hidden" name="action" value="add">

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Proveedor *</label>
                <select name="proveedor_id" class="form-select" required>
                    <option value="">Selecciona proveedor</option>
                    <?php foreach ($proveedores as $pr): ?>
                        <option value="<?= (int) $pr['id_proveedor'] ?>"><?= e($pr['razon_social']) ?> (<?= e($pr['ruc']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Comprobante *</label>
                <select name="tipo_comprobante" id="compraTipoComprobante" class="form-select">
                    <option value="FACTURA">FACTURA</option>
                    <option value="BOLETA">BOLETA</option>
                    <option value="GUIA">GUÍA</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">N° de Serie (Auto)</label>
                <input type="text" name="serie" id="compraSerie" class="form-control bg-light fw-semibold" value="<?= e($siguientes['FACTURA']['serie']) ?>" readonly>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">N° Comprobante (Auto)</label>
                <input type="text" name="numero_comprobante" id="compraNumero" class="form-control bg-light fw-semibold" value="<?= e($siguientes['FACTURA']['numero']) ?>" readonly>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Fecha Emisión *</label>
                <input type="date" name="fecha_emision" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
        </div>

        <div class="table-responsive mb-3">
            <table class="table table-sm align-middle mb-0" id="compraItemsTable">
                <thead class="table-light">
                    <tr>
                        <th>Producto *</th>
                        <th style="width: 120px;">Cantidad *</th>
                        <th style="width: 160px;">Precio Compra (S/) *</th>
                        <th style="width: 140px;" class="text-end">Subtotal</th>
                        <th style="width: 50px;"></th>
                    </tr>
                </thead>
                <tbody id="compraItemsBody">
                    <tr class="compra-row">
                        <td>
                            <select name="producto_id[]" class="form-select form-select-sm prod-select" required>
                                <option value="">Selecciona producto</option>
                                <?php foreach ($productos as $prod): ?>
                                    <option value="<?= (int) $prod['id_producto'] ?>" data-precio="<?= e((string) $prod['precio_compra']) ?>">
                                        <?= e($prod['nombre']) ?> (Stock: <?= (int) $prod['stock'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><input type="number" name="cantidad[]" class="form-control form-control-sm qty-input" min="1" value="1" required></td>
                        <td><input type="number" name="precio_compra[]" class="form-control form-control-sm price-input" step="0.01" min="0" value="0.00" required></td>
                        <td class="text-end fw-semibold row-subtotal">S/ 0.00</td>
                        <td><button type="button" class="btn btn-sm btn-outline-danger remove-row" title="Quitar">&times;</button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="row g-3 align-items-end">
            <div class="col-md-6">
                <button type="button" class="btn btn-outline-primary btn-sm mb-2" id="btnAddCompraRow">
                    <i class="fa-solid fa-plus me-1"></i> Agregar otro producto
                </button>
                <input type="text" name="observaciones" class="form-control form-control-sm" placeholder="Observaciones (opcional)" maxlength="255">
            </div>
            <div class="col-md-6 text-end">
                <div class="fs-5 fw-bold mb-2">Total compra: <span id="compraTotalLabel">S/ 0.00</span></div>
                <button type="submit" class="btn btn-brand-primary px-4">
                    <i class="fa-solid fa-save me-1"></i> Registrar Compra
                </button>
            </div>
        </div>
    </form>
</section>

<section class="modern-card">
    <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">Historial de compras</h2>
        <span class="badge bg-light text-dark border"><?= count($compras) ?> registros</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fecha Emisión</th>
                    <th>Proveedor</th>
                    <th>Tipo</th>
                    <th>Serie - N° Comprobante</th>
                    <th>Registrado por</th>
                    <th class="text-end">Total</th>
                    <th class="text-center">PDF</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$compras): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Aún no hay compras registradas.</td></tr>
                <?php else: ?>
                    <?php foreach ($compras as $c): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(date('d/m/Y', strtotime($c['fecha_emision']))) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($c['proveedor']) ?></div>
                                <small class="text-muted">RUC: <?= e($c['proveedor_ruc']) ?></small>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= e($c['tipo_comprobante']) ?></span></td>
                            <td class="fw-bold text-nowrap"><?= e($c['serie'] . '-' . $c['numero_comprobante']) ?></td>
                            <td><?= e($c['usuario']) ?></td>
                            <td class="text-end fw-bold text-nowrap">S/ <?= number_format((float) $c['total'], 2) ?></td>
                            <td class="text-center">
                                <a href="comprobante_compra.php?id=<?= (int) $c['id_compra'] ?>" target="_blank" class="btn btn-outline-primary btn-sm text-nowrap">
                                    <i class="fa-solid fa-file-pdf me-1"></i> PDF
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const siguientes = <?= json_encode($siguientes, JSON_UNESCAPED_UNICODE) ?>;
    const tipoSelect = document.getElementById('compraTipoComprobante');
    const serieInput = document.getElementById('compraSerie');
    const numInput = document.getElementById('compraNumero');

    function actualizarSerieYNumero() {
        const info = siguientes[tipoSelect.value] || siguientes.FACTURA;
        serieInput.value = info.serie;
        numInput.value = info.numero;
    }
    tipoSelect.addEventListener('change', actualizarSerieYNumero);
    actualizarSerieYNumero();

    const tbody = document.getElementById('compraItemsBody');
    const totalLabel = document.getElementById('compraTotalLabel');
    const templateRow = tbody.querySelector('.compra-row').cloneNode(true);

    function recalc() {
        let total = 0;
        tbody.querySelectorAll('.compra-row').forEach(row => {
            const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
            const prc = parseFloat(row.querySelector('.price-input').value) || 0;
            const sub = qty * prc;
            total += sub;
            row.querySelector('.row-subtotal').textContent = 'S/ ' + sub.toFixed(2);
        });
        totalLabel.textContent = 'S/ ' + total.toFixed(2);
    }

    tbody.addEventListener('change', (e) => {
        if (e.target.classList.contains('prod-select')) {
            const opt = e.target.selectedOptions[0];
            const row = e.target.closest('.compra-row');
            if (opt && opt.dataset.precio) {
                row.querySelector('.price-input').value = Number(opt.dataset.precio).toFixed(2);
            }
            recalc();
        }
    });

    tbody.addEventListener('input', recalc);

    tbody.addEventListener('click', (e) => {
        if (e.target.classList.contains('remove-row')) {
            if (tbody.querySelectorAll('.compra-row').length > 1) {
                e.target.closest('.compra-row').remove();
                recalc();
            }
        }
    });

    document.getElementById('btnAddCompraRow').addEventListener('click', () => {
        const clone = templateRow.cloneNode(true);
        clone.querySelector('.prod-select').value = '';
        clone.querySelector('.qty-input').value = 1;
        clone.querySelector('.price-input').value = '0.00';
        clone.querySelector('.row-subtotal').textContent = 'S/ 0.00';
        tbody.appendChild(clone);
    });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
