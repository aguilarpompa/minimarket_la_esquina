<?php
require_once __DIR__ . '/includes/session.php';
requireAdmin();
require_once __DIR__ . '/includes/consulta_compras.php';

$purchaseFilters = purchaseHistoryFilters($_GET);
$purchasePrint = $purchaseFilters['imprimir'];
$purchaseErrors = $purchaseFilters['errores'];
$purchaseCatalog = $compras = [];
$purchaseProductName = 'Todos los productos';
$purchaseCount = 0;
$totalGeneral = 0.0;
$purchasePage = $purchasePages = 1;
$purchaseOffset = 0;
$purchasePageSize = 100;
$purchaseReading = false;

try {
    if (!$conexion->begin_transaction(MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT | MYSQLI_TRANS_START_READ_ONLY)) {
        throw new RuntimeException('No se pudo iniciar la consulta.');
    }
    $purchaseReading = true;
    $purchaseCatalog = purchaseHistoryStatement($conexion, 'SELECT id_producto, nombre, codigo_barra, estado FROM producto ORDER BY nombre, id_producto')->get_result()->fetch_all(MYSQLI_ASSOC);
    if ($purchaseFilters['producto'] > 0) {
        $purchaseSelectedProduct = null;
        foreach ($purchaseCatalog as $purchaseProduct) {
            if ((int) $purchaseProduct['id_producto'] === $purchaseFilters['producto']) {
                $purchaseSelectedProduct = $purchaseProduct;
                break;
            }
        }
        if (!$purchaseSelectedProduct) {
            $purchaseErrors[] = 'El producto seleccionado no existe. Elige otro producto de la lista.';
        } else {
            $purchaseProductName = $purchaseSelectedProduct['nombre'];
        }
    }
    if (!$purchaseErrors) {
        $purchaseWhere = purchaseHistoryWhere($purchaseFilters);
        $purchaseFrom = ' FROM compra c
            JOIN proveedor p ON p.id_proveedor = c.PROVEEDOR_id_proveedor
            JOIN usuario u ON u.id_usuario = c.USUARIO_id_usuario
            WHERE ' . $purchaseWhere['sql'];
        $purchaseStats = purchaseHistoryStatement($conexion,
            'SELECT COUNT(*) AS cantidad, COALESCE(SUM(c.total), 0) AS total' . $purchaseFrom,
            $purchaseWhere['params'])->get_result()->fetch_assoc();
        $purchaseCount = (int) $purchaseStats['cantidad'];
        $totalGeneral = (float) $purchaseStats['total'];
        $purchasePages = max(1, (int) ceil($purchaseCount / $purchasePageSize));
        $purchaseRequestedPage = filter_var($_GET['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $purchasePage = min($purchasePages, $purchaseRequestedPage ?: 1);
        $purchaseOffset = ($purchasePage - 1) * $purchasePageSize;
        $purchaseSql = 'SELECT c.*, p.razon_social AS proveedor, p.ruc AS proveedor_ruc, u.nombre AS usuario'
            . $purchaseFrom . ' ORDER BY c.fecha_emision DESC, c.id_compra DESC';
        if (!$purchasePrint) {
            $purchaseSql .= ' LIMIT ' . $purchasePageSize . ' OFFSET ' . $purchaseOffset;
        }
        $compras = purchaseHistoryStatement($conexion, $purchaseSql, $purchaseWhere['params'])->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    if (!$conexion->commit()) throw new RuntimeException('No se pudo completar la consulta.');
    $purchaseReading = false;
} catch (Throwable $exception) {
    if ($purchaseReading) $conexion->rollback();
    error_log('Historial de compras: ' . $exception->getMessage());
    $purchaseErrors[] = 'No se pudo consultar el historial de compras. Revisa la conexión a la base de datos y vuelve a intentar.';
    $compras = [];
}

$purchaseQuery = [
    'producto' => $purchaseFilters['producto'],
    'inicio' => $purchaseFilters['inicio'] ?? $purchaseFilters['inicio_input'],
    'fin' => $purchaseFilters['fin'] ?? $purchaseFilters['fin_input'],
    'buscar' => $purchaseFilters['buscar'],
];
$purchasePrintUrl = 'historial_compras.php?' . http_build_query($purchaseQuery + ['imprimir' => 'consulta']);
$purchaseReturnUrl = 'historial_compras.php?' . http_build_query($purchaseQuery);
$purchaseMonthUrl = 'historial_compras.php?' . http_build_query(array_replace($purchaseQuery, ['inicio' => date('Y-m-01'), 'fin' => date('Y-m-d')]));
$purchasePeriodLabel = $purchaseFilters['inicio'] && $purchaseFilters['fin']
    ? 'Del ' . (new DateTimeImmutable($purchaseFilters['inicio']))->format('d/m/Y') . ' al ' . (new DateTimeImmutable($purchaseFilters['fin']))->format('d/m/Y') : '';
require __DIR__ . '/includes/header.php';
?>

<header class="module-heading">
    <div>
        <span class="section-label"><?= $purchasePrint ? 'Minimarket A la Vuelta' : 'Inventario' ?></span>
        <h1>Historial de compras</h1>
        <p><?= $purchasePrint ? 'Reporte de la consulta seleccionada.' : 'Consulta por producto y fechas e imprime los resultados en PDF.' ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2 d-print-none">
        <?php if ($purchasePrint): ?>
            <a href="<?= e($purchaseReturnUrl) ?>" class="btn btn-outline-primary">Volver al historial</a>
            <?php if (!$purchaseErrors): ?><button class="btn btn-brand-primary" type="button" onclick="window.print()"><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Imprimir o guardar PDF</button><?php endif; ?>
        <?php else: ?>
            <a href="compras.php" class="btn btn-outline-primary"><i class="fa-solid fa-plus me-2" aria-hidden="true"></i>Nueva compra</a>
            <?php if (!$purchaseErrors): ?><a href="<?= e($purchasePrintUrl) ?>" target="_blank" rel="noopener" class="btn btn-brand-primary"><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Imprimir consulta / PDF</a><?php endif; ?>
        <?php endif; ?>
    </div>
</header>

<?php if (!$purchasePrint): ?>
    <form class="modern-card p-3 mb-4 d-print-none" method="get">
        <div class="row g-3 align-items-end">
            <div class="col-lg-5">
                <label for="producto" class="form-label fw-semibold">Producto</label>
                <select class="form-select" id="producto" name="producto">
                    <option value="0">Todos los productos</option>
                    <?php foreach ($purchaseCatalog as $purchaseProduct): ?>
                        <option value="<?= (int) $purchaseProduct['id_producto'] ?>" <?= (int) $purchaseProduct['id_producto'] === $purchaseFilters['producto'] ? 'selected' : '' ?>><?= e($purchaseProduct['nombre']) ?><?= $purchaseProduct['codigo_barra'] ? ' · ' . e($purchaseProduct['codigo_barra']) : '' ?><?= $purchaseProduct['estado'] === 'INACTIVO' ? ' (inactivo)' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="inicio" class="form-label fw-semibold">Desde</label>
                <input type="date" id="inicio" name="inicio" class="form-control" value="<?= e($purchaseFilters['inicio_input']) ?>" min="1000-01-01" max="9998-12-31" required>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="fin" class="form-label fw-semibold">Hasta</label>
                <input type="date" id="fin" name="fin" class="form-control" value="<?= e($purchaseFilters['fin_input']) ?>" min="1000-01-01" max="9998-12-31" required>
            </div>
            <div class="col-lg-3 d-flex flex-wrap gap-2">
                <button class="btn btn-brand-primary" type="submit">Consultar</button>
                <a href="<?= e($purchaseMonthUrl) ?>" class="btn btn-outline-primary">Mes actual</a>
            </div>
            <div class="col-lg-10">
                <label for="buscar" class="form-label small fw-semibold">Buscar por serie, número o proveedor (opcional)</label>
                <input class="form-control" id="buscar" name="buscar" value="<?= e($purchaseFilters['buscar']) ?>" placeholder="Ej.: B001-00000001, Alicorp o RUC" maxlength="100">
            </div>
            <div class="col-lg-2"><a href="historial_compras.php" class="btn btn-light">Limpiar filtros</a></div>
        </div>
        <p class="form-text mb-0 mt-2">El rango incluye ambos días y se aplica a la fecha de emisión de la compra.</p>
    </form>
<?php endif; ?>

<?php if ($purchaseErrors): ?>
    <div class="alert alert-warning" role="alert"><?php foreach (array_unique($purchaseErrors) as $purchaseError): ?><div><?= e($purchaseError) ?></div><?php endforeach; ?></div>
<?php else: ?>
    <section class="modern-card purchase-history-report">
        <div class="p-3 border-bottom">
            <h2 class="h5 mb-2">Resultados de la consulta</h2>
            <p class="mb-1"><?= e($purchasePeriodLabel) ?> · Fecha de emisión</p>
            <p class="small text-muted mb-2">Producto: <?= e($purchaseProductName) ?><?= $purchaseFilters['buscar'] !== '' ? ' · Búsqueda: ' . e($purchaseFilters['buscar']) : '' ?></p>
            <div class="d-flex flex-wrap gap-4">
                <span>Compras encontradas: <strong><?= $purchaseCount ?></strong></span>
                <span>Total comprado: <strong>S/ <?= number_format($totalGeneral, 2) ?></strong></span>
            </div>
            <?php if ($purchaseFilters['producto'] > 0): ?><p class="small text-muted mb-0 mt-2">Se muestran las compras que incluyen este producto. Los importes corresponden al total de cada comprobante.</p><?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 purchase-history-table">
                <caption class="visually-hidden">Historial de compras. <?= e($purchasePeriodLabel) ?>. Producto: <?= e($purchaseProductName) ?>.</caption>
                <thead class="table-light"><tr>
                    <th scope="col">Fecha de emisión</th><th scope="col">Proveedor</th><th scope="col">Tipo</th><th scope="col">Serie - N° de comprobante</th>
                    <th scope="col">Registrado por</th><th scope="col" class="text-end">Total</th>
                    <?php if (!$purchasePrint): ?><th scope="col" class="text-center d-print-none">Comprobante</th><?php endif; ?>
                </tr></thead>
                <tbody>
                    <?php if (!$compras): ?><tr><td colspan="<?= $purchasePrint ? 6 : 7 ?>" class="text-center text-muted py-4">No hay compras que coincidan con el producto, las fechas y la búsqueda seleccionados.</td></tr><?php endif; ?>
                    <?php foreach ($compras as $purchase): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(date('d/m/Y', strtotime($purchase['fecha_emision']))) ?></td>
                            <td><div class="fw-semibold"><?= e($purchase['proveedor']) ?></div><small class="text-muted">RUC: <?= e($purchase['proveedor_ruc']) ?></small></td>
                            <td><span class="badge bg-light text-dark border"><?= e($purchase['tipo_comprobante']) ?></span></td>
                            <td class="fw-bold text-nowrap"><?= e($purchase['serie'] . '-' . $purchase['numero_comprobante']) ?></td>
                            <td><?= e($purchase['usuario']) ?></td>
                            <td class="text-end fw-bold text-nowrap">S/ <?= number_format((float) $purchase['total'], 2) ?></td>
                            <?php if (!$purchasePrint): ?><td class="text-center d-print-none"><a href="comprobante_compra.php?id=<?= (int) $purchase['id_compra'] ?>" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm text-nowrap"><i class="fa-solid fa-file-pdf me-1" aria-hidden="true"></i> PDF</a></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light"><tr><th scope="row" colspan="5">Total de la consulta completa</th><td class="text-end fw-bold text-nowrap">S/ <?= number_format($totalGeneral, 2) ?></td><?php if (!$purchasePrint): ?><td class="d-print-none"></td><?php endif; ?></tr></tfoot>
            </table>
        </div>
        <?php if (!$purchasePrint): ?>
            <div class="p-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2 d-print-none">
                <span class="small text-muted"><?= $purchaseCount ? 'Mostrando ' . ($purchaseOffset + 1) . '–' . min($purchaseOffset + $purchasePageSize, $purchaseCount) . ' de ' . $purchaseCount . ' compras.' : '0 compras en esta consulta.' ?> La impresión incluye todos los resultados.</span>
                <?php if ($purchasePages > 1): ?>
                    <nav aria-label="Páginas de compras" class="d-flex align-items-center gap-2">
                        <?php if ($purchasePage > 1): ?><a class="btn btn-sm btn-outline-primary" href="historial_compras.php?<?= e(http_build_query($purchaseQuery + ['pagina' => $purchasePage - 1])) ?>">Anterior</a><?php endif; ?>
                        <span class="small">Página <?= $purchasePage ?> de <?= $purchasePages ?></span>
                        <?php if ($purchasePage < $purchasePages): ?><a class="btn btn-sm btn-outline-primary" href="historial_compras.php?<?= e(http_build_query($purchaseQuery + ['pagina' => $purchasePage + 1])) ?>">Siguiente</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<style>
@media print {
    @page { size: A4 landscape; margin: 12mm; }
    .purchase-history-report, .purchase-history-report .table-responsive { overflow: visible !important; }
    .purchase-history-table { font-size: 9pt; }
    .purchase-history-table thead { display: table-header-group; }
    .purchase-history-table tfoot { display: table-row-group; }
    .purchase-history-table :is(th, td) { padding: .35rem; overflow-wrap: anywhere; }
}
</style>
<?php if ($purchasePrint && !$purchaseErrors): ?><script>window.addEventListener('load', () => window.print(), { once: true });</script><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
