<?php 
include 'includes/header.php';
require __DIR__ . '/includes/caja.php';
require __DIR__ . '/includes/product_photos.php';

$cajaActiva = null;
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $cajaActiva = activeCashShift($conexion);
} catch (mysqli_sql_exception $exception) {
    error_log($exception->getMessage());
}
mysqli_report(MYSQLI_REPORT_OFF);


// Cargar categorías y productos de la base de datos
$categorias = [];
$productos = [];
$clientes = [];

if (empty($db_error) && isset($conexion)) {
    // Categorías
    $qCat = @$conexion->query("SELECT * FROM categoria ORDER BY nombre ASC");
    if ($qCat) {
        while($r = $qCat->fetch_assoc()) $categorias[] = $r;
    }

    // Productos activos
    $qProd = @$conexion->query("SELECT p.id_producto, p.nombre, p.precio_venta, p.stock, p.stock_minimo, p.codigo_barra,
                                      p.CATEGORIA_id_categoria, c.nombre AS categoria_nombre 
                               FROM producto p 
                               LEFT JOIN categoria c ON p.CATEGORIA_id_categoria = c.id_categoria 
                               WHERE p.estado = 'ACTIVO' 
                               ORDER BY p.nombre ASC");
    if ($qProd) {
        while($r = $qProd->fetch_assoc()) $productos[] = $r;
    }

    // Clientes
    $qCli = @$conexion->query("SELECT id_cliente, nombre, tipo_doc, numero_doc FROM cliente ORDER BY nombre ASC");
    if ($qCli) {
        while($r = $qCli->fetch_assoc()) $clientes[] = $r;
    }
}

$saleKey = bin2hex(random_bytes(16));
?>

<header class="module-heading">
    <div>
        <span class="section-label">Caja</span>
        <h1>Punto de venta</h1>
        <p>Agrega productos por nombre o código de barras y registra el cobro.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="caja.php" class="btn btn-outline-primary"><i class="fa-solid fa-wallet me-2"></i>Caja</a>
        <a href="historial.php" class="btn btn-outline-primary"><i class="fa-solid fa-clock-rotate-left me-2"></i><?= isAdmin() ? 'Historial' : 'Mis ventas' ?></a>
    </div>
</header>

<?php if (!$cajaActiva): ?>
    <p class="alert alert-warning" role="status">Para cobrar, primero registra la apertura del turno en <a class="alert-link" href="caja.php">Caja</a>.</p>
<?php endif; ?>

<div class="row g-4 pos-container">
    <!-- COLUMNA IZQUIERDA: CATÁLOGO Y BUSCADOR (7 COLS) -->
    <div class="col-lg-7 d-flex flex-column">
        <!-- BUSCADOR SUPERIOR CON CÓDIGO DE BARRAS -->
        <div class="modern-card p-3 mb-3">
            <div class="row g-2 align-items-center">
                <div class="col">
                    <div class="input-icon-group">
                        <i class="fa-solid fa-barcode fs-5 text-primary"></i>
                        <input type="text" id="posSearchInput" class="form-control form-control-lg fs-6" 
                               aria-label="Buscar producto" placeholder="Escanea el código de barras o escribe el nombre del producto..." autofocus>
                    </div>
                </div>
                <div class="col-auto">
                    <button class="btn btn-outline-secondary px-3" type="button" id="clearSearchBtn" title="Limpiar búsqueda" aria-label="Limpiar búsqueda">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>

            <!-- FILTRO DE CATEGORÍAS EN PILLS -->
            <div class="d-flex gap-2 mt-3 overflow-x-auto pb-1" id="categoryPillContainer">
                <button class="category-pill active" data-cat="all">
                    <i class="fa-solid fa-layer-group"></i> Todos
                </button>
                <?php foreach($categorias as $cat): ?>
                    <button class="category-pill" data-cat="<?php echo $cat['id_categoria']; ?>">
                        <?php echo htmlspecialchars($cat['nombre']); ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- GRID DE PRODUCTOS DISPONIBLES -->
        <div class="pos-catalog-scroll flex-grow-1 pe-1">
            <div class="row g-3" id="productGrid">
                <?php foreach($productos as $p): $photoUrl = productPhotoUrl($p); ?>
                    <div class="col-sm-6 col-xxl-4 product-item" 
                         data-id="<?php echo $p['id_producto']; ?>"
                         data-name="<?php echo e($p['nombre']); ?>"
                         data-barcode="<?php echo htmlspecialchars($p['codigo_barra'] ?? ''); ?>"
                         data-cat="<?php echo $p['CATEGORIA_id_categoria'] ?? ''; ?>"
                         data-price="<?php echo $p['precio_venta']; ?>"
                         data-stock="<?php echo $p['stock']; ?>">
                        
                        <div class="pos-product-card" onclick="addToCart(<?php echo e(json_encode($p, JSON_INVALID_UTF8_SUBSTITUTE)); ?>)">
                            <div>
                                <div class="pos-product-photo mb-2">
                                    <?php if ($photoUrl): ?>
                                        <img src="<?= e($photoUrl) ?>" alt="" loading="lazy" decoding="async">
                                    <?php else: ?>
                                        <span><i class="fa-regular fa-image me-1" aria-hidden="true"></i>Sin foto</span>
                                    <?php endif; ?>
                                </div>
                                <div class="d-flex gap-1 flex-wrap justify-content-between align-items-center mb-1">
                                    <span class="badge bg-light text-muted border text-uppercase text-wrap" style="font-size: 0.65rem;">
                                        <?php echo htmlspecialchars($p['categoria_nombre'] ?? 'General'); ?>
                                    </span>
                                    <span class="badge <?php echo ($p['stock'] > $p['stock_minimo']) ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-danger'; ?>" style="font-size: 0.68rem;">
                                        Stock: <?php echo $p['stock']; ?>
                                    </span>
                                </div>
                                <h6 class="pos-product-name"><?php echo htmlspecialchars($p['nombre']); ?></h6>
                                <?php if(!empty($p['codigo_barra'])): ?>
                                    <div class="text-muted small mb-2" style="font-size: 0.72rem;">
                                        <i class="fa-solid fa-barcode me-1"></i><?= e($p['codigo_barra']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                                <span class="pos-product-price">S/ <?php echo number_format($p['precio_venta'], 2); ?></span>
                                <button class="btn btn-sm btn-outline-primary rounded-circle" style="width: 32px; height: 32px;" title="Agregar a la venta">
                                    <i class="fa-solid fa-plus"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <div id="noProductsFound" class="text-center py-5 text-muted <?= $productos ? 'd-none' : '' ?>">
                <i class="fa-solid fa-box-open fs-1 mb-2"></i>
                <p><?= $productos ? 'No se encontraron productos para esta búsqueda.' : 'Aún no hay productos activos en el catálogo.' ?></p>
            </div>
        </div>
    </div>

    <!-- COLUMNA DERECHA: TICKET / CAJA REGISTRADORA (5 COLS) -->
    <div class="col-lg-5">
        <div class="pos-cart-panel">
            <!-- HEADER DE TICKET -->
            <div class="p-3 border-bottom d-flex justify-content-between align-items-center bg-light rounded-top-4">
                <div>
                    <h5 class="fw-bold mb-0 text-dark">
                        <i class="fa-solid fa-receipt text-primary me-2"></i> Ticket Actual
                    </h5>
                    <span class="text-muted small">Cajero: <?php echo $userName; ?></span>
                </div>
                <button class="btn btn-outline-danger btn-sm" onclick="clearCart()" title="Vaciar carrito" aria-label="Vaciar carrito">
                    <i class="fa-solid fa-trash me-1"></i> Limpiar
                </button>
            </div>

            <!-- SELECTORES RÁPIDOS: CLIENTE Y TIPO DE COMPROBANTE -->
            <div class="p-3 border-bottom bg-white">
                <div class="row g-2">
                    <div class="col-7" id="posClienteBox">
                        <label for="posClienteSelect" class="small text-muted fw-semibold">Cliente</label>
                        <select id="posClienteSelect" required class="form-select form-select-sm">
                            <option value="">Selecciona un cliente</option>
                            <?php foreach($clientes as $cli): ?>
                                <option value="<?php echo $cli['id_cliente']; ?>" data-tipo="<?= e($cli['tipo_doc']) ?>" data-documento="<?= e($cli['numero_doc']) ?>"
                                    <?= $cli['tipo_doc'] === 'VARIOS' ? 'selected' : '' ?>>
                                    <?php if ($cli['tipo_doc'] === 'VARIOS'): ?>
                                        Público general
                                    <?php else: ?>
                                        <?= e($cli['nombre']) ?> (<?= e($cli['numero_doc']) ?>)
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-5">
                        <label for="posTipoComprobante" class="small text-muted fw-semibold">Comprobante</label>
                        <select id="posTipoComprobante" class="form-select form-select-sm">
                            <option value="TICKET">Ticket POS</option>
                            <option value="BOLETA">Boleta</option>
                            <option value="FACTURA">Factura</option>
                        </select>
                    </div>
                </div>
                <div id="posDocumentoBox" class="mt-3" hidden>
                    <label for="posDocumento" id="posDocumentoLabel" class="small text-muted fw-semibold">Documento del cliente</label>
                    <div class="input-group input-group-sm">
                        <input id="posDocumento" type="text" class="form-control form-control-sm" inputmode="numeric" autocomplete="off">
                        <button type="button" class="btn btn-outline-primary" id="btnBuscarDocApi" title="Consultar DNI/RUC en API">
                            <i class="fa-solid fa-magnifying-glass"></i> API
                        </button>
                    </div>
                    <small id="posDocumentoCliente" class="text-muted" aria-live="polite"></small>
                    <div class="mt-2" id="posNombreClienteBox" hidden>
                        <label for="posNombreCliente" id="posNombreClienteLabel" class="small text-muted fw-semibold">Nombre del cliente</label>
                        <input id="posNombreCliente" type="text" class="form-control form-control-sm" maxlength="145" autocomplete="off">
                        <label for="posDireccionCliente" class="small text-muted fw-semibold mt-2">Dirección (opcional)</label>
                        <input id="posDireccionCliente" type="text" class="form-control form-control-sm" maxlength="145" autocomplete="off">
                    </div>
                </div>
                <div class="mt-3">
                    <label for="posIgvMode" class="small text-muted fw-semibold">IGV de esta venta</label>
                    <select id="posIgvMode" class="form-select form-select-sm" aria-describedby="posIgvHelp">
                        <option value="sin_igv" selected>Sin IGV</option>
                        <option value="incluido">Con IGV incluido (18%)</option>
                    </select>
                    <small id="posIgvHelp" class="text-muted">El total usa los precios del catálogo.</small>
                </div>
            </div>

            <!-- LISTA DE PRODUCTOS AGREGADOS (CARRITO) -->
            <div class="pos-cart-items" id="cartItemsList">
                <div id="cartEmptyNotice" class="text-center py-5 text-muted">
                    <i class="fa-solid fa-cart-shopping fs-1 text-black-50 mb-3"></i>
                    <h6>El carrito está vacío</h6>
                    <p class="small text-muted mb-0">Haz clic en un producto o escanea su código de barras.</p>
                </div>
                <!-- Los items se agregan dinámicamente con JavaScript -->
            </div>

            <!-- TOTALES Y ACCIÓN DE COBRO -->
            <div class="p-3 border-top bg-light">
                <div class="d-flex justify-content-between text-muted small mb-1">
                    <span>Subtotal:</span>
                    <span id="posSubtotal">S/ 0.00</span>
                </div>
                <div class="d-flex justify-content-between text-muted small mb-2">
                    <span id="posIgvLabel">Sin IGV:</span>
                    <span id="posIgv">S/ 0.00</span>
                </div>
                
                <div class="pos-total-display m-0 mb-3 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-white-50 text-uppercase fw-bold">Total a Pagar</div>
                        <h2 class="fw-bold mb-0 text-white" id="posTotalDisplay">S/ 0.00</h2>
                    </div>
                    <i class="fa-solid fa-coins fs-1 text-warning"></i>
                </div>

                <div class="row g-2">
                    <div class="col">
                        <button type="button" class="btn btn-brand-success w-100 py-3 fs-5 fw-bold" id="btnPay" onclick="openCheckoutModal()" disabled>
                            <i class="fa-solid fa-circle-check me-2"></i> Cobrar (F10)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL DE COBRO Y VUELTO -->
<div class="modal fade" id="checkoutModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-dark text-white border-0 py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fa-solid fa-cash-register text-success me-2"></i> Procesar Cobro
                </h5>

            </div>
            <div class="modal-body p-4">
                <!-- MONTO TOTAL DESTACADO -->
                <div class="text-center p-3 bg-light rounded-3 mb-4 border">
                    <span class="text-muted small text-uppercase fw-semibold">Monto Total a Cobrar</span>
                    <h1 class="display-5 fw-bold text-success mb-0" id="checkoutTotalText">S/ 0.00</h1>
                    <p id="checkoutIgvText" class="small text-muted mb-0 mt-1"></p>
                </div>

                <!-- SELECCIÓN MÉTODO DE PAGO -->
                <label class="small fw-semibold text-muted mb-2">Método de Pago</label>
                <div class="d-flex gap-2 mb-3 flex-wrap">
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill payment-method-btn active" data-method="Efectivo">
                        <i class="fa-solid fa-money-bill-wave me-1"></i> Efectivo
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill payment-method-btn" data-method="Yape">
                        <i class="fa-solid fa-mobile-screen-button me-1"></i> Yape
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill payment-method-btn" data-method="Plin">Plin</button>
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill payment-method-btn" data-method="Tarjeta">
                        <i class="fa-solid fa-credit-card me-1"></i> Tarjeta
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill payment-method-btn" data-method="Transferencia">
                        <i class="fa-solid fa-money-bill-transfer me-1"></i> Transferencia
                    </button>
                </div>

                <!-- CÁLCULO DE EFECTIVO Y VUELTO -->
                <div id="cashCalculationBox">
                    <div class="mb-3">
                        <label for="cashReceivedInput" class="form-label small fw-semibold text-muted">Monto Recibido en Efectivo (S/)</label>
                        <div class="input-icon-group">
                            <i class="fa-solid fa-hand-holding-dollar fs-5 text-success"></i>
                            <input type="number" step="0.01" min="0" id="cashReceivedInput" class="form-control form-control-lg fw-bold" placeholder="0.00">
                        </div>
                    </div>

                    <!-- BOTONES DE DENOMINACIONES RÁPIDAS -->
                    <div class="d-flex gap-2 mb-3 flex-wrap">
                        <button type="button" class="btn btn-light btn-sm border" onclick="setCashPreset('exact')">Monto Exacto</button>
                        <button type="button" class="btn btn-light btn-sm border" onclick="setCashPreset(10)">S/ 10</button>
                        <button type="button" class="btn btn-light btn-sm border" onclick="setCashPreset(20)">S/ 20</button>
                        <button type="button" class="btn btn-light btn-sm border" onclick="setCashPreset(50)">S/ 50</button>
                        <button type="button" class="btn btn-light btn-sm border" onclick="setCashPreset(100)">S/ 100</button>
                    </div>

                    <!-- VUELTO CALCULADO -->
                    <div class="p-3 rounded-3 border d-flex justify-content-between align-items-center" id="vueltoContainer" style="background: #f0fdf4; border-color: #bbf7d0!important;">
                        <div>
                            <span class="text-success small fw-semibold text-uppercase">Vuelto a entregar:</span>
                            <h3 class="fw-bold text-success mb-0" id="checkoutVueltoText">S/ 0.00</h3>
                        </div>
                        <i class="fa-solid fa-arrow-turn-down-left fs-2 text-success"></i>
                    </div>
                </div>
            </div>
            <p id="saleError" class="alert alert-danger mx-4 d-none" role="alert"></p>
            <div class="modal-footer border-0 p-3 pt-0">
                <button type="button" class="btn btn-light" id="btnCancelSale" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-brand-success px-4" id="btnConfirmSale" onclick="finalizeSale()">
                    <i class="fa-solid fa-check me-1"></i> Registrar venta
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// ESTADO DEL CARRITO POS
let cart = [];
let currentCategory = 'all';
let selectedMethod = 'Efectivo';
let checkoutModalObj = null;
let submitting = false;
let pendingSale = null;
const emptyCartNotice = document.getElementById('cartEmptyNotice');
const igvMode = document.getElementById('posIgvMode');
const comprobante = document.getElementById('posTipoComprobante');
const clienteTicket = document.getElementById('posClienteSelect');
const documento = document.getElementById('posDocumento');
const nombreCliente = document.getElementById('posNombreCliente');
const direccionCliente = document.getElementById('posDireccionCliente');
const tiposDocumento = {
    BOLETA: {tipo: 'DNI', longitud: 8, nombre: 'Nombre completo'},
    FACTURA: {tipo: 'RUC', longitud: 11, nombre: 'Razón social'}
};

function updateDocumentFields() {
    const config = tiposDocumento[comprobante.value];
    document.getElementById('posClienteBox').hidden = Boolean(config);
    document.getElementById('posDocumentoBox').hidden = !config;
    clienteTicket.required = !config;
    documento.required = Boolean(config);
    nombreCliente.required = false;
    document.getElementById('posNombreClienteBox').hidden = true;
    if (!config) return;

    documento.maxLength = config.longitud;
    documento.pattern = '[0-9]{' + config.longitud + '}';
    documento.title = config.tipo + ' de ' + config.longitud + ' dígitos';
    document.getElementById('posDocumentoLabel').textContent = documento.title;
    document.getElementById('posNombreClienteLabel').textContent = config.nombre;

    const valid = new RegExp('^' + documento.pattern + '$').test(documento.value);
    const existing = valid && Array.from(clienteTicket.options).find(option =>
        option.dataset.tipo === config.tipo && option.dataset.documento === documento.value);
    const feedback = document.getElementById('posDocumentoCliente');
    if (existing) {
        feedback.textContent = 'Cliente registrado: ' + existing.textContent.trim();
    } else {
        feedback.textContent = valid ? 'Completa los datos del cliente para registrar la venta.' : '';
        document.getElementById('posNombreClienteBox').hidden = !valid;
        nombreCliente.required = valid;
    }
}

function resetDocumentFields() {
    documento.value = '';
    nombreCliente.value = '';
    if (direccionCliente) direccionCliente.value = '';
    updateDocumentFields();
}
const turnoCaja = <?= json_encode($cajaActiva ? (int) $cajaActiva['id_turno'] : null) ?>;
const saleKey = <?= json_encode($saleKey) ?>;
const csrfToken = <?= json_encode(formToken()) ?>;

function escapeHtml(value) {
    const node = document.createElement('span');
    node.textContent = value;
    return node.innerHTML;
}

document.addEventListener('DOMContentLoaded', () => {
    checkoutModalObj = new bootstrap.Modal(document.getElementById('checkoutModal'));
    igvMode.addEventListener('change', () => updateTotals(getCartTotal()));
    updateTotals(getCartTotal());
    comprobante.addEventListener('change', resetDocumentFields);
    documento.addEventListener('input', updateDocumentFields);
    const btnBuscarDocApi = document.getElementById('btnBuscarDocApi');
    if (btnBuscarDocApi) {
        btnBuscarDocApi.addEventListener('click', async () => {
            const config = tiposDocumento[comprobante.value];
            if (!config) return;
            const num = documento.value.trim();
            if (num.length !== config.longitud) {
                Swal.fire('Aviso', `Ingresa un ${config.tipo} de ${config.longitud} dígitos.`, 'warning');
                return;
            }
            btnBuscarDocApi.disabled = true;
            try {
                const res = await fetch(`api_consulta.php?tipo=${config.tipo.toLowerCase()}&numero=${encodeURIComponent(num)}`);
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    Swal.fire('Consulta API', data.error || 'No se encontraron datos.', 'info');
                } else {
                    document.getElementById('posNombreClienteBox').hidden = false;
                    nombreCliente.required = true;
                    nombreCliente.value = data.nombre || '';
                    if (direccionCliente && data.direccion) direccionCliente.value = data.direccion;
                    document.getElementById('posDocumentoCliente').textContent = 'Datos obtenidos desde la API.';
                }
            } catch {
                Swal.fire('Error', 'No se pudo conectar con api_consulta.php.', 'error');
            } finally {
                btnBuscarDocApi.disabled = false;
            }
        });
    }

    updateDocumentFields();

    // Buscador interactivo
    const searchInput = document.getElementById('posSearchInput');
    searchInput.addEventListener('input', filterCatalog);
    searchInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            const val = searchInput.value.trim();
            // Buscar coincidencia exacta por código de barra o nombre
            const items = document.querySelectorAll('.product-item');
            let found = false;
            for (let item of items) {
                const barcode = item.getAttribute('data-barcode');
                if (barcode && barcode === val) {
                    item.querySelector('.pos-product-card').click();
                    searchInput.value = '';
                    filterCatalog();
                    found = true;
                    break;
                }
            }
            if (!found && val.length > 0) {
                // Agregar el primer item visible
                for (let item of items) {
                    if (!item.classList.contains('d-none')) {
                        item.querySelector('.pos-product-card').click();
                        searchInput.value = '';
                        filterCatalog();
                        break;
                    }
                }
            }
        }
    });

    document.getElementById('clearSearchBtn').addEventListener('click', () => {
        searchInput.value = '';
        filterCatalog();
        searchInput.focus();
    });

    // Filtro por categoría pills
    document.querySelectorAll('.category-pill').forEach(pill => {
        pill.addEventListener('click', () => {
            document.querySelectorAll('.category-pill').forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            currentCategory = pill.getAttribute('data-cat');
            filterCatalog();
        });
    });

    // Métodos de pago en modal
    document.querySelectorAll('.payment-method-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.payment-method-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            selectedMethod = btn.getAttribute('data-method');
            const cashBox = document.getElementById('cashCalculationBox');
            if (selectedMethod === 'Efectivo') {
                cashBox.classList.remove('d-none');
            } else {
                cashBox.classList.add('d-none');
            }
            calculateChange();
        });
    });

    // Calcular vuelto al escribir efectivo
    document.getElementById('cashReceivedInput').addEventListener('input', calculateChange);

    // Atajo F10 para cobrar
    document.addEventListener('keydown', (e) => {
        if (e.key === 'F10') {
            e.preventDefault();
            if (cart.length > 0 && !document.getElementById('checkoutModal').classList.contains('show')) openCheckoutModal();
        }
    });
});

function filterCatalog() {
    const query = document.getElementById('posSearchInput').value.toLowerCase().trim();
    const items = document.querySelectorAll('.product-item');
    let visibleCount = 0;

    items.forEach(item => {
        const name = item.dataset.name.toLowerCase();
        const barcode = item.getAttribute('data-barcode');
        const cat = item.getAttribute('data-cat');

        const matchesCat = (currentCategory === 'all' || cat === currentCategory);
        const matchesQuery = (!query || name.includes(query) || (barcode && barcode.includes(query)));

        if (matchesCat && matchesQuery) {
            item.classList.remove('d-none');
            visibleCount++;
        } else {
            item.classList.add('d-none');
        }
    });

    const noProd = document.getElementById('noProductsFound');
    if (visibleCount === 0) {
        noProd.classList.remove('d-none');
    } else {
        noProd.classList.add('d-none');
    }
}

function addToCart(product) {
    if (Number(product.stock) <= 0) {
        Swal.fire({ toast: true, position: 'top-end', icon: 'warning',
            title: 'Producto agotado', showConfirmButton: false, timer: 1800 });
        return;
    }
    const existing = cart.find(item => item.id == product.id_producto);
    if (existing) {
        if (existing.qty < product.stock) {
            existing.qty++;
        } else {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'warning',
                title: `Stock máximo alcanzado (${product.stock} disp.)`,
                showConfirmButton: false,
                timer: 2000
            });
            return;
        }
    } else {
        cart.push({
            id: product.id_producto,
            name: product.nombre,
            price: Math.round(Number(product.precio_venta) * 100) / 100,
            stock: parseInt(product.stock),
            qty: 1
        });
    }
    renderCart();
}

function updateQty(id, delta) {
    const item = cart.find(i => i.id == id);
    if (!item) return;

    item.qty += delta;
    if (item.qty <= 0) {
        removeFromCart(id);
    } else if (item.qty > item.stock) {
        item.qty = item.stock;
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'warning',
            title: `Stock disponible: ${item.stock}`,
            showConfirmButton: false,
            timer: 1500
        });
        renderCart();
    } else {
        renderCart();
    }
}

function removeFromCart(id) {
    cart = cart.filter(i => i.id != id);
    renderCart();
}

function clearCart() {
    cart = [];
    igvMode.value = 'sin_igv';
    resetDocumentFields();
    renderCart();
}

function renderCart() {
    const list = document.getElementById('cartItemsList');

    const btnPay = document.getElementById('btnPay');

    if (cart.length === 0) {
        list.innerHTML = '';
        list.appendChild(emptyCartNotice);
        btnPay.disabled = true;
        updateTotals(0);
        return;
    }

    btnPay.disabled = !turnoCaja;

    let html = '';

    cart.forEach(item => {
        const rowTotal = item.price * item.qty;

        html += `
        <div class="cart-item-row">
            <div class="flex-grow-1 min-w-0">
                <div class="fw-semibold text-truncate small text-dark">${escapeHtml(item.name)}</div>
                <div class="text-muted" style="font-size: 0.75rem;">S/ ${item.price.toFixed(2)} c/u</div>
            </div>
            <div class="d-flex align-items-center gap-1">
                <button class="cart-item-qty-btn" onclick="updateQty(${item.id}, -1)">-</button>
                <input type="number" class="form-control form-control-sm text-center p-0 fw-bold border-0" 
                       style="width: 34px; background: transparent;" value="${item.qty}" readonly>
                <button class="cart-item-qty-btn" onclick="updateQty(${item.id}, 1)">+</button>
            </div>
            <div class="text-end" style="width: 75px;">
                <div class="fw-bold small text-dark">S/ ${rowTotal.toFixed(2)}</div>
            </div>
            <button class="btn btn-link text-danger p-0 ms-1" onclick="removeFromCart(${item.id})" title="Quitar">
                <i class="fa-solid fa-circle-xmark fs-6"></i>
            </button>
        </div>
        `;
    });

    list.innerHTML = html;
    updateTotals(getCartTotal());
}

function updateTotals(total) {
    const totalCents = Math.round(total * 100);
    const includesIgv = igvMode.value === 'incluido';
    const subtotalCents = includesIgv ? Math.round(totalCents * 100 / 118) : totalCents;
    const igvCents = totalCents - subtotalCents;

    document.getElementById('posSubtotal').textContent = 'S/ ' + (subtotalCents / 100).toFixed(2);
    document.getElementById('posIgvLabel').textContent = includesIgv ? 'IGV incluido (18%):' : 'Sin IGV:';
    document.getElementById('posIgv').textContent = 'S/ ' + (igvCents / 100).toFixed(2);
    document.getElementById('posTotalDisplay').textContent = 'S/ ' + total.toFixed(2);
}

function getCartTotal() {
    return cart.reduce((acc, item) => acc + Math.round(item.price * 100) * item.qty, 0) / 100;
}

function openCheckoutModal() {
    if (!turnoCaja || !cart.length) return;
    updateDocumentFields();
    if (tiposDocumento[comprobante.value]) {
        if (!documento.reportValidity() || !nombreCliente.reportValidity()) return;
        if (nombreCliente.required && !nombreCliente.value.trim()) {
            nombreCliente.value = '';
    if (direccionCliente) direccionCliente.value = '';
            nombreCliente.reportValidity();
            return;
        }
    } else if (!clienteTicket.reportValidity()) {
        return;
    }
    document.getElementById('saleError').classList.add('d-none');
    const total = getCartTotal();
    document.getElementById('checkoutTotalText').textContent = 'S/ ' + total.toFixed(2);
    document.getElementById('checkoutIgvText').textContent = igvMode.selectedOptions[0].textContent;
    document.getElementById('cashReceivedInput').value = total.toFixed(2);
    calculateChange();
    checkoutModalObj.show();
    setTimeout(() => {
        const inp = document.getElementById('cashReceivedInput');
        inp.focus();
        inp.select();
    }, 400);
}

function setCashPreset(val) {
    const total = getCartTotal();
    if (val === 'exact') {
        document.getElementById('cashReceivedInput').value = total.toFixed(2);
    } else {
        document.getElementById('cashReceivedInput').value = parseFloat(val).toFixed(2);
    }
    calculateChange();
}

function calculateChange() {
    const total = getCartTotal();
    const cash = parseFloat(document.getElementById('cashReceivedInput').value) || 0;
    const change = (Math.round(cash * 100) - Math.round(total * 100)) / 100;
    const changeEl = document.getElementById('checkoutVueltoText');
    const container = document.getElementById('vueltoContainer');

    if (change < 0) {
        changeEl.textContent = 'Faltan S/ ' + Math.abs(change).toFixed(2);
        changeEl.className = 'fw-bold text-danger mb-0';
        container.style.background = '#fef2f2';
        container.style.borderColor = '#fecaca';
        document.getElementById('btnConfirmSale').disabled = selectedMethod === 'Efectivo' && !pendingSale;
    } else {
        changeEl.textContent = 'S/ ' + change.toFixed(2);
        changeEl.className = 'fw-bold text-success mb-0';
        container.style.background = '#f0fdf4';
        container.style.borderColor = '#bbf7d0';
        document.getElementById('btnConfirmSale').disabled = submitting;
    }
}

async function finalizeSale() {
    if (submitting || !cart.length) return;

    const confirm = document.getElementById('btnConfirmSale');
    const cancel = document.getElementById('btnCancelSale');
    const error = document.getElementById('saleError');
    const controls = document.querySelectorAll('#checkoutModal .modal-body button, #checkoutModal .modal-body input');
    pendingSale ??= {
        operacion: saleKey,
        turno: turnoCaja,
        cliente: Number(clienteTicket.value),
        tipo: comprobante.value,
        documento: documento.value,
        nombre_cliente: nombreCliente.required ? nombreCliente.value.trim() : '',
        direccion_cliente: direccionCliente ? direccionCliente.value.trim() : '',
        metodo: selectedMethod,
        aplica_igv: igvMode.value === 'incluido',
        efectivo: Math.round(Number(document.getElementById('cashReceivedInput').value) * 100),
        items: cart.map(item => ({
            id: Number(item.id),
            cantidad: item.qty,
            precio: Math.round(item.price * 100)
        }))
    };
    submitting = true;
    confirm.disabled = true;
    cancel.disabled = true;
    controls.forEach(control => { control.disabled = true; });
    error.classList.add('d-none');

    try {
        const response = await fetch('registrar_venta.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify(pendingSale)
        });
        const result = await response.json();
        if (response.ok && result.id) {
            window.location.assign('ticket.php?id=' + encodeURIComponent(result.id));
            return;
        }
        if (response.status >= 400 && result.error) {
            pendingSale = null;
            error.textContent = result.error;
        } else {
            throw new Error('Respuesta inesperada');
        }
    } catch {
        error.textContent = 'No se pudo verificar el cobro. Vuelve a presionar Registrar venta para consultar o completar la misma operación.';
    }

    submitting = false;
    confirm.disabled = false;
    cancel.disabled = Boolean(pendingSale);
    controls.forEach(control => { control.disabled = Boolean(pendingSale); });
    error.classList.remove('d-none');
}
</script>

<?php include 'includes/footer.php'; ?>
