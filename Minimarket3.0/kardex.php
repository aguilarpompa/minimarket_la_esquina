<?php
require_once __DIR__ . '/includes/session.php';
requireAdmin();
require_once __DIR__ . '/includes/kardex.php';

$defaultStart = (new DateTimeImmutable('first day of this month'))->format('Y-m-d');
$defaultEnd = date('Y-m-d');
$startInput = $_GET['inicio'] ?? $defaultStart;
$endInput = $_GET['fin'] ?? $defaultEnd;
$start = kardexDate($startInput);
$end = kardexDate($endInput);
$productId = filter_var($_GET['producto'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
$print = ($_GET['imprimir'] ?? '') === '1';
$error = '';
if ($start === null || $end === null || $start > $end || $productId === false || $productId === null) {
    $error = 'Selecciona un producto válido y un rango de fechas correcto. La fecha final debe ser igual o posterior a la fecha de inicio.';
}
$catalog = $summary = $movements = [];
$selected = null;
$activated = null;
$count = $pages = $kardexPage = $offset = 0;
$pageSize = 100;
$entryTotal = $exitTotal = $currentStock = 0;
$reading = false;

try {
    $activated = kardexEnsure($conexion);
    if (!$conexion->begin_transaction()) {
        throw new RuntimeException('No se pudo consultar el inventario.');
    }
    $reading = true;
    $catalog = kardexStatement($conexion, 'SELECT id_producto, nombre, codigo_barra, estado FROM producto ORDER BY nombre, id_producto')->get_result()->fetch_all(MYSQLI_ASSOC);
    if ($error === '') {
        $until = (new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        $from = $start . ' 00:00:00';
        $summary = kardexSummary($conexion, $from, $until, $productId);
        if ($productId > 0 && !$summary) {
            throw new DomainException('El producto seleccionado no existe. Elige otro producto de la lista.');
        }
        foreach ($summary as $row) {
            $entryTotal += (int) $row['entradas'];
            $exitTotal += (int) $row['salidas'];
            $currentStock += (int) $row['stock'];
        }
        if ($productId > 0) {
            $selected = $summary[0];
            $count = (int) $selected['movimientos'];
            $pages = max(1, (int) ceil($count / $pageSize));
            $requestedPage = filter_var($_GET['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $kardexPage = min($pages, $requestedPage ?: 1);
            $offset = ($kardexPage - 1) * $pageSize;
            $sql = 'SELECT m.*, u.nombre AS usuario FROM kardex_movimiento m
                LEFT JOIN usuario u ON u.id_usuario = m.USUARIO_id_usuario
                WHERE m.PRODUCTO_id_producto = ? AND m.fecha_hora >= ? AND m.fecha_hora < ?
                ORDER BY m.fecha_hora, m.id_movimiento';
            if (!$print) {
                $sql .= ' LIMIT ' . $pageSize . ' OFFSET ' . $offset;
            }
            $movements = kardexStatement($conexion, $sql, [$productId, $from, $until])->get_result()->fetch_all(MYSQLI_ASSOC);
        }
    }
    kardexCommit($conexion);
    $reading = false;
} catch (Throwable $exception) {
    if ($reading) {
        try {
            $conexion->rollback();
        } catch (Throwable $rollbackError) {
            // Ignora errores secundarios al revertir la transacción
        }
    }
    error_log('Consulta de Kardex: ' . $exception->getMessage());
    $error = $exception instanceof DomainException ? $exception->getMessage() : 'No se pudo consultar el Kardex. Revisa la conexión a la base de datos e intenta nuevamente.';
    $summary = $movements = [];
    $selected = null;
}

$filter = ['producto' => $productId ?: 0, 'inicio' => $start ?? $defaultStart, 'fin' => $end ?? $defaultEnd];
$printUrl = 'kardex.php?' . http_build_query($filter + ['imprimir' => 1]);
$monthUrl = 'kardex.php?' . http_build_query(['producto' => $productId ?: 0, 'inicio' => $defaultStart, 'fin' => $defaultEnd]);
$period = $start && $end ? 'Del ' . (new DateTimeImmutable($start))->format('d/m/Y') . ' al ' . (new DateTimeImmutable($end))->format('d/m/Y') : '';
require __DIR__ . '/includes/header.php';
?>

<header class="module-heading">
    <div>
        <span class="section-label">Inventario · Minimarket A la Vuelta</span>
        <h1>Kardex</h1>
        <p>Consulta las entradas, salidas y el saldo de cada producto.</p>
    </div>
    <div class="d-flex flex-wrap gap-2 d-print-none">
        <a href="productos.php" class="btn btn-outline-primary"><i class="fa-solid fa-boxes-stacked me-2" aria-hidden="true"></i>Productos</a>
        <?php if ($error === '' && $catalog): ?>
            <a href="<?= e($printUrl) ?>" target="_blank" rel="noopener" class="btn btn-brand-primary">
                <i class="fa-solid fa-print me-2" aria-hidden="true"></i>Imprimir o guardar PDF
            </a>
        <?php endif; ?>
    </div>
</header>

<?php if ($print): ?>
    <div class="d-flex flex-wrap gap-2 mb-3 d-print-none">
        <a class="btn btn-outline-primary" href="kardex.php?<?= e(http_build_query($filter)) ?>">Volver al Kardex</a>
        <?php if ($error === ''): ?><button class="btn btn-brand-primary" type="button" onclick="window.print()">Imprimir o guardar PDF</button><?php endif; ?>
    </div>
<?php endif; ?>

<form method="get" class="modern-card p-3 mb-4 d-print-none">
    <div class="row g-3 align-items-end">
        <div class="col-lg-5">
            <label for="producto" class="form-label fw-semibold">Producto</label>
            <select class="form-select" name="producto" id="producto">
                <option value="0">Todos los productos · Resumen de inventario</option>
                <?php foreach ($catalog as $product): ?>
                    <option value="<?= (int) $product['id_producto'] ?>" <?= $productId === (int) $product['id_producto'] ? 'selected' : '' ?>>
                        <?= e($product['nombre']) ?><?= $product['codigo_barra'] ? ' · ' . e($product['codigo_barra']) : '' ?><?= $product['estado'] === 'INACTIVO' ? ' (inactivo)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label for="inicio" class="form-label fw-semibold">Desde</label>
            <input type="date" id="inicio" name="inicio" class="form-control" value="<?= e(is_string($startInput) ? $startInput : '') ?>" min="1000-01-01" max="9998-12-31" required>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label for="fin" class="form-label fw-semibold">Hasta</label>
            <input type="date" id="fin" name="fin" class="form-control" value="<?= e(is_string($endInput) ? $endInput : '') ?>" min="1000-01-01" max="9998-12-31" required>
        </div>
        <div class="col-lg-3 d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-brand-primary">Consultar</button>
            <a href="<?= e($monthUrl) ?>" class="btn btn-outline-primary">Mes actual</a>
        </div>
    </div>
</form>

<?php if ($error !== ''): ?>
    <div class="alert alert-warning" role="alert"><?= e($error) ?></div>
<?php else: ?>
    <?php if ($activated): ?>
        <div class="kardex-info mb-4">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            <div>Seguimiento desde el <strong><?= e(date('d/m/Y H:i', strtotime($activated))) ?></strong>.
                El saldo de apertura incorpora el stock existente al activar el Kardex. Las operaciones anteriores se conservan en sus historiales.</div>
        </div>
    <?php endif; ?>

    <section class="mb-4" aria-label="Resumen del período">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
            <div>
                <h2 class="h4 mb-1"><?= $selected ? e($selected['nombre']) : 'Resumen de inventario' ?></h2>
                <p class="text-muted mb-0"><?= e($period) ?> · Incluye ambos días · Cantidades en unidades</p>
                <?php if ($selected): ?>
                    <p class="mb-0 mt-1 small">Código: <?= e($selected['codigo_barra'] ?: 'Sin código') ?> · Estado: <?= e($selected['estado']) ?> · Stock actual: <strong><?= (int) $selected['stock'] ?> unid.</strong></p>
                <?php endif; ?>
            </div>
            <span class="badge-custom badge-success-soft"><i class="fa-solid fa-rotate me-1" aria-hidden="true"></i>Registro automático</span>
        </div>
        <div class="row g-3 kardex-summary">
            <div class="col-6 col-xl-3"><div class="modern-card p-3 h-100">
                <div class="text-muted small"><?= $selected ? 'Saldo inicial del período' : 'Productos registrados' ?></div>
                <div class="kardex-number"><?= $selected ? (int) $selected['saldo_inicial'] : count($summary) ?></div>
            </div></div>
            <div class="col-6 col-xl-3"><div class="modern-card p-3 h-100 kardex-entry-card">
                <div class="text-muted small">Entradas del período</div><div class="kardex-number text-success"><?= $entryTotal ?></div>
            </div></div>
            <div class="col-6 col-xl-3"><div class="modern-card p-3 h-100 kardex-exit-card">
                <div class="text-muted small">Salidas del período</div><div class="kardex-number"><?= $exitTotal ?></div>
            </div></div>
            <div class="col-6 col-xl-3"><div class="modern-card p-3 h-100 kardex-balance-card">
                <div class="text-muted small"><?= $selected ? 'Saldo al final del período' : 'Stock actual · Total de unidades' ?></div>
                <div class="kardex-number"><?= $selected ? (int) $selected['saldo_final'] : $currentStock ?></div>
            </div></div>
        </div>
    </section>

    <section class="modern-card overflow-hidden">
        <div class="p-3 border-bottom">
            <h2 class="h5 mb-1"><?= $selected ? 'Movimientos del producto' : 'Existencias por producto' ?></h2>
            <p class="small text-muted mb-0"><?= $selected ? 'Cada movimiento indica su comprobante y la persona que lo registró.' : 'Abre «Ver movimientos» para consultar el Kardex detallado de un producto.' ?></p>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0 kardex-table">
                <caption class="visually-hidden"><?= e(($selected ? 'Kardex de ' . $selected['nombre'] : 'Resumen de Kardex') . '. ' . $period) ?></caption>
                <?php if ($selected): ?>
                    <thead class="table-light"><tr>
                        <th scope="col">Fecha y hora</th><th scope="col">Operación</th><th scope="col">Comprobante / referencia</th>
                        <th scope="col">Registrado por</th><th scope="col" class="text-end">Entradas</th><th scope="col" class="text-end">Salidas</th><th scope="col" class="text-end">Saldo</th>
                    </tr></thead>
                    <tbody>
                        <?php if ($kardexPage <= 1 || $print): ?>
                            <tr class="kardex-opening"><td colspan="4">Saldo al inicio del período</td><td class="text-end">—</td><td class="text-end">—</td><td class="text-end fw-bold"><?= (int) $selected['saldo_inicial'] ?></td></tr>
                        <?php endif; ?>
                        <?php if (!$movements): ?>
                            <tr><td colspan="7" class="py-4 text-center text-muted">No hay movimientos de este producto entre las fechas seleccionadas.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($movements as $movement): ?>
                            <tr>
                                <td class="text-nowrap"><?= e(date('d/m/Y', strtotime($movement['fecha_hora']))) ?><small class="d-block text-muted"><?= e(date('H:i:s', strtotime($movement['fecha_hora']))) ?></small></td>
                                <td class="kardex-operation"><span class="fw-semibold"><?= e(kardexTypeLabel($movement['tipo'])) ?></span><small class="d-block text-muted"><?= e($movement['detalle']) ?></small></td>
                                <td><?= e($movement['referencia']) ?></td>
                                <td><?= e($movement['usuario'] ?? 'Sistema') ?></td>
                                <td class="text-end fw-semibold text-success"><?= (int) $movement['entrada'] > 0 ? '+' . (int) $movement['entrada'] : '—' ?></td>
                                <td class="text-end fw-semibold kardex-exit"><?= (int) $movement['salida'] > 0 ? '−' . (int) $movement['salida'] : '—' ?></td>
                                <td class="text-end fw-bold"><?= (int) $movement['saldo'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light"><tr>
                        <th colspan="4" scope="row">Totales del período completo</th><td class="text-end fw-bold"><?= $entryTotal ?></td><td class="text-end fw-bold"><?= $exitTotal ?></td><td class="text-end fw-bold"><?= (int) $selected['saldo_final'] ?></td>
                    </tr></tfoot>
                <?php else: ?>
                    <thead class="table-light"><tr>
                        <th scope="col">Producto</th><th scope="col" class="text-end">Saldo inicial</th><th scope="col" class="text-end">Entradas</th><th scope="col" class="text-end">Salidas</th>
                        <th scope="col" class="text-end">Saldo final</th><th scope="col" class="text-end">Stock actual</th><th scope="col" class="d-print-none">Kardex</th>
                    </tr></thead>
                    <tbody>
                        <?php if (!$summary): ?><tr><td colspan="7" class="py-4 text-center text-muted">Todavía no hay productos. Registra un producto para iniciar su Kardex.</td></tr><?php endif; ?>
                        <?php foreach ($summary as $product): ?>
                            <tr>
                                <th scope="row"><span class="fw-semibold"><?= e($product['nombre']) ?></span><small class="text-muted d-block fw-normal"><?= e($product['codigo_barra'] ?: 'Sin código') ?><?= $product['estado'] === 'INACTIVO' ? ' · Inactivo' : '' ?></small></th>
                                <td class="text-end"><?= (int) $product['saldo_inicial'] ?></td><td class="text-end text-success"><?= (int) $product['entradas'] ?></td>
                                <td class="text-end kardex-exit"><?= (int) $product['salidas'] ?></td><td class="text-end fw-bold"><?= (int) $product['saldo_final'] ?></td>
                                <td class="text-end"><span class="badge-custom <?= (int) $product['stock'] <= (int) $product['stock_minimo'] ? 'badge-warning-soft' : 'badge-success-soft' ?>"><?= (int) $product['stock'] ?> unid.</span></td>
                                <td class="d-print-none"><a class="btn btn-sm btn-outline-primary text-nowrap" href="kardex.php?<?= e(http_build_query(['producto' => (int) $product['id_producto'], 'inicio' => $start, 'fin' => $end])) ?>">Ver movimientos</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                <?php endif; ?>
            </table>
        </div>
        <?php if ($selected && !$print): ?>
            <div class="p-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2 d-print-none">
                <span class="small text-muted"><?= $count ? 'Mostrando ' . ($offset + 1) . '–' . min($offset + $pageSize, $count) . ' de ' . $count . ' movimientos.' : '0 movimientos en este período.' ?> La impresión incluye el período completo.</span>
                <?php if ($pages > 1): ?>
                    <nav aria-label="Páginas de movimientos" class="d-flex align-items-center gap-2">
                        <?php if ($kardexPage > 1): ?><a class="btn btn-sm btn-outline-primary" href="kardex.php?<?= e(http_build_query($filter + ['pagina' => $kardexPage - 1])) ?>">Anterior</a><?php endif; ?>
                        <span class="small">Página <?= $kardexPage ?> de <?= $pages ?></span>
                        <?php if ($kardexPage < $pages): ?><a class="btn btn-sm btn-outline-primary" href="kardex.php?<?= e(http_build_query($filter + ['pagina' => $kardexPage + 1])) ?>">Siguiente</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
    <p class="small text-muted mt-3">Saldo final = saldo inicial + entradas − salidas. Las entradas pueden incluir el saldo de apertura, compras y ajustes. El stock actual corresponde al inventario de hoy.</p>
<?php endif; ?>

<style>
@media print {
    @page { size: A4 landscape; margin: 12mm; }
    .sales-report-page :is(.modern-card, .table-responsive) { overflow: visible !important; }
    .kardex-info { padding: .5rem; font-size: 9pt; }
    .kardex-summary .col-xl-3 { flex: 0 0 25%; width: 25%; }
    .kardex-number { font-size: 16pt; }
    .kardex-table { font-size: 9pt; }
    .kardex-table thead { display: table-header-group; }
    .kardex-table :is(th, td) { padding: .35rem; overflow-wrap: anywhere; }
    .kardex-operation { min-width: 0; }
    .kardex-table tfoot { display: table-row-group; }
    .sales-report-page .module-heading { margin-bottom: .75rem; }
}
</style>
<?php if ($print && $error === ''): ?><script>window.addEventListener('load', () => window.print(), { once: true });</script><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>