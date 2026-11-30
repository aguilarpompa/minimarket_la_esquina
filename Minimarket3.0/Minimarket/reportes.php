<?php
require_once __DIR__ . '/includes/session.php';
requireAdmin();
require __DIR__ . '/includes/header.php';

function reportDate(string $key): ?DateTimeImmutable
{
    $value = $_GET[$key] ?? null;
    $date = is_string($value) && strlen($value) <= 10 && strpos($value, "\0") === false
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $value)
        : false;
    return $date && $date->format('Y-m-d') === $value && $date->format('Y') >= '1000'
        ? $date
        : null;
}

$today = new DateTimeImmutable('today');
$weekDate = reportDate('semana');
if (isset($_GET['inicio']) || isset($_GET['fin'])) {
    $salesStart = reportDate('inicio');
    $salesEnd = reportDate('fin');
} elseif ($weekDate) {
    $salesStart = $weekDate->modify('monday this week');
    $salesEnd = $salesStart->modify('+6 days');
} else {
    $salesStart = $today->modify('first day of this month');
    $salesEnd = $today->modify('last day of this month');
}
$rangeError = '';
$reportBounds = null;
$periodLabel = '';
if (!$salesStart || !$salesEnd) {
    $rangeError = 'Selecciona una fecha de inicio y una fecha final válidas.';
} elseif ($salesStart > $salesEnd) {
    $rangeError = 'La fecha final debe ser igual o posterior a la fecha de inicio.';
} else {
    $reportBounds = [
        $salesStart->format('Y-m-d H:i:s'),
        $salesEnd->setTime(23, 59, 59, 999999)->format('Y-m-d H:i:s.u'),
    ];
    $periodLabel = 'Del ' . $salesStart->format('d/m/Y') . ' al ' . $salesEnd->format('d/m/Y');
}

$salesQuery = $conexion->prepare("SELECT v.id_venta, v.numero_comprobante, v.fecha_hora, v.estado, v.total,
    c.nombre AS cliente, u.nombre AS cajero,
    (SELECT GROUP_CONCAT(DISTINCT p.metodo_pago ORDER BY p.metodo_pago SEPARATOR ', ')
        FROM pago p WHERE p.VENTA_id_venta = v.id_venta) AS medios_pago
    FROM venta v JOIN cliente c ON c.id_cliente = v.CLIENTE_id_cliente
    JOIN usuario u ON u.id_usuario = v.USUARIO_id_usuario
    WHERE v.fecha_hora BETWEEN ? AND ?
    ORDER BY v.fecha_hora DESC, v.id_venta DESC");
$salesLoaded = $reportBounds && $salesQuery && stmtExecute($salesQuery, $reportBounds);
$sales = $salesLoaded ? $salesQuery->get_result()->fetch_all(MYSQLI_ASSOC) : [];
$completedSales = 0;
$salesCents = 0;
foreach ($sales as $sale) {
    if ($sale['estado'] === 'Completada') {
        $completedSales++;
        $salesCents += (int) round($sale['total'] * 100);
    }
}

$productQuery = $conexion->prepare("SELECT p.nombre, SUM(d.cantidad) AS unidades
    FROM venta v JOIN venta_detalle d ON d.VENTA_id_venta = v.id_venta
    JOIN producto p ON p.id_producto = d.PRODUCTO_id_producto
    WHERE v.estado = 'Completada' AND v.fecha_hora BETWEEN ? AND ?
    GROUP BY p.id_producto, p.nombre
    ORDER BY unidades DESC, p.nombre, p.id_producto");
$productsLoaded = $reportBounds && $productQuery && stmtExecute($productQuery, $reportBounds);
$products = $productsLoaded ? $productQuery->get_result()->fetch_all(MYSQLI_ASSOC) : [];
$topUnits = (int) ($products[0]['unidades'] ?? 0);
$topProducts = $topUnits > 0
    ? array_filter($products, static fn(array $product): bool => (int) $product['unidades'] === $topUnits)
    : [];

// Los importes se suman por comprobante antes de unirlos con el desglose de productos.
$employeeQuery = $conexion->prepare("SELECT u.id_usuario, u.nombre, u.rol, u.estado,
        COALESCE(t.ventas, 0) AS ventas, COALESCE(t.centimos, 0) AS centimos,
        d.id_producto, d.producto, d.unidades
    FROM usuario u
    LEFT JOIN (
        SELECT v.USUARIO_id_usuario AS empleado, COUNT(*) AS ventas, SUM(ROUND(v.total * 100)) AS centimos
        FROM venta v
        WHERE v.estado = 'Completada' AND v.fecha_hora BETWEEN ? AND ?
        GROUP BY v.USUARIO_id_usuario
    ) t ON t.empleado = u.id_usuario
    LEFT JOIN (
        SELECT v.USUARIO_id_usuario AS empleado, p.id_producto, p.nombre AS producto, SUM(d.cantidad) AS unidades
        FROM venta v JOIN venta_detalle d ON d.VENTA_id_venta = v.id_venta
        JOIN producto p ON p.id_producto = d.PRODUCTO_id_producto
        WHERE v.estado = 'Completada' AND v.fecha_hora BETWEEN ? AND ?
        GROUP BY v.USUARIO_id_usuario, p.id_producto, p.nombre
    ) d ON d.empleado = u.id_usuario
    ORDER BY u.nombre, u.id_usuario, d.unidades DESC, d.producto, d.id_producto");
$employeesLoaded = $reportBounds && $employeeQuery && stmtExecute($employeeQuery, [...$reportBounds, ...$reportBounds]);
$employees = [];
if ($employeesLoaded) {
    foreach ($employeeQuery->get_result() as $row) {
        $id = (int) $row['id_usuario'];
        $employees[$id] ??= [
            'id' => $id,
            'nombre' => $row['nombre'],
            'rol' => $row['rol'],
            'estado' => $row['estado'],
            'ventas' => (int) $row['ventas'],
            'centimos' => (int) $row['centimos'],
            'unidades' => 0,
            'productos' => [],
        ];
        if ($row['id_producto'] !== null) {
            $units = (int) $row['unidades'];
            $employees[$id]['unidades'] += $units;
            $employees[$id]['productos'][] = ['nombre' => $row['producto'], 'unidades' => $units];
        }
    }
}
usort($employees, static fn(array $a, array $b): int => $b['unidades'] <=> $a['unidades']);
$leaderUnits = $employees[0]['unidades'] ?? 0;
$leaders = $leaderUnits > 0
    ? array_filter($employees, static fn(array $employee): bool => $employee['unidades'] === $leaderUnits)
    : [];
?>
<header class="module-heading">
    <div>
        <span class="section-label">Minimarket A la Vuelta</span>
        <h1>Reportes de ventas</h1>
        <p>Consulta las ventas del periodo, el detalle por empleado y los productos más vendidos.</p>
    </div>
    <?php if ($salesLoaded && $productsLoaded && $employeesLoaded): ?>
        <button class="btn btn-outline-primary d-print-none" type="button" onclick="window.print()">
            <i class="fa-solid fa-print me-2" aria-hidden="true"></i>Imprimir o guardar PDF
        </button>
    <?php endif; ?>
</header>

<?php if ($rangeError !== ''): ?>
    <p class="alert alert-warning d-print-none" role="alert"><?= e($rangeError) ?></p>
<?php endif; ?>

<form method="get" class="modern-card p-3 mb-4 d-print-none d-flex flex-wrap gap-3 align-items-end">
    <div>
        <label class="form-label fw-semibold" for="inicio">Fecha de inicio</label>
        <input class="form-control" type="date" name="inicio" id="inicio" value="<?= e($salesStart?->format('Y-m-d')) ?>" min="1000-01-01" max="9999-12-31" required>
    </div>
    <div>
        <label class="form-label fw-semibold" for="fin">Fecha final</label>
        <input class="form-control" type="date" name="fin" id="fin" value="<?= e($salesEnd?->format('Y-m-d')) ?>" min="1000-01-01" max="9999-12-31" required>
    </div>
    <button class="btn btn-brand-primary" type="submit">Consultar</button>
    <a class="btn btn-outline-primary" href="reportes.php">Mes actual</a>
</form>

<?php
if (!$reportBounds) {
    require __DIR__ . '/includes/footer.php';
    return;
}
?>

<section class="mb-4" aria-labelledby="summary-title">
    <h2 class="h5 mb-1" id="summary-title">Resumen de ventas</h2>
    <p class="text-muted mb-3"><?= e($periodLabel) ?></p>
    <div class="row row-cols-1 row-cols-lg-3 g-3">
        <div class="col">
            <div class="stat-card h-100">
                <div class="stat-icon success" aria-hidden="true"><i class="fa-solid fa-hand-holding-dollar"></i></div>
                <div>
                    <h3 class="stat-title">Total vendido</h3>
                    <?php if ($salesLoaded): ?>
                        <p class="stat-value">S/ <?= number_format($salesCents / 100, 2) ?></p>
                        <p class="stat-subtitle mb-0"><?= number_format($completedSales) ?> <?= $completedSales === 1 ? 'venta completada' : 'ventas completadas' ?></p>
                    <?php else: ?>
                        <p class="mb-0 text-muted">No disponible</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="stat-card h-100">
                <div class="stat-icon primary" aria-hidden="true"><i class="fa-solid fa-user"></i></div>
                <div class="text-break">
                    <h3 class="stat-title">Empleado que más vendió</h3>
                    <?php if ($leaders): ?>
                        <p class="stat-value"><?= e(implode(', ', array_column($leaders, 'nombre'))) ?></p>
                        <p class="stat-subtitle mb-0">
                            <?= number_format($leaderUnits) ?> <?= $leaderUnits === 1 ? 'unidad vendida' : 'unidades vendidas' ?><?= count($leaders) > 1 ? ' por empleado · Empate' : '' ?>
                        </p>
                    <?php else: ?>
                        <p class="mb-0 text-muted"><?= $employeesLoaded ? 'Sin unidades vendidas' : 'No disponible' ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="stat-card h-100">
                <div class="stat-icon accent" aria-hidden="true"><i class="fa-solid fa-box"></i></div>
                <div class="text-break">
                    <h3 class="stat-title">Producto más vendido</h3>
                    <?php if ($topProducts): ?>
                        <p class="stat-value"><?= e(implode(', ', array_column($topProducts, 'nombre'))) ?></p>
                        <p class="stat-subtitle mb-0">
                            <?= number_format($topUnits) ?> <?= $topUnits === 1 ? 'unidad vendida' : 'unidades vendidas' ?><?= count($topProducts) > 1 ? ' por producto · Empate' : '' ?>
                        </p>
                    <?php else: ?>
                        <p class="mb-0 text-muted"><?= $productsLoaded ? 'Sin unidades vendidas' : 'No disponible' ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<nav class="d-flex flex-wrap gap-2 mb-3 d-print-none" aria-label="Secciones del reporte">
    <a class="btn btn-sm btn-outline-primary" href="#ventas-empleados">Por empleado</a>
    <a class="btn btn-sm btn-outline-primary" href="#ventas-semana">Ventas del periodo</a>
    <a class="btn btn-sm btn-outline-primary" href="#productos-mes">Productos del periodo</a>
</nav>

<section class="modern-card mb-4" id="ventas-empleados" aria-labelledby="employees-title">
    <div class="p-3 border-bottom">
        <h2 class="h5 mb-1" id="employees-title">Ventas por empleado</h2>
        <p class="text-muted mb-0"><?= e($periodLabel) ?> · Solo ventas completadas</p>
    </div>
    <?php if (!$employeesLoaded): ?>
        <p class="alert alert-warning m-3" role="alert">No se pudieron cargar las ventas por empleado.</p>
    <?php elseif (!$employees): ?>
        <p class="text-muted p-3 mb-0">No hay empleados registrados.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Empleado</th>
                        <th scope="col" class="text-end">Ventas completadas</th>
                        <th scope="col" class="text-end">Unidades vendidas</th>
                        <th scope="col" class="text-end">Total vendido</th>
                        <th scope="col">Productos vendidos</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($employees as $index => $employee): ?>
                        <?php $detailsId = 'productos-empleado-' . $employee['id']; ?>
                        <tr<?= isset($leaders[$index]) ? ' class="table-success"' : '' ?>>
                            <th scope="row">
                                <?= e($employee['nombre']) ?>
                                <small class="d-block text-muted fw-normal">
                                    <?= e($employee['rol']) ?><?= $employee['estado'] !== 'ACTIVO' ? ' · Cuenta inactiva' : '' ?>
                                </small>
                            </th>
                            <td class="text-end"><?= number_format($employee['ventas']) ?></td>
                            <td class="text-end"><?= number_format($employee['unidades']) ?></td>
                            <td class="text-end text-nowrap fw-semibold">S/ <?= number_format($employee['centimos'] / 100, 2) ?></td>
                            <td>
                                <?php if ($employee['productos']): ?>
                                    <button class="btn btn-sm btn-outline-primary text-nowrap d-print-none" type="button"
                                        data-bs-toggle="collapse" data-bs-target="#<?= $detailsId ?>" aria-expanded="false" aria-controls="<?= $detailsId ?>">
                                        Ver productos<span class="visually-hidden"> de <?= e($employee['nombre']) ?></span>
                                    </button>
                                    <ul class="collapse d-print-block list-unstyled small mt-2 mb-0" id="<?= $detailsId ?>">
                                        <?php foreach ($employee['productos'] as $product): ?>
                                            <li class="d-flex justify-content-between gap-2 py-1">
                                                <span><?= e($product['nombre']) ?></span>
                                                <strong class="text-nowrap"><?= number_format($product['unidades']) ?> u.</strong>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span class="text-muted">Sin productos registrados</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light fw-semibold">
                    <tr>
                        <th scope="row">Total del periodo</th>
                        <td class="text-end"><?= number_format(array_sum(array_column($employees, 'ventas'))) ?></td>
                        <td class="text-end"><?= number_format(array_sum(array_column($employees, 'unidades'))) ?></td>
                        <td class="text-end text-nowrap">S/ <?= number_format(array_sum(array_column($employees, 'centimos')) / 100, 2) ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="modern-card mb-4" id="ventas-semana" aria-labelledby="sales-period-title">
    <div class="p-3 border-bottom">
        <h2 class="h5 mb-1" id="sales-period-title">Ventas del periodo</h2>
        <p class="text-muted mb-0"><?= e($periodLabel) ?></p>
    </div>
    <?php if (!$salesLoaded): ?>
        <p class="alert alert-warning m-3" role="alert">No se pudo cargar la lista de ventas.</p>
    <?php elseif (!$sales): ?>
        <p class="text-muted p-3 mb-0">No hay ventas registradas entre las fechas seleccionadas.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th scope="col">Fecha y hora</th><th scope="col">Comprobante</th><th scope="col">Cliente</th><th scope="col">Cajero</th><th scope="col">Medio de pago</th><th scope="col">Estado</th><th scope="col" class="text-end">Importe</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($sales as $sale): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(date('d/m/Y H:i', strtotime($sale['fecha_hora']))) ?></td>
                            <td class="text-nowrap"><a href="ticket.php?id=<?= (int) $sale['id_venta'] ?>"><?= e($sale['numero_comprobante']) ?></a></td>
                            <td><?= e($sale['cliente']) ?></td>
                            <td><?= e($sale['cajero']) ?></td>
                            <td><?= e($sale['medios_pago'] ?? 'Sin pago registrado') ?></td>
                            <td><?= e($sale['estado']) ?></td>
                            <td class="text-end text-nowrap">S/ <?= number_format($sale['total'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="modern-card" id="productos-mes" aria-labelledby="products-period-title">
    <div class="p-3 border-bottom">
        <h2 class="h5 mb-1" id="products-period-title">Productos más vendidos del periodo</h2>
        <p class="text-muted mb-0"><?= e($periodLabel) ?> · Unidades de ventas completadas</p>
    </div>
    <?php if (!$productsLoaded): ?>
        <p class="alert alert-warning m-3" role="alert">No se pudo cargar el ranking de productos.</p>
    <?php elseif (!$products): ?>
        <p class="text-muted p-3 mb-0">No hay productos vendidos en ventas completadas del periodo.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th scope="col">Puesto</th><th scope="col">Producto</th><th scope="col" class="text-end">Unidades vendidas</th></tr>
                </thead>
                <tbody>
                    <?php $rank = 0; $previousUnits = null; ?>
                    <?php foreach ($products as $index => $product): ?>
                        <?php
                        $units = (int) $product['unidades'];
                        if ($units !== $previousUnits) $rank = $index + 1;
                        $previousUnits = $units;
                        ?>
                        <tr<?= $rank === 1 ? ' class="table-success fw-semibold"' : '' ?>>
                            <td><?= $rank ?></td>
                            <td><?= e($product['nombre']) ?></td>
                            <td class="text-end"><?= number_format($units) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
