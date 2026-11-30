<?php 
require_once __DIR__ . '/includes/session.php';
requireAdmin();
require __DIR__ . '/includes/header.php'; 

$msg = '';
$msgType = '';

// PROCESAR GUARDAR / ACTUALIZAR CATEGORÍA
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$validPost = $isPost && validFormToken($_POST['csrf'] ?? null);
if ($isPost && !$validPost) {
    $msg = 'El formulario venció. Vuelve a intentar desde esta página.';
    $msgType = 'danger';
}

if ($validPost && in_array($_POST['action'] ?? null, ['add', 'edit'], true)) {
    $action = $_POST['action'] ?? 'add';
    $nombre = trim($_POST['nombre']);

    if (!empty($nombre)) {
        if ($action === 'add') {
            $stmt = $conexion->prepare("INSERT INTO categoria (nombre) VALUES (?)");
            if ($stmt) {
                $stmt->bind_param("s", $nombre);
                if ($stmt->execute()) {
                    $msg = 'Categoría registrada exitosamente.';
                    $msgType = 'success';
                } else {
                    $msg = 'Error al registrar categoría: ' . $conexion->error;
                    $msgType = 'danger';
                }
                $stmt->close();
            }
        } else if ($action === 'edit') {
            $idCat = intval($_POST['id_categoria']);
            $stmt = $conexion->prepare("UPDATE categoria SET nombre=? WHERE id_categoria=?");
            if ($stmt) {
                $stmt->bind_param("si", $nombre, $idCat);
                if ($stmt->execute()) {
                    $msg = 'Categoría actualizada exitosamente.';
                    $msgType = 'success';
                } else {
                    $msg = 'Error al actualizar categoría: ' . $conexion->error;
                    $msgType = 'danger';
                }
                $stmt->close();
            }
        }
    }
}

// PROCESAR ELIMINAR CATEGORÍA
if ($validPost && ($_POST['action'] ?? null) === 'delete') {
    $idDel = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($idDel && $conexion->query("DELETE FROM categoria WHERE id_categoria = $idDel") && $conexion->affected_rows === 1) {
        $msg = 'Categoría eliminada correctamente.';
        $msgType = 'warning';
    } else {
        $msg = 'No se puede eliminar la categoría porque tiene productos asociados.';
        $msgType = 'danger';
    }
}

// OBTENER CATEGORÍAS CON CONTEO DE PRODUCTOS
$categoriasList = [];
$res = @$conexion->query("SELECT c.*, (SELECT COUNT(*) FROM producto WHERE CATEGORIA_id_categoria = c.id_categoria) as total_productos 
                         FROM categoria c ORDER BY c.id_categoria ASC");
if ($res) while ($r = $res->fetch_assoc()) $categoriasList[] = $r;
?>

<header class="module-heading">
    <div>
        <span class="section-label">Inventario</span>
        <h1>Categorías de productos</h1>
        <p class="text-muted small mb-0">Organización del catálogo comercial en secciones para búsqueda rápida en el POS.</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-brand-primary" data-bs-toggle="modal" data-bs-target="#newCategoryModal">
            <i class="fa-solid fa-plus me-1"></i> Nueva Categoría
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

<!-- LISTADO DE CATEGORÍAS EN CARDS Y TABLA -->
<div class="row g-4">
    <div class="col-lg-8">
        <div class="modern-card overflow-hidden">
            <div class="p-3 border-bottom bg-light d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="fa-solid fa-tags text-primary me-2"></i> Listado de Categorías
                </h6>
                <span class="badge bg-white text-dark border"><?php echo count($categoriasList); ?> categorías</span>
            </div>
            <div class="table-responsive">
                <table class="table custom-table mb-0">
                    <thead>
                        <tr>
                            <th style="width: 80px;">ID</th>
                            <th>Nombre de Categoría</th>
                            <th>Productos Vinculados</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($categoriasList)): ?>
                            <tr>
                                <td colspan="4" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-folder-open fs-2 mb-2 d-block text-black-50"></i>
                                    No hay categorías registradas aún.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($categoriasList as $cat): ?>
                                <tr>
                                    <td><span class="text-muted small">#<?php echo $cat['id_categoria']; ?></span></td>
                                    <td>
                                        <div class="fw-bold text-dark d-flex align-items-center gap-2">
                                            <div class="stat-icon primary" style="width: 32px; height: 32px; font-size: 0.9rem; border-radius: 8px;">
                                                <i class="fa-solid fa-layer-group"></i>
                                            </div>
                                            <span><?php echo htmlspecialchars($cat['nombre']); ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border">
                                            <?php echo $cat['total_productos']; ?> productos
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-light border me-1" 
                                                onclick="openEditCategory(<?php echo $cat['id_categoria']; ?>, <?= e(json_encode($cat['nombre'])) ?>)" title="Editar">
                                            <i class="fa-regular fa-pen-to-square text-primary"></i>
                                        </button>
                                        <form method="post" class="d-inline delete-record" data-item="<?= e($cat['nombre']) ?>">
                                    <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $cat['id_categoria'] ?>">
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
    </div>

    <!-- TARJETA LATERAL INFORMATIVA -->
    <div class="col-lg-4">
        <div class="modern-card p-4">
            <h6 class="fw-bold text-dark mb-3">
                <i class="fa-solid fa-lightbulb text-warning me-2"></i> Organización Eficiente
            </h6>
            <p class="text-muted small">
                Las categorías creadas aquí aparecen automáticamente como filtros rápidos en la pantalla del <strong>Punto de Venta (POS)</strong>.
            </p>
            <div class="p-3 bg-light rounded-3 border mb-3">
                <div class="small fw-semibold text-dark mb-1">Categorías recomendadas:</div>
                <ul class="text-muted small mb-0 ps-3">
                    <li>Abarrotes y Granos</li>
                    <li>Lácteos y Refrigerados</li>
                    <li>Bebidas, Gaseosas y Licores</li>
                    <li>Snacks, Golosinas y Galletas</li>
                    <li>Limpieza del Hogar</li>
                    <li>Aseo y Cuidado Personal</li>
                </ul>
            </div>
            <button type="button" class="btn btn-brand-primary w-100" data-bs-toggle="modal" data-bs-target="#newCategoryModal">
                <i class="fa-solid fa-plus me-1"></i> Agregar Categoría Rápida
            </button>
        </div>
    </div>
</div>

<!-- MODAL: REGISTRAR NUEVA CATEGORÍA -->
<div class="modal fade" id="newCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-dark text-white border-0 py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fa-solid fa-tags text-primary me-2"></i> Nueva Categoría
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="categorias.php">
                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                <input type="hidden" name="action" value="add">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-muted">Nombre de la Categoría *</label>
                        <input type="text" name="nombre" class="form-control form-control-lg fs-6" placeholder="Ej: Bebidas y Aguas" required autofocus>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-brand-primary px-4">
                        <i class="fa-solid fa-save me-1"></i> Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDITAR CATEGORÍA -->
<div class="modal fade" id="editCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-primary text-white border-0 py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fa-regular fa-pen-to-square me-2"></i> Editar Categoría
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="categorias.php">
                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id_categoria" id="edit_id_categoria">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-muted">Nombre de la Categoría *</label>
                        <input type="text" name="nombre" id="edit_nombre_cat" class="form-control form-control-lg fs-6" required>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-brand-primary px-4">
                        <i class="fa-solid fa-save me-1"></i> Actualizar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let editCatModalObj = null;

document.addEventListener('DOMContentLoaded', () => {
    editCatModalObj = new bootstrap.Modal(document.getElementById('editCategoryModal'));
});

function openEditCategory(id, name) {
    document.getElementById('edit_id_categoria').value = id;
    document.getElementById('edit_nombre_cat').value = name;
    editCatModalObj.show();
}
</script>

<?php include 'includes/footer.php'; ?>
