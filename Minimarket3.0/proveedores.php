<?php 
require_once __DIR__ . '/includes/session.php';
requireAdmin();
require __DIR__ . '/includes/header.php'; 

$msg = '';
$msgType = '';

// PROCESAR GUARDAR / ACTUALIZAR PROVEEDOR
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$validPost = $isPost && validFormToken($_POST['csrf'] ?? null);
if ($isPost && !$validPost) {
    $msg = 'El formulario venció. Vuelve a intentar desde esta página.';
    $msgType = 'danger';
}

if ($validPost && in_array($_POST['action'] ?? null, ['add', 'edit'], true)) {
    $action = $_POST['action'] ?? 'add';
    $ruc = trim($_POST['ruc']);
    $rs = trim($_POST['razon_social']);
    $tel = trim($_POST['telefono']);
    $dir = trim($_POST['direccion']);

    if ($action === 'add') {
        $stmt = $conexion->prepare("INSERT INTO proveedor (ruc, razon_social, telefono, direccion) VALUES (?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("ssss", $ruc, $rs, $tel, $dir);
            if ($stmt->execute()) {
                $msg = 'Proveedor registrado exitosamente.';
                $msgType = 'success';
            } else {
                $msg = 'Error al registrar proveedor: ' . $conexion->error;
                $msgType = 'danger';
            }
            $stmt->close();
        }
    } else if ($action === 'edit') {
        $idProv = intval($_POST['id_proveedor']);
        $stmt = $conexion->prepare("UPDATE proveedor SET ruc=?, razon_social=?, telefono=?, direccion=? WHERE id_proveedor=?");
        if ($stmt) {
            $stmt->bind_param("ssssi", $ruc, $rs, $tel, $dir, $idProv);
            if ($stmt->execute()) {
                $msg = 'Proveedor actualizado correctamente.';
                $msgType = 'success';
            } else {
                $msg = 'Error al actualizar proveedor: ' . $conexion->error;
                $msgType = 'danger';
            }
            $stmt->close();
        }
    }
}

// PROCESAR ELIMINAR PROVEEDOR
if ($validPost && ($_POST['action'] ?? null) === 'delete') {
    $idDel = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($idDel && $conexion->query("DELETE FROM proveedor WHERE id_proveedor = $idDel") && $conexion->affected_rows === 1) {
        $msg = 'Proveedor eliminado correctamente.';
        $msgType = 'warning';
    } else {
        $msg = 'No se puede eliminar el proveedor porque tiene productos asociados.';
        $msgType = 'danger';
    }
}

// OBTENER PROVEEDORES
$proveedoresList = [];
$res = @$conexion->query("SELECT p.*, (SELECT COUNT(*) FROM producto WHERE PROVEEDOR_id_proveedor = p.id_proveedor) as total_productos 
                         FROM proveedor p ORDER BY p.id_proveedor DESC");
if ($res) while ($r = $res->fetch_assoc()) $proveedoresList[] = $r;
?>

<header class="module-heading">
    <div>
        <span class="section-label">Contactos</span>
        <h1>Gestión de proveedores</h1>
        <p class="text-muted small mb-0">Empresas distribuidoras, marcas y contactos directos de abastecimiento.</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-brand-primary" data-bs-toggle="modal" data-bs-target="#newSupplierModal">
            <i class="fa-solid fa-truck-ramp-box me-1"></i> Registrar Proveedor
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

<!-- BÚSQUEDA RÁPIDA -->
<div class="modern-card p-3 mb-4">
    <div class="row g-2 align-items-center">
        <div class="col-md-6">
            <div class="input-icon-group">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="supplierSearchInput" class="form-control" placeholder="Buscar por RUC, razón social o teléfono...">
            </div>
        </div>
        <div class="col-md-6 text-md-end text-muted small">
            Mostrando <strong id="supplierCount"><?php echo count($proveedoresList); ?></strong> proveedores registrados
        </div>
    </div>
</div>

<!-- TABLA PRINCIPAL DE PROVEEDORES -->
<div class="modern-card overflow-hidden">
    <div class="table-responsive">
        <table class="table custom-table" id="suppliersTable">
            <thead>
                <tr>
                    <th>RUC</th>
                    <th>Razón Social</th>
                    <th>Teléfono de Contacto</th>
                    <th>Dirección Comercial</th>
                    <th>Productos Suministrados</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if(empty($proveedoresList)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">
                            <i class="fa-solid fa-truck-fast fs-2 mb-2 d-block text-black-50"></i>
                            No hay proveedores registrados todavía.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach($proveedoresList as $pr): ?>
                        <tr class="supplier-row" data-search="<?php echo strtolower($pr['ruc'] . ' ' . $pr['razon_social'] . ' ' . $pr['telefono']); ?>">
                            <td>
                                <span class="badge-custom badge-neutral-soft font-monospace fw-bold">
                                    <i class="fa-solid fa-building me-1 text-primary"></i><?php echo htmlspecialchars($pr['ruc']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($pr['razon_social']); ?></div>
                            </td>
                            <td>
                                <a href="https://wa.me/51<?php echo preg_replace('/[^0-9]/', '', $pr['telefono']); ?>" target="_blank" class="text-decoration-none text-muted small">
                                    <i class="fa-brands fa-whatsapp text-success me-1"></i><?php echo htmlspecialchars($pr['telefono']); ?>
                                </a>
                            </td>
                            <td>
                                <span class="text-muted small"><?php echo htmlspecialchars($pr['direccion']); ?></span>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border">
                                    <i class="fa-solid fa-box me-1 text-muted"></i><?php echo $pr['total_productos']; ?> items
                                </span>
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-light border me-1" 
                                        onclick="openEditSupplier(<?php echo htmlspecialchars(json_encode($pr)); ?>)" title="Editar">
                                    <i class="fa-regular fa-pen-to-square text-primary"></i>
                                </button>
                                <form method="post" class="d-inline delete-record" data-item="<?= e($pr['razon_social']) ?>">
                                    <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $pr['id_proveedor'] ?>">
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

<!-- MODAL: REGISTRAR NUEVO PROVEEDOR -->
<div class="modal fade" id="newSupplierModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-dark text-white border-0 py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fa-solid fa-truck-ramp-box text-primary me-2"></i> Nuevo Proveedor
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="proveedores.php">
                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                <input type="hidden" name="action" value="add">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">RUC * (11 dígitos)</label>
                            <div class="input-group">
                                <input type="text" name="ruc" id="new_prov_ruc" class="form-control" placeholder="20100070970" required maxlength="11">
                                <button type="button" class="btn btn-outline-primary" onclick="consultarProveedorApi()">
                                    <i class="fa-solid fa-magnifying-glass"></i> API
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">Teléfono / WhatsApp *</label>
                            <input type="text" name="telefono" class="form-control" placeholder="987654321" required maxlength="15">
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted">Razón Social *</label>
                            <input type="text" name="razon_social" id="new_prov_razon" class="form-control" placeholder="Ej: Alicorp S.A.A." required>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted">Dirección Comercial *</label>
                            <input type="text" name="direccion" id="new_prov_dir" class="form-control" placeholder="Av. Central 200, Callao" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-brand-primary px-4">
                        <i class="fa-solid fa-save me-1"></i> Guardar Proveedor
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDITAR PROVEEDOR -->
<div class="modal fade" id="editSupplierModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-primary text-white border-0 py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fa-regular fa-pen-to-square me-2"></i> Editar Proveedor
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="proveedores.php">
                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id_proveedor" id="edit_id_proveedor">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-muted">RUC *</label>
                            <input type="text" name="ruc" id="edit_ruc" class="form-control" required maxlength="11">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold text-muted">Teléfono *</label>
                            <input type="text" name="telefono" id="edit_telefono" class="form-control" required maxlength="15">
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted">Razón Social *</label>
                            <input type="text" name="razon_social" id="edit_razon_social" class="form-control" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted">Dirección *</label>
                            <input type="text" name="direccion" id="edit_direccion" class="form-control" required>
                        </div>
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
let editSupplierModalObj = null;

document.addEventListener('DOMContentLoaded', () => {
    editSupplierModalObj = new bootstrap.Modal(document.getElementById('editSupplierModal'));

    const searchInput = document.getElementById('supplierSearchInput');
    searchInput.addEventListener('input', () => {
        const query = searchInput.value.toLowerCase().trim();
        const rows = document.querySelectorAll('.supplier-row');
        let count = 0;

        rows.forEach(row => {
            const data = row.getAttribute('data-search') || '';
            if (!query || data.includes(query)) {
                row.style.display = '';
                count++;
            } else {
                row.style.display = 'none';
            }
        });
        document.getElementById('supplierCount').textContent = count;
    });
});


async function consultarProveedorApi() {
    const ruc = document.getElementById('new_prov_ruc').value.trim();
    if (ruc.length !== 11) {
        Swal.fire('Aviso', 'Ingresa un RUC de 11 dígitos.', 'warning');
        return;
    }
    try {
        const res = await fetch(`api_consulta.php?tipo=ruc&numero=${encodeURIComponent(ruc)}`);
        const data = await res.json();
        if (!res.ok || !data.ok) {
            Swal.fire('Consulta API', data.error || 'RUC no encontrado.', 'warning');
            return;
        }
        document.getElementById('new_prov_razon').value = data.nombre || '';
        if (data.direccion) document.getElementById('new_prov_dir').value = data.direccion;
    } catch {
        Swal.fire('Error', 'No se pudo consultar la API.', 'error');
    }
}

function openEditSupplier(pr) {
    document.getElementById('edit_id_proveedor').value = pr.id_proveedor;
    document.getElementById('edit_ruc').value = pr.ruc;
    document.getElementById('edit_razon_social').value = pr.razon_social;
    document.getElementById('edit_telefono').value = pr.telefono;
    document.getElementById('edit_direccion').value = pr.direccion;

    editSupplierModalObj.show();
}
</script>

<?php include 'includes/footer.php'; ?>
