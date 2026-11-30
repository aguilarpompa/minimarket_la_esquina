<?php
require_once __DIR__ . '/session.php';
requireLogin();
require_once __DIR__ . '/../conexion.php';

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$userName = e($_SESSION['nombre'] ?? 'Usuario');
$userRole = e($_SESSION['rol'] ?? 'Cajero');
$userInitial = e(strtoupper(substr($_SESSION['nombre'] ?? 'Usuario', 0, 1)));
$operations = [
    'caja.php' => ['Caja', 'wallet'],
    'ventas.php' => ['Punto de venta', 'cash-register'],
    'historial.php' => [isAdmin() ? 'Historial de ventas' : 'Mis ventas', 'receipt'],
];
$modules = ['Operación' => $operations];
if (isAdmin()) {
    $modules = [
        'Operación' => ['dashboard.php' => ['Resumen', 'chart-pie']] + $operations + [
            'reportes.php' => ['Reportes de ventas', 'chart-column'],
        ],
        'Inventario' => [
            'compras.php' => ['Compras', 'cart-flatbed'],
            'historial_compras.php' => ['Historial de compras', 'file-invoice'],
            'productos.php' => ['Productos', 'boxes-stacked'],
            'kardex.php' => ['Kardex', 'clipboard-list'],
            'categorias.php' => ['Categorías', 'tags'],
        ],
        'Contactos' => [
            'clientes.php' => ['Clientes', 'users'],
            'proveedores.php' => ['Proveedores', 'truck'],
        ],
        'Administración' => [
            'facturacion.php' => ['Facturación SUNAT', 'file-invoice-dollar'],
            'usuarios.php' => ['Usuarios', 'user-gear'],
        ],
    ];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Minimarket A la Vuelta | Gestión comercial</title>
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
    
    <link rel="stylesheet" href="assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/fontawesome.min.css">
    <link rel="stylesheet" href="assets/css/a-la-vuelta.css">
    <?php if ($currentPage === 'dashboard.php'): ?>
        <script src="assets/vendor/chart.umd.min.js" defer></script>
    <?php endif; ?>
</head>
<body<?= in_array($currentPage, ['reportes.php', 'historial.php', 'historial_compras.php', 'kardex.php'], true) ? ' class="sales-report-page"' : '' ?>>

<div class="app-wrapper">
    <button type="button" class="sidebar-overlay" id="sidebarOverlay" aria-label="Cerrar menú" hidden></button>
    <!-- SIDEBAR -->
    <aside class="sidebar" id="appSidebar">
        <div class="sidebar-header">
            <img src="assets/img/logo-a-la-vuelta.png" width="2172" height="724" alt="Minimarket A la Vuelta" class="sidebar-logo-img">
            <span class="sidebar-brand-label">Gestión comercial</span>
        </div>

        <nav class="sidebar-menu" aria-label="Módulos del minimarket">
            <?php foreach ($modules as $group => $links): ?>
                <div class="menu-section-label"><?= e($group) ?></div>
                <?php foreach ($links as $page => [$label, $icon]): ?>
                    <a href="<?= e($page) ?>" class="nav-link-custom <?= $currentPage === $page ? 'active' : '' ?>"
                        <?= $currentPage === $page ? 'aria-current="page"' : '' ?>>
                        <i class="fa-solid fa-<?= e($icon) ?>" aria-hidden="true"></i>
                        <span><?= e($label) ?></span>
                        <?php if ($page === 'ventas.php'): ?><kbd class="pos-badge">F2</kbd><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="user-profile-badge">
                <div class="user-avatar"><?php echo $userInitial; ?></div>
                <div class="user-info">
                    <p class="user-name" title="<?php echo $userName; ?>"><?php echo $userName; ?></p>
                    <p class="user-role"><i class="fa-solid fa-circle-check text-success me-1"></i><?php echo $userRole; ?></p>
                </div>
                <form method="post" action="logout.php">
                    <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                    <button class="logout-btn" title="Cerrar sesión" aria-label="Cerrar sesión">
                        <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <!-- MAIN WRAPPER -->
    <div class="main-wrapper">
        <header class="top-navbar">
            <div class="left-controls">
                <button type="button" class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Abrir menú" aria-controls="appSidebar" aria-expanded="false">
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>
                <span class="section-label">Área de trabajo</span>
            </div>
            <?php if (!$db_error): ?>
                <div class="live-clock d-none d-md-flex">
                    <i class="fa-regular fa-clock" aria-hidden="true"></i>
                    <span id="currentDateTime"></span>
                </div>
            <?php endif; ?>
        </header>

        <main class="content-body" id="contenido">
        <?php if ($db_error): ?>
            <div class="alert alert-warning" role="alert">
                La base de datos no está disponible. Inicia MySQL y comprueba que la base
                <strong>bd_minimarket</strong> esté instalada.
            </div>
            <?php require __DIR__ . '/footer.php'; exit; ?>
        <?php endif; ?>
