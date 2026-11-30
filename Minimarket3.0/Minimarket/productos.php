<?php 
require_once __DIR__ . '/includes/session.php';
requireAdmin();
require_once __DIR__ . '/includes/kardex.php';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/product_photos.php'; 

$msg = '';
$msgType = '';

// PROCESAR GUARDAR / ACTUALIZAR PRODUCTO
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$validPost = $isPost && validFormToken($_POST['csrf'] ?? null);
if ($isPost && !$validPost) {
    $msg = 'El formulario venció. Vuelve a intentar desde esta página.';
    $msgType = 'danger';
}

if ($validPost && in_array($_POST['action'] ?? null, ['add', 'edit'], true)) {
    $action = $_POST['action'];
    $nom = is_string($_POST['nombre'] ?? null) ? trim($_POST['nombre']) : '';
    $pc = filter_var($_POST['precio_compra'] ?? null, FILTER_VALIDATE_FLOAT);
    $pv = filter_var($_POST['precio_venta'] ?? null, FILTER_VALIDATE_FLOAT);
    $st = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    $stm = filter_var($_POST['stock_minimo'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    $est = $_POST['estado'] ?? 'ACTIVO';
    $cat = (int) ($_POST['categoria'] ?? 0);
    $prov = (int) ($_POST['proveedor'] ?? 0);
    $bar = is_string($_POST['codigo_barra'] ?? null) ? trim($_POST['codigo_barra']) : '';
    $validProduct = $nom !== '' && $pc !== false && $pc !== null && is_finite($pc) && $pc >= 0
        && $pv !== false && $pv !== null && is_finite($pv) && $pv >= 0 && $st !== false && $st !== null
        && $stm !== false && $stm !== null && in_array($est, ['ACTIVO', 'INACTIVO'], true) && $cat > 0 && $prov > 0;

    if (!$validProduct) {
        $msg = 'Revisa el nombre, los precios y las cantidades enteras del producto.';
        $msgType = 'danger';
    } else {
        try {
            kardexEnsure($conexion);
            kardexBegin($conexion);
            $uid = (int) $_SESSION['id_usuario'];
            if ($action === 'add') {
                kardexStatement($conexion, 'INSERT INTO producto (nombre, precio_compra, precio_venta, stock, stock_minimo, estado, codigo_barra, CATEGORIA_id_categoria, PROVEEDOR_id_proveedor) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$nom, $pc, $pv, $st, $stm, $est, $bar, $cat, $prov]);
                $idProd = (int) $conexion->insert_id;
                kardexRecord($conexion, $idProd, 'APERTURA', 0, $st, $uid, 'Registro de producto',
                    'Stock inicial indicado al crear el producto.', 'APERTURA:' . $idProd);
                $msg = 'Producto registrado. Su saldo inicial quedó guardado en el Kardex.';
            } else {
                $idProd = (int) ($_POST['id_producto'] ?? 0);
                $previousStock = filter_var($_POST['stock_anterior'] ?? null, FILTER_VALIDATE_INT);
                $product = kardexStatement($conexion, 'SELECT stock FROM producto WHERE id_producto = ? FOR UPDATE', [$idProd])->get_result()->fetch_assoc();
                if (!$product || $previousStock === false || $previousStock === null) {
                    throw new DomainException('El producto ya no está disponible. Recarga el inventario.');
                }
                $before = (int) $product['stock'];
                // Si solo se editaron datos, conservar el stock que dejaron otras operaciones.
                $after = $st === $previousStock ? $before : $st;
                if ($st !== $previousStock && $before !== $previousStock) {
                    throw new DomainException('El stock cambió desde que abriste el inventario. Revisa la cantidad actual y vuelve a editar.');
                }
                kardexStatement($conexion, 'UPDATE producto SET nombre=?, precio_compra=?, precio_venta=?, stock=?, stock_minimo=?, estado=?, codigo_barra=?, CATEGORIA_id_categoria=?, PROVEEDOR_id_proveedor=? WHERE id_producto=?',
                    [$nom, $pc, $pv, $after, $stm, $est, $bar, $cat, $prov, $idProd]);
                if ($after !== $before) {
                    $reason = is_string($_POST['motivo_ajuste'] ?? null) ? trim($_POST['motivo_ajuste']) : '';
                    $reason = $reason !== '' ? $reason : 'Corrección de stock desde Productos.';
                    if (strlen($reason) > 255) {
                        throw new DomainException('Usa un motivo de ajuste más corto.');
                    }
                    kardexRecord($conexion, $idProd, $after > $before ? 'AJUSTE_ENTRADA' : 'AJUSTE_SALIDA', $before, $after,
                        $uid, 'Ajuste de inventario', $reason, 'AJUSTE:' . bin2hex(random_bytes(16)));
                }
                $msg = 'Producto actualizado. Los cambios de stock quedan registrados en el Kardex.';
            }
            kardexCommit($conexion);
            $msgType = 'success';
        } catch (Throwable $exception) {
            $conexion->rollback();
            error_log('Producto e inventario: ' . $exception->getMessage());
            $msg = $exception instanceof DomainException ? $exception->getMessage() : 'No se pudo guardar el producto y su movimiento de inventario. Revisa los datos e intenta nuevamente.';
            $msgType = 'danger';
        }
    }
}

if ($validPost && ($_POST['action'] ?? null) === 'photo') {
    $productId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$productId || !$conexion->begin_transaction()) {
        $msg = 'No se pudo seleccionar el producto para guardar su foto.';
        $msgType = 'danger';
    } else {
        try {
            $stmt = $conexion->prepare('SELECT id_producto FROM producto WHERE id_producto = ? FOR UPDATE');
            if (!$stmt || !stmtExecute($stmt, [$productId]) || !$stmt->get_result()->fetch_assoc()) {
                throw new DomainException('El producto seleccionado no está disponible.');
            }
            saveProductPhoto($productId, $_FILES['foto'] ?? []);
            $msg = 'Foto guardada. Ya aparece en el catálogo y en el Punto de venta.';
            $msgType = 'success';
        } catch (DomainException $exception) {
            $msg = $exception->getMessage();
            $msgType = 'danger';
        } finally {
            // La transacción solo mantiene bloqueado el producto durante la carga.
            $conexion->rollback();
        }
    }
}

// PROCESAR ELIMINAR PRODUCTO
if ($validPost && ($_POST['action'] ?? null) === 'delete') {
    $idDel = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($idDel && $conexion->query("DELETE FROM producto WHERE id_producto = $idDel") && $conexion->affected_rows === 1) {
        $photoPath = productPhotoPath($idDel);
        if (is_file($photoPath)) @unlink($photoPath);
        $msg = 'Producto eliminado correctamente.';
        $msgType = 'warning';
    } else {
        $msg = 'El producto tiene movimientos asociados. Puedes editarlo y marcarlo como INACTIVO para conservar su historial.';
        $msgType = 'danger';
    }
}

// OBTENER CATEGORÍAS Y PROVEEDORES PARA FORMULARIO
$catList = [];
$cRes = @$conexion->query("SELECT * FROM categoria ORDER BY nombre ASC");
if ($cRes) while ($r = $cRes->fetch_assoc()) $catList[] = $r;

$provList = [];
$pRes = @$conexion->query("SELECT * FROM proveedor ORDER BY razon_social ASC");
if ($pRes) while ($r = $pRes->fetch_assoc()) $provList[] = $r;

// OBTENER PRODUCTOS
$productosList = [];
$sql = "SELECT p.*, c.nombre as categoria_nombre, pr.razon_social as proveedor_nombre 
        FROM producto p 
        LEFT JOIN categoria c ON p.CATEGORIA_id_categoria = c.id_categoria 
        LEFT JOIN proveedor pr ON p.PROVEEDOR_id_proveedor = pr.id_proveedor 
        ORDER BY p.id_producto DESC";
$resProd = @$conexion->query($sql);
if ($resProd) while ($r = $resProd->fetch_assoc()) $productosList[] = $r;
?>

<header class="module-heading">
    <div>
        <span class="section-label">Inventario</span>
        <h1>Productos del minimarket</h1>
        <p class="text-muted small mb-0">Control integral de inventario, precios de venta, costos y alertas de stock.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-primary" href="kardex.php"><i class="fa-solid fa-clipboard-list me-1"></i> Kardex</a>
        <button type="button" class="btn btn-brand-primary" data-bs-toggle="modal" data-bs-target="#newProductModal">
            <i class="fa-solid fa-plus me-1"></i> Registrar Producto
        </button>
    </div>
</header>

<?php if(!empty($msg)): ?>
    <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="alert">
        <i class="fa-solid <?php echo ($msgType==='success')?'fa-circle-check':'fa-triangle-exclamation'; ?> fs-5"></i>
        <div><?php echo htmlspecialchars($msg); ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- FILTROS Y BÚSQUEDA RÁPIDA -->
<div class="modern-card p-3 mb-4">
    <div class="row g-2 align-items-center">
        <div class="col-md-5">
            <div class="input-icon-group">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="tableSearchInput" class="form-control" placeholder="Buscar por nombre, código de barras o proveedor...">
            </div>
        </div>
        <div class="col-md-3">
            <select id="filterCategorySelect" class="form-select">
                <option value="">Todas las Categorías</option>
                <?php foreach($catList as $c): ?>
                    <option value="<?php echo htmlspecialchars($c['nombre']); ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4 text-md-end text-muted small">
            Mostrando <strong id="productCount"><?php echo count($productosList); ?></strong> productos en catálogo
        </div>
    </div>
</div>

<!-- TABLA PRINCIPAL DE PRODUCTOS -->
<div class="modern-card overflow-hidden">
    <div class="table-responsive">
        <table class="table custom-table" id="productsTable">
            <thead>
                <tr>
                    <th>Producto</th>
                    <th>Categoría</th>
                    <th>P. Compra</th>
                    <th>P. Venta</th>
                    <th>Margen</th>
                    <th>Stock</th>
                    <th>Estado</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if(empty($productosList)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">
                            <i class="fa-solid fa-box-open fs-2 mb-2 d-block text-black-50"></i>
                            No hay productos registrados aún. ¡Registra el primero usando el botón superior!
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach($productosList as $p): 
                        $margin = ($p['precio_compra'] > 0) ? (($p['precio_venta'] - $p['precio_compra']) / $p['precio_compra']) * 100 : 0;
                        $isLowStock = ($p['stock'] <= $p['stock_minimo']);
                        $isOutOfStock = ($p['stock'] <= 0);
                        $photoUrl = productPhotoUrl($p);
                    ?>
                        <tr class="product-row" 
                            data-search="<?= e(strtolower($p['nombre'] . ' ' . ($p['codigo_barra'] ?? '') . ' ' . ($p['proveedor_nombre'] ?? ''))) ?>"
                            data-cat="<?php echo htmlspecialchars($p['categoria_nombre'] ?? ''); ?>">
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="product-thumb">
                                        <?php if ($photoUrl): ?>
                                            <img src="<?= e($photoUrl) ?>" alt="" loading="lazy" width="48" height="48">
                                        <?php else: ?>
                                            <i class="fa-regular fa-image" role="img" aria-label="Sin foto"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($p['nombre']); ?></div>
                                        <div class="text-muted small" style="font-size: 0.72rem;">
                                            <?php if(!empty($p['codigo_barra'])): ?>
                                                <span class="badge bg-light text-dark border me-1"><i class="fa-solid fa-barcode me-1"></i><?= e($p['codigo_barra']) ?></span>
                                            <?php endif; ?>
                                            <span>Prov: <?php echo htmlspecialchars($p['proveedor_nombre'] ?? 'Sin prov.'); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-light text-muted border text-uppercase" style="font-size: 0.7rem;">
                                    <?php echo htmlspecialchars($p['categoria_nombre'] ?? 'General'); ?>
                                </span>
                            </td>
                            <td><span class="text-muted">S/ <?php echo number_format($p['precio_compra'], 2); ?></span></td>
                            <td><strong class="text-dark">S/ <?php echo number_format($p['precio_venta'], 2); ?></strong></td>
                            <td>
                                <span class="badge-custom <?php echo ($margin >= 20) ? 'badge-success-soft' : 'badge-warning-soft'; ?>">
                                    +<?php echo round($margin); ?>%
                                </span>
                            </td>
                            <td>
                                <?php if($isOutOfStock): ?>
                                    <span class="badge bg-danger text-white">Agotado (0)</span>
                                <?php elseif($isLowStock): ?>
                                    <span class="badge bg-warning text-dark" title="Mínimo: <?php echo $p['stock_minimo']; ?>">
                                        <i class="fa-solid fa-triangle-exclamation me-1"></i> <?php echo $p['stock']; ?> unid.
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                        <?php echo $p['stock']; ?> unid.
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if(strtoupper($p['estado']) === 'ACTIVO'): ?>
                                    <span class="badge-custom badge-success-soft">Activo</span>
                                <?php else: ?>
                                    <span class="badge-custom badge-neutral-soft">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-light border me-1" href="kardex.php?producto=<?= (int) $p['id_producto'] ?>" title="Ver Kardex" aria-label="Ver Kardex de <?= e($p['nombre']) ?>">
                                    <i class="fa-solid fa-clipboard-list text-primary" aria-hidden="true"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-light border me-1" data-bs-toggle="modal" data-bs-target="#productPhotoModal"
                                        data-product-id="<?= (int) $p['id_producto'] ?>" data-product-name="<?= e($p['nombre']) ?>"
                                        title="Cambiar foto" aria-label="Cambiar foto de <?= e($p['nombre']) ?>">
                                    <i class="fa-regular fa-image text-primary" aria-hidden="true"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-light border me-1" 
                                        onclick="openEditProduct(<?php echo htmlspecialchars(json_encode($p)); ?>)" title="Editar">
                                    <i class="fa-regular fa-pen-to-square text-primary"></i>
                                </button>
                                <form method="post" class="d-inline delete-record" data-item="<?= e($p['nombre']) ?>">
                                    <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $p['id_producto'] ?>">
                                    <button type="submit" class="btn btn-sm btn-light border text-danger" aria-label="Eliminar">
                                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL: REGISTRAR NUEVO PRODUCTO -->
<div class="modal fade" id="newProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-dark text-white border-0 py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fa-solid fa-box-open text-primary me-2"></i> Registrar Nuevo Producto
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="productos.php">
                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                <input type="hidden" name="action" value="add">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold text-muted">Nombre del Producto *</label>
                            <input type="text" name="nombre" class="form-control" placeholder="Ej: Arroz Costeño Extra 1kg" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-muted">Código de Barras</label>
                            <input type="text" name="codigo_barra" class="form-control" placeholder="Ej: 7750123456781">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">Categoría *</label>
                            <select name="categoria" class="form-select" required>
                                <option value="">- Seleccione una Categoría -</option>
                                <?php foreach($catList as $c): ?>
                                    <option value="<?php echo $c['id_categoria']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">Proveedor *</label>
                            <select name="proveedor" class="form-select" required>
                                <option value="">- Seleccione un Proveedor -</option>
                                <?php foreach($provList as $pr): ?>
                                    <option value="<?php echo $pr['id_proveedor']; ?>"><?php echo htmlspecialchars($pr['razon_social']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted">Precio de Compra (S/) *</label>
                            <input type="number" step="0.01" name="precio_compra" class="form-control" placeholder="0.00" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted">Precio de Venta (S/) *</label>
                            <input type="number" step="0.01" name="precio_venta" class="form-control fw-bold text-success" placeholder="0.00" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted">Stock Inicial *</label>
                            <input type="number" name="stock" min="0" max="2147483647" step="1" class="form-control" placeholder="0" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted">Stock Mínimo *</label>
                            <input type="number" name="stock_minimo" min="0" max="2147483647" step="1" class="form-control" value="5" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">Estado</label>
                            <select name="estado" class="form-select">
                                <option value="ACTIVO" selected>ACTIVO</option>
                                <option value="INACTIVO">INACTIVO</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-brand-primary px-4">
                        <i class="fa-solid fa-save me-1"></i> Guardar Producto
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDITAR PRODUCTO -->
<div class="modal fade" id="editProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-primary text-white border-0 py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fa-regular fa-pen-to-square me-2"></i> Editar Producto
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="productos.php">
                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id_producto" id="edit_id_producto">
                <input type="hidden" name="stock_anterior" id="edit_stock_anterior">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold text-muted">Nombre del Producto *</label>
                            <input type="text" name="nombre" id="edit_nombre" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-muted">Código de Barras</label>
                            <input type="text" name="codigo_barra" id="edit_codigo_barra" class="form-control">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">Categoría *</label>
                            <select name="categoria" id="edit_categoria" class="form-select" required>
                                <?php foreach($catList as $c): ?>
                                    <option value="<?php echo $c['id_categoria']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">Proveedor *</label>
                            <select name="proveedor" id="edit_proveedor" class="form-select" required>
                                <?php foreach($provList as $pr): ?>
                                    <option value="<?php echo $pr['id_proveedor']; ?>"><?php echo htmlspecialchars($pr['razon_social']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted">Precio de Compra (S/) *</label>
                            <input type="number" step="0.01" name="precio_compra" id="edit_precio_compra" class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted">Precio de Venta (S/) *</label>
                            <input type="number" step="0.01" name="precio_venta" id="edit_precio_venta" class="form-control fw-bold text-success" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted">Stock *</label>
                            <input type="number" name="stock" id="edit_stock" min="0" max="2147483647" step="1" class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted">Stock Mínimo *</label>
                            <input type="number" name="stock_minimo" id="edit_stock_minimo" min="0" max="2147483647" step="1" class="form-control" required>
                        </div>

                        <div class="col-12">
                            <label for="edit_motivo_ajuste" class="form-label small fw-semibold text-muted">Motivo del ajuste de stock (opcional)</label>
                            <input name="motivo_ajuste" id="edit_motivo_ajuste" class="form-control" maxlength="180" placeholder="Ej.: corrección de inventario o producto dañado">
                            <div class="form-text">Si cambias el stock, la diferencia se registra en el Kardex con tu usuario.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">Estado</label>
                            <select name="estado" id="edit_estado" class="form-select">
                                <option value="ACTIVO">ACTIVO</option>
                                <option value="INACTIVO">INACTIVO</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-brand-primary px-4">
                        <i class="fa-solid fa-save me-1"></i> Actualizar Cambios
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="productPhotoModal" tabindex="-1" aria-labelledby="productPhotoTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="productos.php" enctype="multipart/form-data">
            <div class="modal-header">
                <h2 class="modal-title h5" id="productPhotoTitle">Foto del producto</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                <input type="hidden" name="action" value="photo">
                <input type="hidden" name="id" id="photoProductId">
                <p class="fw-semibold mb-2" id="photoProductName"></p>
                <label class="form-label" for="photoProductFile">Selecciona una foto</label>
                <input class="form-control" type="file" name="foto" id="photoProductFile" accept="image/jpeg,image/png,image/webp" aria-describedby="photoFormats" required>
                <div class="form-text" id="photoFormats">JPG, PNG o WebP. Máximo 2 MB.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-brand-primary">Guardar foto</button>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('productPhotoModal').addEventListener('show.bs.modal', event => {
    const product = event.relatedTarget.dataset;
    document.getElementById('photoProductId').value = product.productId;
    document.getElementById('photoProductName').textContent = product.productName;
    document.getElementById('photoProductFile').value = '';
});

let editModalObj = null;

document.addEventListener('DOMContentLoaded', () => {
    editModalObj = new bootstrap.Modal(document.getElementById('editProductModal'));

    const searchInput = document.getElementById('tableSearchInput');
    const catSelect = document.getElementById('filterCategorySelect');

    function filterTable() {
        const query = searchInput.value.toLowerCase().trim();
        const selectedCat = catSelect.value.toLowerCase().trim();
        const rows = document.querySelectorAll('.product-row');
        let count = 0;

        rows.forEach(row => {
            const searchData = row.getAttribute('data-search') || '';
            const catData = (row.getAttribute('data-cat') || '').toLowerCase();

            const matchesSearch = !query || searchData.includes(query);
            const matchesCat = !selectedCat || catData === selectedCat;

            if (matchesSearch && matchesCat) {
                row.style.display = '';
                count++;
            } else {
                row.style.display = 'none';
            }
        });
        document.getElementById('productCount').textContent = count;
    }

    searchInput.addEventListener('input', filterTable);
    catSelect.addEventListener('change', filterTable);
});

function openEditProduct(p) {
    document.getElementById('edit_id_producto').value = p.id_producto;
    document.getElementById('edit_nombre').value = p.nombre;
    document.getElementById('edit_codigo_barra').value = p.codigo_barra || '';
    document.getElementById('edit_categoria').value = p.CATEGORIA_id_categoria;
    document.getElementById('edit_proveedor').value = p.PROVEEDOR_id_proveedor;
    document.getElementById('edit_precio_compra').value = p.precio_compra;
    document.getElementById('edit_precio_venta').value = p.precio_venta;
    document.getElementById('edit_stock').value = p.stock;
    document.getElementById('edit_stock_anterior').value = p.stock;
    document.getElementById('edit_motivo_ajuste').value = '';
    document.getElementById('edit_stock_minimo').value = p.stock_minimo;
    document.getElementById('edit_estado').value = p.estado;

    editModalObj.show();
}
</script>

<?php include 'includes/footer.php'; ?>
