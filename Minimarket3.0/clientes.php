<?php 
require_once __DIR__ . '/includes/session.php';
requireAdmin();
require __DIR__ . '/includes/header.php'; 

$msg = '';
$msgType = '';

// PROCESAR GUARDAR / ACTUALIZAR CLIENTE
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$validPost = $isPost && validFormToken($_POST['csrf'] ?? null);
if ($isPost && !$validPost) {
    $msg = 'El formulario venció. Vuelve a intentar desde esta página.';
    $msgType = 'danger';
}

if ($validPost && in_array($_POST['action'] ?? null, ['add', 'edit'], true)) {
    $action = $_POST['action'] ?? 'add';
    $tipo = $_POST['tipo_doc'] ?? 'DNI';
    $num = trim($_POST['numero_doc'] ?? '');
    $nom = trim($_POST['nombre']);
    $tel = trim($_POST['telefono'] ?? '');
    $dir = trim($_POST['direccion'] ?? '');

    if ($action === 'add') {
        $stmt = $conexion->prepare("INSERT INTO cliente (tipo_doc, numero_doc, nombre, telefono, direccion) VALUES (?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("sssss", $tipo, $num, $nom, $tel, $dir);
            if ($stmt->execute()) {
                $msg = 'Cliente registrado exitosamente.';
                $msgType = 'success';
            } else {
                $msg = 'Error al registrar cliente: ' . $conexion->error;
                $msgType = 'danger';
            }
            $stmt->close();
        }
    } else if ($action === 'edit') {
        $idCli = intval($_POST['id_cliente']);
        $stmt = $conexion->prepare("UPDATE cliente SET tipo_doc=?, numero_doc=?, nombre=?, telefono=?, direccion=? WHERE id_cliente=?");
        if ($stmt) {
            $stmt->bind_param("sssssi", $tipo, $num, $nom, $tel, $dir, $idCli);
            if ($stmt->execute()) {
                $msg = 'Cliente actualizado correctamente.';
                $msgType = 'success';
            } else {
                $msg = 'Error al actualizar cliente: ' . $conexion->error;
                $msgType = 'danger';
            }
            $stmt->close();
        }
    }
}

// PROCESAR ELIMINAR CLIENTE
if ($validPost && ($_POST['action'] ?? null) === 'delete') {
    $idDel = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($idDel && $conexion->query("DELETE FROM cliente WHERE id_cliente = $idDel") && $conexion->affected_rows === 1) {
        $msg = 'Cliente eliminado correctamente.';
        $msgType = 'warning';
    } else {
        $msg = 'No se puede eliminar el cliente porque tiene ventas asociadas.';
        $msgType = 'danger';
    }
}

// OBTENER CLIENTES
$clientesList = [];
$res = @$conexion->query("SELECT * FROM cliente ORDER BY id_cliente DESC");
if ($res) while ($r = $res->fetch_assoc()) $clientesList[] = $r;

// Estadísticas rápidas
$totalDni = 0;
$totalRuc = 0;
foreach($clientesList as $c) {
    if ($c['tipo_doc'] === 'DNI') $totalDni++;
    if ($c['tipo_doc'] === 'RUC') $totalRuc++;
}
?>

<header class="module-heading">
    <div>
        <span class="section-label">Contactos</span>
        <h1>Directorio de clientes</h1>
        <p class="text-muted small mb-0">Base de datos de compradores frecuentes, empresas y público en general.</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-brand-primary" data-bs-toggle="modal" data-bs-target="#newClientModal">
            <i class="fa-solid fa-user-plus me-1"></i> Registrar Cliente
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

<!-- 3 STATS PILLS -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon info">
                <i class="fa-solid fa-users"></i>
            </div>
            <div>
                <div class="stat-title">Total Registrados</div>
                <div class="stat-value text-dark"><?php echo count($clientesList); ?></div>
                <div class="stat-subtitle text-muted">Clientes en cartera</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon primary">
                <i class="fa-solid fa-id-card"></i>
            </div>
            <div>
                <div class="stat-title">Personas Naturales (DNI)</div>
                <div class="stat-value text-dark"><?php echo $totalDni; ?></div>
                <div class="stat-subtitle text-muted">Boletas y tickets</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon accent">
                <i class="fa-solid fa-building"></i>
            </div>
            <div>
                <div class="stat-title">Empresas (RUC)</div>
                <div class="stat-value text-dark"><?php echo $totalRuc; ?></div>
                <div class="stat-subtitle text-muted">Facturación comercial</div>
            </div>
        </div>
    </div>
</div>

<!-- FILTROS Y BÚSQUEDA RÁPIDA -->
<div class="modern-card p-3 mb-4">
    <div class="row g-2 align-items-center">
        <div class="col-md-6">
            <div class="input-icon-group">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="clientSearchInput" class="form-control" placeholder="Buscar por nombre, documento o teléfono...">
            </div>
        </div>
        <div class="col-md-6 text-md-end text-muted small">
            Mostrando <strong id="clientCount"><?php echo count($clientesList); ?></strong> clientes
        </div>
    </div>
</div>

<!-- TABLA PRINCIPAL DE CLIENTES -->
<div class="modern-card overflow-hidden">
    <div class="table-responsive">
        <table class="table custom-table" id="clientsTable">
            <thead>
                <tr>
                    <th>Tipo</th>
                    <th>Nº Documento</th>
                    <th>Nombre / Razón Social</th>
                    <th>Teléfono</th>
                    <th>Dirección</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if(empty($clientesList)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">
                            <i class="fa-solid fa-user-slash fs-2 mb-2 d-block text-black-50"></i>
                            No hay clientes registrados en este momento.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach($clientesList as $cli): ?>
                        <tr class="client-row" data-search="<?php echo strtolower($cli['nombre'] . ' ' . $cli['numero_doc'] . ' ' . $cli['telefono']); ?>">
                            <td>
                                <span class="badge-custom <?php echo ($cli['tipo_doc']==='RUC') ? 'badge-warning-soft' : (($cli['tipo_doc']==='DNI') ? 'badge-info-soft' : 'badge-neutral-soft'); ?>">
                                    <?php echo htmlspecialchars($cli['tipo_doc']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($cli['numero_doc'] ?: '-'); ?></span>
                            </td>
                            <td>
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($cli['nombre']); ?></div>
                            </td>
                            <td>
                                <?php if(!empty($cli['telefono'])): ?>
                                    <a href="https://wa.me/51<?php echo preg_replace('/[^0-9]/', '', $cli['telefono']); ?>" target="_blank" class="text-decoration-none text-muted small">
                                        <i class="fa-brands fa-whatsapp text-success me-1"></i><?php echo htmlspecialchars($cli['telefono']); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-muted small"><?php echo htmlspecialchars($cli['direccion'] ?: 'No registrada'); ?></span>
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-light border me-1" 
                                        onclick="openEditClient(<?php echo htmlspecialchars(json_encode($cli)); ?>)" title="Editar">
                                    <i class="fa-regular fa-pen-to-square text-primary"></i>
                                </button>
                                <?php if($cli['id_cliente'] != 1): // Proteger cliente general ?>
                                    <form method="post" class="d-inline delete-record" data-item="<?= e($cli['nombre']) ?>">
                                    <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $cli['id_cliente'] ?>">
                                    <button type="submit" class="btn btn-sm btn-light border text-danger" aria-label="Eliminar">
                                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL: REGISTRAR NUEVO CLIENTE -->
<div class="modal fade" id="newClientModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-dark text-white border-0 py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fa-solid fa-user-plus text-primary me-2"></i> Nuevo Cliente
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="clientes.php">
                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                <input type="hidden" name="action" value="add">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-muted">Tipo Documento</label>
                            <select name="tipo_doc" class="form-select" id="new_tipo_doc" required>
                                <option value="DNI" selected>DNI (8 dígitos)</option>
                                <option value="RUC">RUC (11 dígitos)</option>
                                <option value="VARIOS">VARIOS / OTRO</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold text-muted">Número Documento</label>
                            <div class="input-group">
                                <input type="text" name="numero_doc" id="new_numero_doc" class="form-control" placeholder="Ej: 74859612" maxlength="15">
                                <button type="button" class="btn btn-outline-primary" onclick="consultarClienteApi()">
                                    <i class="fa-solid fa-magnifying-glass"></i> API
                                </button>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted">Nombre Completo / Razón Social *</label>
                            <input type="text" name="nombre" id="new_nombre" class="form-control" placeholder="Ej: Juan Pérez Gómez" required>
                        </div>

                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-muted">Teléfono / Celular</label>
                            <input type="text" name="telefono" class="form-control" placeholder="987654321" maxlength="15">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold text-muted">Dirección</label>
                            <input type="text" name="direccion" id="new_direccion" class="form-control" placeholder="Av. Los Laureles 123">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-3 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-brand-primary px-4">
                        <i class="fa-solid fa-save me-1"></i> Guardar Cliente
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDITAR CLIENTE -->
<div class="modal fade" id="editClientModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-primary text-white border-0 py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fa-regular fa-pen-to-square me-2"></i> Editar Cliente
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="clientes.php">
                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id_cliente" id="edit_id_cliente">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-muted">Tipo Documento</label>
                            <select name="tipo_doc" id="edit_tipo_doc" class="form-select" required>
                                <option value="DNI">DNI</option>
                                <option value="RUC">RUC</option>
                                <option value="VARIOS">VARIOS</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold text-muted">Número Documento</label>
                            <input type="text" name="numero_doc" id="edit_numero_doc" class="form-control" maxlength="15">
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted">Nombre Completo *</label>
                            <input type="text" name="nombre" id="edit_nombre" class="form-control" required>
                        </div>

                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-muted">Teléfono</label>
                            <input type="text" name="telefono" id="edit_telefono" class="form-control" maxlength="15">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold text-muted">Dirección</label>
                            <input type="text" name="direccion" id="edit_direccion" class="form-control">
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
let editClientModalObj = null;

document.addEventListener('DOMContentLoaded', () => {
    editClientModalObj = new bootstrap.Modal(document.getElementById('editClientModal'));

    const searchInput = document.getElementById('clientSearchInput');
    searchInput.addEventListener('input', () => {
        const query = searchInput.value.toLowerCase().trim();
        const rows = document.querySelectorAll('.client-row');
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
        document.getElementById('clientCount').textContent = count;
    });
});


async function consultarClienteApi() {
    const tipo = document.getElementById('new_tipo_doc').value.toLowerCase();
    const num = document.getElementById('new_numero_doc').value.trim();
    if (tipo !== 'dni' && tipo !== 'ruc') {
        Swal.fire('Aviso', 'Selecciona DNI o RUC para consultar en la API.', 'info');
        return;
    }
    try {
        const res = await fetch(`api_consulta.php?tipo=${tipo}&numero=${encodeURIComponent(num)}`);
        const data = await res.json();
        if (!res.ok || !data.ok) {
            Swal.fire('Consulta API', data.error || 'No se encontraron datos.', 'warning');
            return;
        }
        document.getElementById('new_nombre').value = data.nombre || '';
        if (data.direccion) document.getElementById('new_direccion').value = data.direccion;
    } catch {
        Swal.fire('Error', 'No se pudo consultar la API.', 'error');
    }
}

function openEditClient(cli) {
    document.getElementById('edit_id_cliente').value = cli.id_cliente;
    document.getElementById('edit_tipo_doc').value = cli.tipo_doc;
    document.getElementById('edit_numero_doc').value = cli.numero_doc || '';
    document.getElementById('edit_nombre').value = cli.nombre;
    document.getElementById('edit_telefono').value = cli.telefono || '';
    document.getElementById('edit_direccion').value = cli.direccion || '';

    editClientModalObj.show();
}
</script>

<?php include 'includes/footer.php'; ?>
