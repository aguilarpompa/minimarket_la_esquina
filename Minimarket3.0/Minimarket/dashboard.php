<?php 
require_once __DIR__ . '/includes/session.php';
requireAdmin();
require __DIR__ . '/includes/header.php'; 

// Obtener métricas reales con protección contra errores
$totalVentasMonto = 0;
$totalVentasCant = 0;
$totalProductos = 0;
$totalStockBajo = 0;
$totalClientes = 0;
$ultimasVentas = [];
$productosBajoStock = [];
$ventasPorDia = [];
$hoy = new DateTimeImmutable('today');
$inicioMes = $hoy->modify('first day of this month');
$manana = $hoy->modify('+1 day');
for ($dia = $inicioMes; $dia < $manana; $dia = $dia->modify('+1 day')) {
    $ventasPorDia[$dia->format('Y-m-d')] = 0;
}

if (empty($db_error) && isset($conexion)) {
    $qTrend = $conexion->prepare("SELECT DATE(fecha_hora) AS dia, SUM(total) AS monto FROM venta
        WHERE estado = 'Completada' AND fecha_hora >= ? AND fecha_hora < ?
        GROUP BY DATE(fecha_hora)");
    if ($qTrend && stmtExecute($qTrend, [$inicioMes->format('Y-m-d H:i:s'), $manana->format('Y-m-d H:i:s')])) {
        foreach ($qTrend->get_result() as $row) {
            if (isset($ventasPorDia[$row['dia']])) {
                $ventasPorDia[$row['dia']] = (float) $row['monto'];
            }
        }
    }

    // 1. Ventas
    $qVentas = @$conexion->query("SELECT COUNT(*) as cant, COALESCE(SUM(total), 0) as total_monto FROM venta WHERE estado = 'Completada'");
    if ($qVentas && $row = $qVentas->fetch_assoc()) {
        $totalVentasCant = $row['cant'];
        $totalVentasMonto = $row['total_monto'];
    }

    // 2. Productos
    $qProd = @$conexion->query("SELECT COUNT(*) as cant FROM producto WHERE estado = 'ACTIVO'");
    if ($qProd && $row = $qProd->fetch_assoc()) {
        $totalProductos = $row['cant'];
    }

    // 3. Stock Bajo
    $qStock = @$conexion->query("SELECT COUNT(*) as cant FROM producto WHERE stock <= stock_minimo AND estado = 'ACTIVO'");
    if ($qStock && $row = $qStock->fetch_assoc()) {
        $totalStockBajo = $row['cant'];
    }

    // 4. Clientes
    $qCli = @$conexion->query("SELECT COUNT(*) as cant FROM cliente");
    if ($qCli && $row = $qCli->fetch_assoc()) {
        $totalClientes = $row['cant'];
    }

    // 5. Lista productos en stock bajo
    $qListStock = @$conexion->query("SELECT id_producto, nombre, stock, stock_minimo, precio_venta FROM producto WHERE stock <= stock_minimo AND estado = 'ACTIVO' ORDER BY stock ASC LIMIT 5");
    if ($qListStock) {
        while ($r = $qListStock->fetch_assoc()) {
            $productosBajoStock[] = $r;
        }
    }

    // 6. Últimas ventas
    $qLastVentas = @$conexion->query("SELECT v.id_venta, v.numero_comprobante, v.tipo_comprobante, v.fecha_hora, v.total, c.nombre as cliente 
                                      FROM venta v 
                                      LEFT JOIN cliente c ON v.CLIENTE_id_cliente = c.id_cliente 
                                      ORDER BY v.id_venta DESC LIMIT 5");
    if ($qLastVentas) {
        while ($r = $qLastVentas->fetch_assoc()) {
            $ultimasVentas[] = $r;
        }
    }
}
?>

<header class="module-heading dashboard-heading">
    <div>
        <span class="section-label">Operación diaria</span>
        <h1>Resumen del minimarket</h1>
        <p>Consulta tus ventas, el inventario y los productos por reponer.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="caja.php" class="btn btn-brand-accent">
            <i class="fa-solid fa-cash-register me-1"></i> Apertura y cierre de caja
        </a>
        <a href="productos.php" class="btn btn-outline-light">
            <i class="fa-solid fa-boxes-stacked me-1"></i> Ver inventario
        </a>
    </div>
</header>

<!-- 4 KPI STATS CARDS -->
<div class="row g-3 mb-4">
    <!-- Card 1: Ventas -->
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card h-100">
            <div class="stat-icon success">
                <i class="fa-solid fa-hand-holding-dollar"></i>
            </div>
            <div>
                <div class="stat-title">Ventas Totales</div>
                <div class="stat-value text-dark">S/ <?php echo number_format($totalVentasMonto, 2); ?></div>
                <div class="stat-subtitle text-muted">
                    <span class="text-success fw-semibold"><i class="fa-solid fa-check"></i> <?php echo $totalVentasCant; ?></span> operaciones
                </div>
            </div>
        </div>
    </div>

    <!-- Card 2: Productos -->
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card stat-card-products h-100">
            <div class="stat-icon primary">
                <i class="fa-solid fa-boxes-stacked"></i>
            </div>
            <div>
                <div class="stat-title">Productos Activos</div>
                <div class="stat-value text-dark"><?php echo $totalProductos; ?></div>
                <div class="stat-subtitle text-muted">En catálogo disponible</div>
            </div>
        </div>
    </div>

    <!-- Card 3: Stock Crítico -->
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card stat-card-stock h-100">
            <div class="stat-icon <?php echo ($totalStockBajo > 0) ? 'warning' : 'info'; ?>">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>
            <div>
                <div class="stat-title">Alertas de Stock</div>
                <div class="stat-value <?php echo ($totalStockBajo > 0) ? 'text-danger' : 'text-success'; ?>">
                    <?php echo $totalStockBajo; ?>
                </div>
                <div class="stat-subtitle text-muted">
                    <?php echo ($totalStockBajo > 0) ? 'Requieren reposición' : 'Stock en niveles óptimos'; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 4: Clientes -->
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card stat-card-clients h-100">
            <div class="stat-icon info">
                <i class="fa-solid fa-users"></i>
            </div>
            <div>
                <div class="stat-title">Clientes Registrados</div>
                <div class="stat-value text-dark"><?php echo $totalClientes; ?></div>
                <div class="stat-subtitle text-muted">Base de clientes activa</div>
            </div>
        </div>
    </div>
</div>

<!-- MAIN CHARTS & SHORTCUTS ROW -->
<div class="row g-4 mb-4">
    <!-- Left Column: Visual Sales Chart & Quick Hub -->
    <div class="col-lg-8">
        <!-- Sales Graphic Card -->
        <div class="modern-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="fw-bold mb-0">Rendimiento mensual de ventas</h5>
                    <span class="text-muted small">Ventas completadas del <?= e($inicioMes->format('d/m/Y')) ?> al <?= e($hoy->format('d/m/Y')) ?></span>
                </div>
                <span class="badge-custom badge-success-soft text-nowrap">
                    <i class="fa-regular fa-calendar" aria-hidden="true"></i> Este mes
                </span>
            </div>
            <div class="dashboard-trend">
                <canvas id="salesTrendChart"></canvas>
            </div>
        </div>

        <!-- Quick Access Shortcuts Grid -->
        <div class="row g-3">
            <div class="col-md-6">
                <a href="ventas.php" class="text-decoration-none d-block h-100">
                    <div class="modern-card h-100 p-3 d-flex align-items-center gap-3" style="border-inline-start: 4px solid var(--accent);">
                        <div class="stat-icon success">
                            <i class="fa-solid fa-barcode fs-5"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold text-dark mb-1">Caja rápida</h6>
                            <p class="text-muted small mb-0">Registra ventas con el lector de códigos</p>
                        </div>
                    </div>
                </a>
            </div>

            <div class="col-md-6">
                <a href="productos.php" class="text-decoration-none d-block h-100">
                    <div class="modern-card h-100 p-3 d-flex align-items-center gap-3" style="border-inline-start: 4px solid #5aadef;">
                        <div class="stat-icon primary">
                            <i class="fa-solid fa-dolly fs-5"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold text-dark mb-1">Inventario y precios</h6>
                            <p class="text-muted small mb-0">Gestiona precios, costos y categorías</p>
                        </div>
                    </div>
                </a>
            </div>
        </div>
    </div>

    <!-- Right Column: Stock Alerts & Recent Transactions -->
    <div class="col-lg-4">
        <!-- Stock Low Widget -->
        <div class="modern-card p-3 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="fa-solid fa-bell text-warning me-1"></i> Stock Bajo o Crítico
                </h6>
                <a href="productos.php" class="small text-decoration-none fw-semibold">Ver todos</a>
            </div>

            <?php if(empty($productosBajoStock)): ?>
                <div class="text-center py-4 text-muted">
                    <i class="fa-regular fa-circle-check fs-1 text-success mb-2"></i>
                    <p class="small mb-0">¡Excelente! No hay productos con stock crítico en este momento.</p>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach($productosBajoStock as $item): ?>
                        <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-semibold text-dark small"><?php echo htmlspecialchars($item['nombre']); ?></div>
                                <span class="text-muted" style="font-size: 0.72rem;">Min: <?php echo $item['stock_minimo']; ?> unid.</span>
                            </div>
                            <div class="text-end">
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 small fw-bold">
                                    Quedan: <?php echo $item['stock']; ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Recent Transactions Widget -->
        <div class="modern-card p-3">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="fa-solid fa-clock-rotate-left text-primary me-1"></i> Ventas Recientes
                </h6>
                <a href="historial.php" class="small text-decoration-none fw-semibold">Ver historial</a>
            </div>

            <?php if(empty($ultimasVentas)): ?>
                <div class="text-center py-4 text-muted">
                    <i class="fa-solid fa-receipt fs-2 text-muted mb-2"></i>
                    <p class="small mb-0">No se registran ventas recientes todavía.</p>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach($ultimasVentas as $v): ?>
                        <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-semibold text-dark small">
                                    <a class="badge bg-light text-primary border text-decoration-none" href="ticket.php?id=<?= (int) $v['id_venta'] ?>"><?= e($v['numero_comprobante']) ?></a>
                                </div>
                                <span class="text-muted" style="font-size: 0.72rem;">
                                    <?php echo htmlspecialchars($v['cliente'] ?? 'Cliente General'); ?>
                                </span>
                            </div>
                            <div class="text-end">
                                <div class="fw-bold text-success small">S/ <?php echo number_format($v['total'], 2); ?></div>
                                <span class="text-muted" style="font-size: 0.7rem;">
                                    <?php echo date('d/m H:i', strtotime($v['fecha_hora'])); ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // Configurar Chart.js
    const ctx = document.getElementById('salesTrendChart');
    if (ctx && typeof Chart !== 'undefined') {
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?= json_encode(array_map(fn($date) => date('d/m', strtotime($date)), array_keys($ventasPorDia))) ?>,
                datasets: [{
                    label: 'Ventas (S/)',
                    data: <?= json_encode(array_values($ventasPorDia)) ?>,
                    borderColor: '#007a70',
                    backgroundColor: 'rgba(0, 164, 145, .14)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.35,
                    pointBackgroundColor: '#ffbd54',
                    pointBorderColor: '#007a70',
                    pointBorderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#e2efee' },
                        ticks: {
                            callback: function(value) { return 'S/ ' + value; }
                        }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { maxRotation: 0 }
                    }
                }
            }
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>
