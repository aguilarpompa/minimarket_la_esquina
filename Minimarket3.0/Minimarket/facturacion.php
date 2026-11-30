<?php
require_once __DIR__ . '/includes/session.php';
requireAdmin();
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/includes/facturacion_apisperu.php';

$flashSuccess = '';
$flashError = '';

if (!$db_error) {
    facturacionEnsure($conexion);
}

if (!$db_error && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion_form'] ?? '') === 'guardar_config') {
    if (!validFormToken($_POST['csrf'] ?? null)) {
        $flashError = 'El formulario venció. Recarga la página e intenta nuevamente.';
    } else {
        $ruc = preg_replace('/\D+/', '', (string) ($_POST['empresa_ruc'] ?? ''));
        $ubigueo = preg_replace('/\D+/', '', (string) ($_POST['empresa_ubigueo'] ?? ''));
        if (strlen($ruc) !== 11) {
            $flashError = 'El RUC de la empresa debe tener exactamente 11 dígitos.';
        } elseif (strlen($ubigueo) !== 6) {
            $flashError = 'El código de Ubigeo debe tener 6 dígitos (ej. 010701 para Bagua Grande).';
        } else {
            try {
                facturacionSaveConfig($conexion, [
                    'activo' => !empty($_POST['activo']),
                    'auto_envio' => !empty($_POST['auto_envio']),
                    'api_url' => trim((string) ($_POST['api_url'] ?? FACTURACION_API_URL)),
                    'api_token' => trim((string) ($_POST['api_token'] ?? '')),
                    'empresa_ruc' => $ruc,
                    'empresa_razon' => trim((string) ($_POST['empresa_razon'] ?? '')),
                    'empresa_nombre_comercial' => trim((string) ($_POST['empresa_nombre_comercial'] ?? '')),
                    'empresa_direccion' => trim((string) ($_POST['empresa_direccion'] ?? '')),
                    'empresa_ubigueo' => $ubigueo,
                    'empresa_departamento' => strtoupper(trim((string) ($_POST['empresa_departamento'] ?? ''))),
                    'empresa_provincia' => strtoupper(trim((string) ($_POST['empresa_provincia'] ?? ''))),
                    'empresa_distrito' => strtoupper(trim((string) ($_POST['empresa_distrito'] ?? ''))),
                ]);
                $flashSuccess = 'Configuración de Facturación Electrónica APIsPERU guardada correctamente.';
            } catch (Throwable $e) {
                $flashError = 'No se pudo guardar la configuración: ' . $e->getMessage();
            }
        }
    }
}

$cfg = !$db_error ? facturacionGetConfig($conexion) : [];
$modoReal = !empty($cfg['api_token']);

$filtroTipo = strtoupper(trim((string) ($_GET['tipo'] ?? 'TODOS')));
if (!in_array($filtroTipo, ['TODOS', 'BOLETA', 'FACTURA'], true)) {
    $filtroTipo = 'TODOS';
}
$filtroEstado = strtoupper(trim((string) ($_GET['estado'] ?? 'TODOS')));
if (!in_array($filtroEstado, ['TODOS', 'ACEPTADO', 'DEMO', 'PENDIENTE', 'RECHAZADO', 'ERROR'], true)) {
    $filtroEstado = 'TODOS';
}

$comprobantes = [];
$stats = ['total' => 0, 'aceptados' => 0, 'demo' => 0, 'pendientes' => 0];

if (!$db_error) {
    $qStats = $conexion->query("SELECT
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN fe.estado_sunat = 'ACEPTADO' THEN 1 ELSE 0 END), 0) AS aceptados,
            COALESCE(SUM(CASE WHEN fe.estado_sunat = 'DEMO' THEN 1 ELSE 0 END), 0) AS demo,
            COALESCE(SUM(CASE WHEN fe.estado_sunat IS NULL OR fe.estado_sunat IN ('PENDIENTE','ERROR','RECHAZADO') THEN 1 ELSE 0 END), 0) AS pendientes
        FROM venta v
        LEFT JOIN facturacion_electronica fe ON fe.VENTA_id_venta = v.id_venta
        WHERE v.tipo_comprobante IN ('BOLETA', 'FACTURA')");
    if ($qStats && ($rowStats = $qStats->fetch_assoc())) {
        $stats = [
            'total' => (int) $rowStats['total'],
            'aceptados' => (int) $rowStats['aceptados'],
            'demo' => (int) $rowStats['demo'],
            'pendientes' => (int) $rowStats['pendientes'],
        ];
    }

    $where = ["v.tipo_comprobante IN ('BOLETA', 'FACTURA')"];
    $params = [];
    if ($filtroTipo !== 'TODOS') {
        $where[] = 'v.tipo_comprobante = ?';
        $params[] = $filtroTipo;
    }
    if ($filtroEstado === 'PENDIENTE') {
        $where[] = "(fe.estado_sunat IS NULL OR fe.estado_sunat = 'PENDIENTE')";
    } elseif ($filtroEstado !== 'TODOS') {
        $where[] = 'fe.estado_sunat = ?';
        $params[] = $filtroEstado;
    }

    $sql = "SELECT v.id_venta, v.numero_comprobante, v.tipo_comprobante, v.fecha_hora, v.total, v.igv, v.estado,
            c.nombre AS cliente, c.tipo_doc, c.numero_doc,
            fe.estado_sunat, fe.modo, fe.codigo_sunat, fe.mensaje_sunat, fe.hash_cpe,
            fe.cdr_zip_base64 IS NOT NULL AS tiene_cdr, fe.enviado_en
        FROM venta v
        JOIN cliente c ON c.id_cliente = v.CLIENTE_id_cliente
        LEFT JOIN facturacion_electronica fe ON fe.VENTA_id_venta = v.id_venta
        WHERE " . implode(' AND ', $where) . "
        ORDER BY v.fecha_hora DESC, v.id_venta DESC
        LIMIT 120";
    $stmt = $conexion->prepare($sql);
    if ($stmt && stmtExecute($stmt, $params)) {
        $comprobantes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

require __DIR__ . '/includes/header.php';
?>

<header class="module-heading">
    <div>
        <span class="section-label">Administración · SUNAT UBL 2.1</span>
        <h1>Facturación Electrónica APIsPERU</h1>
        <p>Emite Boletas y Facturas electrónicas a SUNAT, descarga XML/PDF/CDR y configura tu token de empresa.</p>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <span class="badge rounded-pill px-3 py-2 <?= $modoReal ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-info-subtle text-info-emphasis border border-info-subtle' ?>">
            <i class="fa-solid <?= $modoReal ? 'fa-plug-circle-check' : 'fa-flask' ?> me-1"></i>
            <?= $modoReal ? 'Conectado a APIsPERU (Token activo)' : 'Modo Demo (Sin token configurado)' ?>
        </span>
        <a href="https://apisperu.com/servicios/facturacion" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
            <i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Portal APIsPERU
        </a>
    </div>
</header>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-circle-check me-2"></i><?= e($flashSuccess) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-2"></i><?= e($flashError) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
<?php endif; ?>

<!-- TARJETAS RESUMEN -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="modern-card p-3 h-100">
            <div class="small text-muted fw-semibold">Boletas y Facturas</div>
            <div class="fs-3 fw-bold mt-1"><?= $stats['total'] ?></div>
            <div class="small text-muted">Comprobantes electrónicos</div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="modern-card p-3 h-100">
            <div class="small text-muted fw-semibold">Aceptados SUNAT</div>
            <div class="fs-3 fw-bold text-success mt-1"><?= $stats['aceptados'] ?></div>
            <div class="small text-muted">Con CDR validado</div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="modern-card p-3 h-100">
            <div class="small text-muted fw-semibold">Emitidos en Demo</div>
            <div class="fs-3 fw-bold text-info-emphasis mt-1"><?= $stats['demo'] ?></div>
            <div class="small text-muted">Simulación UBL 2.1 local</div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="modern-card p-3 h-100">
            <div class="small text-muted fw-semibold">Pendientes / Error</div>
            <div class="fs-3 fw-bold text-warning-emphasis mt-1"><?= $stats['pendientes'] ?></div>
            <div class="small text-muted">Listos para enviar o reenviar</div>
        </div>
    </div>
</div>

<!-- CONFIGURACIÓN DE CREDENCIALES APIsPERU -->
<section class="modern-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="h5 fw-bold mb-1"><i class="fa-solid fa-key text-primary me-2"></i>Configuración de APIsPERU Facturación</h2>
            <p class="small text-muted mb-0">
                Registra tu empresa en <strong>apisperu.com/servicios/facturacion</strong> (ambiente <code>beta</code> o <code>produccion</code>) y pega aquí el <strong>Token de Empresa</strong>. Si queda vacío, se usa el Modo Demo automático.
            </p>
        </div>
        <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#configFormWrap" aria-expanded="<?= $modoReal ? 'false' : 'true' ?>">
            <i class="fa-solid fa-sliders me-1"></i>Mostrar / ocultar configuración
        </button>
    </div>

    <div class="collapse <?= $modoReal ? '' : 'show' ?>" id="configFormWrap">
        <form method="post" class="row g-3 pt-2 border-top">
            <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
            <input type="hidden" name="accion_form" value="guardar_config">

            <div class="col-lg-8">
                <label for="api_token" class="form-label fw-semibold small">Token de Empresa APIsPERU (Bearer Token)</label>
                <div class="input-group">
                    <input type="password" id="api_token" name="api_token" class="form-control font-monospace"
                           value="<?= e($cfg['api_token'] ?? '') ?>"
                           placeholder="Pega aquí tu token de facturacion.apisperu.com (déjalo vacío para Modo Demo)">
                    <button class="btn btn-outline-secondary" type="button" onclick="toggleTokenVis()" title="Mostrar/Ocultar token">
                        <i class="fa-regular fa-eye" id="eyeIconToken"></i>
                    </button>
                </div>
            </div>
            <div class="col-lg-4">
                <label for="api_url" class="form-label fw-semibold small">Endpoint Base API</label>
                <input type="url" id="api_url" name="api_url" class="form-control" value="<?= e($cfg['api_url'] ?? FACTURACION_API_URL) ?>" required>
            </div>

            <div class="col-md-3">
                <label for="empresa_ruc" class="form-label fw-semibold small">RUC Emisor (11 dígitos)</label>
                <input type="text" id="empresa_ruc" name="empresa_ruc" class="form-control" maxlength="11" pattern="[0-9]{11}" value="<?= e($cfg['empresa_ruc'] ?? EMPRESA_RUC) ?>" required>
            </div>
            <div class="col-md-5">
                <label for="empresa_razon" class="form-label fw-semibold small">Razón Social</label>
                <input type="text" id="empresa_razon" name="empresa_razon" class="form-control" maxlength="160" value="<?= e($cfg['empresa_razon'] ?? EMPRESA_RAZON) ?>" required>
            </div>
            <div class="col-md-4">
                <label for="empresa_nombre_comercial" class="form-label fw-semibold small">Nombre Comercial</label>
                <input type="text" id="empresa_nombre_comercial" name="empresa_nombre_comercial" class="form-control" maxlength="160" value="<?= e($cfg['empresa_nombre_comercial'] ?? EMPRESA_NOMBRE_COMERCIAL) ?>" required>
            </div>

            <div class="col-md-5">
                <label for="empresa_direccion" class="form-label fw-semibold small">Dirección Fiscal</label>
                <input type="text" id="empresa_direccion" name="empresa_direccion" class="form-control" maxlength="200" value="<?= e($cfg['empresa_direccion'] ?? EMPRESA_DIRECCION) ?>" required>
            </div>
            <div class="col-md-2">
                <label for="empresa_ubigueo" class="form-label fw-semibold small">Ubigeo</label>
                <input type="text" id="empresa_ubigueo" name="empresa_ubigueo" class="form-control" maxlength="6" pattern="[0-9]{6}" value="<?= e($cfg['empresa_ubigueo'] ?? EMPRESA_UBIGEO) ?>" required>
            </div>
            <div class="col-md-5">
                <div class="row g-2">
                    <div class="col-4">
                        <label for="empresa_departamento" class="form-label fw-semibold small">Departamento</label>
                        <input type="text" id="empresa_departamento" name="empresa_departamento" class="form-control" value="<?= e($cfg['empresa_departamento'] ?? EMPRESA_DEPARTAMENTO) ?>" required>
                    </div>
                    <div class="col-4">
                        <label for="empresa_provincia" class="form-label fw-semibold small">Provincia</label>
                        <input type="text" id="empresa_provincia" name="empresa_provincia" class="form-control" value="<?= e($cfg['empresa_provincia'] ?? EMPRESA_PROVINCIA) ?>" required>
                    </div>
                    <div class="col-4">
                        <label for="empresa_distrito" class="form-label fw-semibold small">Distrito</label>
                        <input type="text" id="empresa_distrito" name="empresa_distrito" class="form-control" value="<?= e($cfg['empresa_distrito'] ?? EMPRESA_DISTRITO) ?>" required>
                    </div>
                </div>
            </div>

            <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-3 pt-2">
                <div class="d-flex flex-wrap gap-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="activo" name="activo" value="1" <?= !empty($cfg['activo']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold small" for="activo">Facturación electrónica activa</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="auto_envio" name="auto_envio" value="1" <?= !empty($cfg['auto_envio']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold small" for="auto_envio">Enviar automáticamente a APIsPERU al cobrar Boleta/Factura</label>
                    </div>
                </div>
                <button type="submit" class="btn btn-brand-primary">
                    <i class="fa-solid fa-floppy-disk me-2"></i>Guardar configuración
                </button>
            </div>
        </form>
    </div>
</section>

<!-- LISTADO DE COMPROBANTES ELECTRÓNICOS -->
<section class="modern-card">
    <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h2 class="h5 fw-bold mb-0">Comprobantes Electrónicos (Boletas y Facturas)</h2>
            <p class="small text-muted mb-0">Los tickets internos POS (T001) no requieren envío a SUNAT.</p>
        </div>
        <form method="get" class="d-flex flex-wrap gap-2 align-items-center">
            <select name="tipo" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
                <option value="TODOS" <?= $filtroTipo === 'TODOS' ? 'selected' : '' ?>>Todos los tipos</option>
                <option value="BOLETA" <?= $filtroTipo === 'BOLETA' ? 'selected' : '' ?>>Boletas (03)</option>
                <option value="FACTURA" <?= $filtroTipo === 'FACTURA' ? 'selected' : '' ?>>Facturas (01)</option>
            </select>
            <select name="estado" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
                <option value="TODOS" <?= $filtroEstado === 'TODOS' ? 'selected' : '' ?>>Todos los estados</option>
                <option value="ACEPTADO" <?= $filtroEstado === 'ACEPTADO' ? 'selected' : '' ?>>Aceptado SUNAT</option>
                <option value="DEMO" <?= $filtroEstado === 'DEMO' ? 'selected' : '' ?>>Emitido (Demo)</option>
                <option value="PENDIENTE" <?= $filtroEstado === 'PENDIENTE' ? 'selected' : '' ?>>Sin enviar / Pendiente</option>
                <option value="RECHAZADO" <?= $filtroEstado === 'RECHAZADO' ? 'selected' : '' ?>>Rechazado</option>
                <option value="ERROR" <?= $filtroEstado === 'ERROR' ? 'selected' : '' ?>>Error envío</option>
            </select>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Comprobante</th>
                    <th>Fecha</th>
                    <th>Cliente</th>
                    <th class="text-end">Total</th>
                    <th>Estado SUNAT</th>
                    <th>Respuesta / Hash</th>
                    <th class="text-end">Acciones APIsPERU</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$comprobantes): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No hay Boletas o Facturas registradas con ese filtro.</td></tr>
                <?php endif; ?>
                <?php foreach ($comprobantes as $c):
                    $badge = facturacionBadgeMeta($c['estado_sunat'] ?? null, $c['modo'] ?? null);
                    $idVenta = (int) $c['id_venta'];
                ?>
                    <tr>
                        <td class="text-nowrap">
                            <div class="fw-bold"><?= e($c['numero_comprobante']) ?></div>
                            <span class="small text-muted"><?= $c['tipo_comprobante'] === 'FACTURA' ? 'Factura (01)' : 'Boleta (03)' ?></span>
                        </td>
                        <td class="text-nowrap small"><?= e(date('d/m/Y H:i', strtotime($c['fecha_hora']))) ?></td>
                        <td>
                            <div class="fw-semibold small"><?= e($c['cliente']) ?></div>
                            <div class="small text-muted"><?= e($c['tipo_doc'] . ': ' . ($c['numero_doc'] ?: '-')) ?></div>
                        </td>
                        <td class="text-end fw-bold text-nowrap">S/ <?= number_format((float) $c['total'], 2) ?></td>
                        <td class="text-nowrap">
                            <span class="badge <?= e($badge['class']) ?>"><?= e($badge['label']) ?></span>
                            <?php if (!empty($c['codigo_sunat'])): ?>
                                <div class="small text-muted mt-1">Cód: <?= e($c['codigo_sunat']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="max-width: 260px;">
                            <div class="small text-truncate" title="<?= e($c['mensaje_sunat'] ?? '') ?>">
                                <?= e($c['mensaje_sunat'] ?: 'Pendiente de emisión electrónica') ?>
                            </div>
                            <?php if (!empty($c['hash_cpe'])): ?>
                                <div class="small text-muted font-monospace text-truncate" title="<?= e($c['hash_cpe']) ?>">Hash: <?= e($c['hash_cpe']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <div class="btn-group btn-group-sm" role="group">
                                <button type="button" class="btn btn-primary" onclick="enviarSunat(<?= $idVenta ?>, this)" title="Enviar / Reenviar a APIsPERU">
                                    <i class="fa-solid fa-paper-plane"></i> <?= ($c['estado_sunat'] ?? '') === 'ACEPTADO' ? 'Reenviar' : 'Enviar' ?>
                                </button>
                                <?php if ($modoReal): ?>
                                    <button type="button" class="btn btn-outline-secondary" onclick="consultarEstado(<?= $idVenta ?>, this)" title="Consultar estado CDR en SUNAT">
                                        <i class="fa-solid fa-rotate"></i>
                                    </button>
                                <?php endif; ?>
                                <a class="btn btn-outline-danger" href="api_facturacion.php?accion=pdf&id=<?= $idVenta ?>" target="_blank" title="PDF Oficial APIsPERU">PDF</a>
                                <a class="btn btn-outline-dark" href="api_facturacion.php?accion=xml&id=<?= $idVenta ?>" title="Descargar XML UBL 2.1">XML</a>
                                <?php if (!empty($c['tiene_cdr'])): ?>
                                    <a class="btn btn-outline-success" href="api_facturacion.php?accion=cdr&id=<?= $idVenta ?>" title="Descargar CDR SUNAT (.zip)">CDR</a>
                                <?php endif; ?>
                                <button type="button" class="btn btn-outline-info" onclick="verJson(<?= $idVenta ?>)" title="Ver JSON UBL 2.1">JSON</button>
                                <a class="btn btn-outline-primary" href="ticket.php?id=<?= $idVenta ?>" title="Ver comprobante local"><i class="fa-solid fa-receipt"></i></a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- MODAL VISOR JSON UBL 2.1 -->
<div class="modal fade" id="jsonModal" tabindex="-1" aria-labelledby="jsonModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="jsonModalTitle">Payload JSON UBL 2.1 — APIsPERU</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2" id="jsonEndpointInfo"></div>
                <pre class="bg-dark text-light p-3 rounded small mb-0" id="jsonCodeBox" style="max-height: 60vh; overflow: auto;"></pre>
            </div>
        </div>
    </div>
</div>

<script>
const csrfTokenFac = <?= json_encode(formToken()) ?>;

function toggleTokenVis() {
    const inp = document.getElementById('api_token');
    const icon = document.getElementById('eyeIconToken');
    if (inp.type === 'password') {
        inp.type = 'text';
        icon.className = 'fa-regular fa-eye-slash';
    } else {
        inp.type = 'password';
        icon.className = 'fa-regular fa-eye';
    }
}

async function enviarSunat(idVenta, btn) {
    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
    try {
        const res = await fetch('api_facturacion.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfTokenFac },
            body: JSON.stringify({ accion: 'enviar', id: idVenta })
        });
        const data = await res.json();
        await Swal.fire({
            icon: data.ok ? 'success' : 'warning',
            title: data.estado ? ('Estado: ' + data.estado) : 'Resultado APIsPERU',
            text: data.mensaje || data.error || 'Operación finalizada.',
            confirmButtonText: 'Aceptar'
        });
        window.location.reload();
    } catch (e) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo completar el envío.' });
        btn.disabled = false;
        btn.innerHTML = original;
    }
}

async function consultarEstado(idVenta, btn) {
    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
    try {
        const res = await fetch('api_facturacion.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfTokenFac },
            body: JSON.stringify({ accion: 'estado', id: idVenta })
        });
        const data = await res.json();
        await Swal.fire({
            icon: data.ok ? 'success' : 'info',
            title: 'Consulta CDR SUNAT',
            text: data.mensaje || data.error || 'Consulta completada.',
            confirmButtonText: 'Aceptar'
        });
        window.location.reload();
    } catch (e) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo consultar el estado CDR.' });
        btn.disabled = false;
        btn.innerHTML = original;
    }
}

async function verJson(idVenta) {
    try {
        const res = await fetch('api_facturacion.php?accion=json&id=' + encodeURIComponent(idVenta));
        const data = await res.json();
        if (!data.ok) {
            Swal.fire({ icon: 'warning', title: 'Aviso', text: data.error || 'No se pudo cargar el JSON.' });
            return;
        }
        document.getElementById('jsonEndpointInfo').innerHTML =
            '<strong>POST</strong> <code>' + data.endpoint + '</code> · Modo: <span class="badge bg-secondary">' + data.modo + '</span>';
        document.getElementById('jsonCodeBox').textContent = JSON.stringify(data.payload, null, 2);
        new bootstrap.Modal(document.getElementById('jsonModal')).show();
    } catch (e) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo obtener el payload JSON.' });
    }
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
