<?php
require_once __DIR__ . '/includes/session.php';
requireLogin();
require_once __DIR__ . '/includes/consulta_ventas.php';
require_once __DIR__ . '/includes/facturacion_apisperu.php';
if (empty($db_error) && isset($conexion)) { facturacionEnsure($conexion); }

$saleFilters = saleHistoryFilters($_GET);
$salePrint = $saleFilters['imprimir'];
$saleErrors = $saleFilters['errores'];
$saleCashierId = isAdmin() ? null : (int) $_SESSION['id_usuario'];
$saleCatalog = $sales = [];
$saleProductName = 'Todos los productos';
$saleCount = $completedSales = $salesCents = 0;
$salePage = $salePages = 1;
$saleOffset = 0;
$salePageSize = 100;
$saleReading = false;

try {
    if (!$conexion->begin_transaction(MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT | MYSQLI_TRANS_START_READ_ONLY)) {
        throw new RuntimeException('No se pudo iniciar la consulta.');
    }
    $saleReading = true;
    $saleCatalogSql = 'SELECT p.id_producto, p.nombre, p.codigo_barra, p.estado FROM producto p';
    $saleCatalogParams = [];
    if ($saleCashierId !== null) {
        $saleCatalogSql .= ' WHERE EXISTS (SELECT 1 FROM venta_detalle vd
            JOIN venta v ON v.id_venta = vd.VENTA_id_venta
            WHERE vd.PRODUCTO_id_producto = p.id_producto AND v.USUARIO_id_usuario = ?)';
        $saleCatalogParams[] = $saleCashierId;
    }
    $saleCatalogSql .= ' ORDER BY p.nombre, p.id_producto';
    $saleCatalog = saleHistoryStatement($conexion, $saleCatalogSql, $saleCatalogParams)->get_result()->fetch_all(MYSQLI_ASSOC);
    if ($saleFilters['producto'] > 0) {
        $saleSelectedProduct = null;
        foreach ($saleCatalog as $saleProduct) {
            if ((int) $saleProduct['id_producto'] === $saleFilters['producto']) {
                $saleSelectedProduct = $saleProduct;
                break;
            }
        }
        if (!$saleSelectedProduct) {
            $saleErrors[] = 'El producto no está disponible en esta consulta. Elige otro producto de la lista.';
        } else {
            $saleProductName = $saleSelectedProduct['nombre'];
        }
    }
    if (!$saleErrors) {
        $saleWhere = saleHistoryWhere($saleFilters, $saleCashierId);
        $saleFrom = ' FROM venta v
            JOIN cliente c ON c.id_cliente = v.CLIENTE_id_cliente
            JOIN usuario u ON u.id_usuario = v.USUARIO_id_usuario
            WHERE ' . $saleWhere['sql'];
        $saleStats = saleHistoryStatement($conexion, "SELECT COUNT(*) AS cantidad,
            COALESCE(SUM(CASE WHEN v.estado = 'Completada' THEN 1 ELSE 0 END), 0) AS completadas,
            COALESCE(SUM(CASE WHEN v.estado = 'Completada' THEN CAST(ROUND(v.total * 100) AS SIGNED) ELSE 0 END), 0) AS total_centimos"
            . $saleFrom, $saleWhere['params'])->get_result()->fetch_assoc();
        $saleCount = (int) $saleStats['cantidad'];
        $completedSales = (int) $saleStats['completadas'];
        $salesCents = (int) $saleStats['total_centimos'];
        $salePages = max(1, (int) ceil($saleCount / $salePageSize));
        $saleRequestedPage = filter_var($_GET['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $salePage = min($salePages, $saleRequestedPage ?: 1);
        $saleOffset = ($salePage - 1) * $salePageSize;
        $saleSql = "SELECT v.id_venta, v.numero_comprobante, v.tipo_comprobante,
            v.fecha_hora, v.estado, v.total, c.nombre AS cliente, u.nombre AS cajero,
            (SELECT fe.estado_sunat FROM facturacion_electronica fe WHERE fe.VENTA_id_venta = v.id_venta LIMIT 1) AS estado_sunat,
            (SELECT GROUP_CONCAT(DISTINCT p.metodo_pago ORDER BY p.metodo_pago SEPARATOR ', ')
             FROM pago p WHERE p.VENTA_id_venta = v.id_venta) AS medios_pago"
            . $saleFrom . ' ORDER BY v.fecha_hora DESC, v.id_venta DESC';
        if (!$salePrint) $saleSql .= ' LIMIT ' . $salePageSize . ' OFFSET ' . $saleOffset;
        $sales = saleHistoryStatement($conexion, $saleSql, $saleWhere['params'])->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    if (!$conexion->commit()) throw new RuntimeException('No se pudo completar la consulta.');
    $saleReading = false;
} catch (Throwable $exception) {
    if ($saleReading) $conexion->rollback();
    error_log('Historial de ventas: ' . $exception->getMessage());
    $saleErrors[] = 'No se pudo consultar el historial de ventas. Revisa la conexión a la base de datos y vuelve a intentar.';
    $sales = [];
}

$saleQuery = [
    'producto' => $saleFilters['producto'],
    'inicio' => $saleFilters['inicio'] ?? $saleFilters['inicio_input'],
    'fin' => $saleFilters['fin'] ?? $saleFilters['fin_input'],
    'buscar' => $saleFilters['buscar'],
];
$salePrintUrl = 'historial.php?' . http_build_query($saleQuery + ['imprimir' => 'consulta']);
$saleReturnUrl = 'historial.php?' . http_build_query($saleQuery);
$saleMonthUrl = 'historial.php?' . http_build_query(array_replace($saleQuery, ['inicio' => date('Y-m-01'), 'fin' => date('Y-m-d')]));
$salePeriodLabel = $saleFilters['inicio'] && $saleFilters['fin']
    ? 'Del ' . (new DateTimeImmutable($saleFilters['inicio']))->format('d/m/Y') . ' al ' . (new DateTimeImmutable($saleFilters['fin']))->format('d/m/Y') : '';
require __DIR__ . '/includes/header.php';
?>
<header class="module-heading">
    <div>
        <span class="section-label"><?= $salePrint ? 'Minimarket A la Vuelta' : 'Caja' ?></span>
        <h1><?= isAdmin() ? 'Historial de ventas' : 'Mis ventas' ?></h1>
        <p><?= $salePrint ? 'Reporte de la consulta seleccionada.' : 'Consulta por producto y fechas e imprime los resultados en PDF.' ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2 d-print-none">
        <?php if ($salePrint): ?>
            <a href="<?= e($saleReturnUrl) ?>" class="btn btn-outline-primary">Volver al historial</a>
            <?php if (!$saleErrors): ?><button class="btn btn-brand-primary" type="button" onclick="window.print()"><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Imprimir o guardar PDF</button><?php endif; ?>
        <?php else: ?>
            <a href="ventas.php" class="btn btn-outline-primary"><i class="fa-solid fa-plus me-2" aria-hidden="true"></i>Nueva venta</a>
            <?php if (!$saleErrors): ?><a href="<?= e($salePrintUrl) ?>" target="_blank" rel="noopener" class="btn btn-brand-primary"><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Imprimir consulta / PDF</a><?php endif; ?>
        <?php endif; ?>
    </div>
</header>

<?php if (!$salePrint): ?>
    <form class="modern-card p-3 mb-4 d-print-none" method="get">
        <div class="row g-3 align-items-end">
            <div class="col-lg-5">
                <label for="producto" class="form-label fw-semibold">Producto</label>
                <select class="form-select" id="producto" name="producto">
                    <option value="0">Todos los productos</option>
                    <?php foreach ($saleCatalog as $saleProduct): ?>
                        <option value="<?= (int) $saleProduct['id_producto'] ?>" <?= (int) $saleProduct['id_producto'] === $saleFilters['producto'] ? 'selected' : '' ?>><?= e($saleProduct['nombre']) ?><?= $saleProduct['codigo_barra'] ? ' · ' . e($saleProduct['codigo_barra']) : '' ?><?= $saleProduct['estado'] === 'INACTIVO' ? ' (inactivo)' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="inicio" class="form-label fw-semibold">Desde</label>
                <input type="date" id="inicio" name="inicio" class="form-control" value="<?= e($saleFilters['inicio_input']) ?>" min="1000-01-01" max="9998-12-31" required>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="fin" class="form-label fw-semibold">Hasta</label>
                <input type="date" id="fin" name="fin" class="form-control" value="<?= e($saleFilters['fin_input']) ?>" min="1000-01-01" max="9998-12-31" required>
            </div>
            <div class="col-lg-3 d-flex flex-wrap gap-2">
                <button class="btn btn-brand-primary" type="submit">Consultar</button>
                <a href="<?= e($saleMonthUrl) ?>" class="btn btn-outline-primary">Mes actual</a>
            </div>
            <div class="col-lg-10">
                <label for="buscar" class="form-label small fw-semibold">Buscar comprobante o cliente (opcional)</label>
                <input class="form-control" id="buscar" name="buscar" value="<?= e($saleFilters['buscar']) ?>" placeholder="Ej.: B001-00000001 o nombre del cliente" maxlength="100">
            </div>
            <div class="col-lg-2"><a href="historial.php" class="btn btn-light">Limpiar filtros</a></div>
        </div>
        <p class="form-text mb-0 mt-2">El rango incluye ambos días según la fecha de la venta.<?= !isAdmin() ? ' Se muestran únicamente tus ventas.' : '' ?></p>
    </form>
<?php endif; ?>

<?php if ($saleErrors): ?>
    <div class="alert alert-warning" role="alert"><?php foreach (array_unique($saleErrors) as $saleError): ?><div><?= e($saleError) ?></div><?php endforeach; ?></div>
<?php else: ?>
    <section class="modern-card sales-history-report" aria-label="Ventas de la consulta">
        <div class="p-3 border-bottom">
            <h2 class="h5 mb-2">Resultados de la consulta</h2>
            <p class="mb-1"><?= e($salePeriodLabel) ?></p>
            <p class="small text-muted mb-2">Producto: <?= e($saleProductName) ?><?= $saleFilters['buscar'] !== '' ? ' · Búsqueda: ' . e($saleFilters['buscar']) : '' ?><?= !isAdmin() ? ' · Cajero: ' . e($_SESSION['nombre']) : '' ?></p>
            <div class="d-flex flex-wrap gap-4">
                <span>Ventas encontradas: <strong><?= $saleCount ?></strong></span>
                <span>Completadas: <strong><?= $completedSales ?></strong></span>
                <span>Total vendido: <strong>S/ <?= number_format($salesCents / 100, 2) ?></strong></span>
            </div>
            <p class="small text-muted mb-0 mt-2">El total suma únicamente las ventas completadas.<?= $saleFilters['producto'] > 0 ? ' Se muestran comprobantes que incluyen este producto; el importe corresponde al comprobante completo.' : '' ?></p>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 sales-history-table">
                <caption class="visually-hidden"><?= isAdmin() ? 'Historial de ventas' : 'Mis ventas' ?>. <?= e($salePeriodLabel) ?>. Producto: <?= e($saleProductName) ?>.</caption>
                <thead class="table-light"><tr><th scope="col">Comprobante</th><th scope="col">Fecha</th><th scope="col">Cliente</th><th scope="col">Cajero</th><th scope="col">Medio de pago</th><th scope="col">Estado</th><th scope="col" class="text-end">Total</th><?php if (!$salePrint): ?><th scope="col" class="d-print-none">Ticket</th><?php endif; ?></tr></thead>
                <tbody>
                    <?php if (!$sales): ?><tr><td colspan="<?= $salePrint ? 7 : 8 ?>" class="text-center text-muted py-4">No hay ventas que coincidan con el producto, las fechas y la búsqueda seleccionados.</td></tr><?php endif; ?>
                    <?php foreach ($sales as $sale): ?>
                        <tr>
                            <td class="fw-semibold text-nowrap">
                                <?= e($sale['numero_comprobante']) ?>
                                <?php if (in_array($sale['tipo_comprobante'], ['BOLETA', 'FACTURA'], true)): $fb = facturacionBadgeMeta($sale['estado_sunat'] ?? null); ?>
                                    <div><span class="badge <?= e($fb['class']) ?>" style="font-size: 0.68rem;"><?= e($fb['label']) ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap"><?= e(date('d/m/Y H:i', strtotime($sale['fecha_hora']))) ?></td>
                            <td><?= e($sale['cliente']) ?></td><td><?= e($sale['cajero']) ?></td>
                            <td><?= e($sale['medios_pago'] ?? 'Sin pago registrado') ?></td>
                            <td><span class="badge-custom <?= $sale['estado'] === 'Completada' ? 'badge-success-soft' : 'badge-neutral-soft' ?>"><?= e($sale['estado']) ?></span></td>
                            <td class="text-end fw-bold text-nowrap">S/ <?= number_format((float) $sale['total'], 2) ?></td>
                            <?php if (!$salePrint): ?><td class="d-print-none"><a class="btn btn-outline-primary btn-sm text-nowrap" href="ticket.php?id=<?= (int) $sale['id_venta'] ?>">Ver ticket</a></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light"><tr><th scope="row" colspan="6">Total de ventas completadas de la consulta</th><td class="text-end fw-bold text-nowrap">S/ <?= number_format($salesCents / 100, 2) ?></td><?php if (!$salePrint): ?><td class="d-print-none"></td><?php endif; ?></tr></tfoot>
            </table>
        </div>
        <?php if (!$salePrint): ?>
            <div class="p-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2 d-print-none">
                <span class="small text-muted"><?= $saleCount ? 'Mostrando ' . ($saleOffset + 1) . '–' . min($saleOffset + $salePageSize, $saleCount) . ' de ' . $saleCount . ' ventas.' : '0 ventas en esta consulta.' ?> La impresión incluye todos los resultados.</span>
                <?php if ($salePages > 1): ?>
                    <nav aria-label="Páginas de ventas" class="d-flex align-items-center gap-2">
                        <?php if ($salePage > 1): ?><a class="btn btn-sm btn-outline-primary" href="historial.php?<?= e(http_build_query($saleQuery + ['pagina' => $salePage - 1])) ?>">Anterior</a><?php endif; ?>
                        <span class="small">Página <?= $salePage ?> de <?= $salePages ?></span>
                        <?php if ($salePage < $salePages): ?><a class="btn btn-sm btn-outline-primary" href="historial.php?<?= e(http_build_query($saleQuery + ['pagina' => $salePage + 1])) ?>">Siguiente</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<style>
@media print {
    @page { size: A4 landscape; margin: 12mm; }
    .sales-history-report, .sales-history-report .table-responsive { overflow: visible !important; }
    .sales-history-table { font-size: 9pt; }
    .sales-history-table thead { display: table-header-group; }
    .sales-history-table tfoot { display: table-row-group; }
    .sales-history-table :is(th, td) { padding: .35rem; overflow-wrap: anywhere; }
}
</style>
<?php if ($salePrint && !$saleErrors): ?><script>window.addEventListener('load', () => window.print(), { once: true });</script><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
