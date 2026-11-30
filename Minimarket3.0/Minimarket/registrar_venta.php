<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/caja.php';
require_once __DIR__ . '/includes/kardex.php';
require_once __DIR__ . '/includes/facturacion_apisperu.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['id_usuario'])) {
    respond(401, ['error' => 'Tu sesión terminó. Vuelve a iniciar sesión.']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Método no permitido.']);
}
if (!validFormToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    respond(403, ['error' => 'La sesión de caja cambió. Recarga la página.']);
}

$request = json_decode(file_get_contents('php://input', false, null, 0, 65536), true);
$items = $request['items'] ?? null;
$operation = $request['operacion'] ?? null;
$shiftId = $request['turno'] ?? null;
$customer = filter_var($request['cliente'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$type = $request['tipo'] ?? null;
$document = is_string($request['documento'] ?? null) ? trim($request['documento']) : '';
$customerName = is_string($request['nombre_cliente'] ?? null) ? trim($request['nombre_cliente']) : '';
$customerAddress = is_string($request['direccion_cliente'] ?? null) ? substr(trim($request['direccion_cliente']), 0, 145) : '';
$method = $request['metodo'] ?? null;
$cash = $request['efectivo'] ?? null;
$includesIgv = $request['aplica_igv'] ?? false;
$prefixes = ['TICKET' => 'T001', 'BOLETA' => 'B001', 'FACTURA' => 'F001'];
if (!is_string($operation) || !preg_match('/^[a-f0-9]{32}$/D', $operation)
    || !is_string($type) || !isset($prefixes[$type])
    || !in_array($method, ['Efectivo', 'Yape', 'Plin', 'Tarjeta', 'Transferencia'], true)
    || !is_bool($includesIgv)
    || !is_array($items) || count($items) < 1 || count($items) > 200
    || ($method === 'Efectivo' && (!is_int($cash) || $cash < 0))) {
    respond(422, ['error' => 'Revisa los productos, el cliente y los datos de cobro.']);
}

$cart = [];
foreach ($items as $item) {
    $id = $item['id'] ?? null;
    $quantity = $item['cantidad'] ?? null;
    $price = $item['precio'] ?? null;
    if (!is_int($id) || $id < 1 || isset($cart[$id]) || !is_int($quantity) || $quantity < 1
        || $quantity > 999999 || !is_int($price) || $price < 0) {
        respond(422, ['error' => 'Revisa las cantidades y los precios del carrito.']);
    }
    $cart[$id] = ['cantidad' => $quantity, 'precio' => $price];
}
ksort($cart, SORT_NUMERIC);

if (!hasActiveSession()) {
    if (!empty($db_error)) {
        respond(503, ['error' => 'La base de datos no está disponible. Intenta de nuevo.']);
    }
    respond(401, ['error' => 'Tu sesión terminó. Vuelve a iniciar sesión.']);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$user = (int) $_SESSION['id_usuario'];

try {
    kardexEnsure($conexion);
    $conexion->begin_transaction();
    $shift = activeCashShift($conexion, true);

    $existing = $conexion->prepare('SELECT id_venta FROM venta WHERE clave_operacion = ? AND USUARIO_id_usuario = ?');
    stmtExecute($existing, [$operation, $user]);
    if ($sale = $existing->get_result()->fetch_assoc()) {
        $conexion->rollback();
        respond(200, ['id' => $sale['id_venta']]);
    }
    if (!$shift) {
        throw new DomainException('La caja está cerrada. Abre un turno en Caja antes de cobrar.');
    }
    if ($shiftId !== (int) $shift['id_turno']) {
        throw new DomainException('Cambió el turno de caja. Recarga el punto de venta antes de cobrar.');
    }

    if ($type === 'TICKET') {
        $client = $conexion->prepare('SELECT id_cliente FROM cliente WHERE id_cliente = ?');
        stmtExecute($client, [$customer]);
        if (!$client->get_result()->fetch_assoc()) {
            throw new DomainException('Selecciona un cliente válido para el ticket.');
        }
    } else {
        $documentType = $type === 'BOLETA' ? 'DNI' : 'RUC';
        $length = $type === 'BOLETA' ? 8 : 11;
        if (!preg_match('/^[0-9]{' . $length . '}$/D', $document)) {
            throw new DomainException("Para emitir " . strtolower($type) . ", ingresa un $documentType de $length dígitos.");
        }

        $client = $conexion->prepare('SELECT id_cliente FROM cliente
            WHERE tipo_doc = ? AND numero_doc = ? ORDER BY id_cliente LIMIT 1');
        stmtExecute($client, [$documentType, $document]);
        $registered = $client->get_result()->fetch_assoc();
        if ($registered) {
            $customer = $registered['id_cliente'];
        } else {
            if (!preg_match('/^[^\p{C}]{1,145}$/uD', $customerName)) {
                $label = $type === 'BOLETA' ? 'el nombre completo' : 'la razón social';
                throw new DomainException("Ingresa $label del cliente para registrar este $documentType.");
            }
            $client = $conexion->prepare('INSERT INTO cliente (tipo_doc, numero_doc, nombre, direccion) VALUES (?, ?, ?, ?)');
            stmtExecute($client, [$documentType, $document, $customerName, $customerAddress !== '' ? $customerAddress : null]);
            $customer = $conexion->insert_id;
        }
    }

    $product = $conexion->prepare('SELECT nombre, precio_venta, stock, estado FROM producto WHERE id_producto = ? FOR UPDATE');
    $total = 0;
    foreach ($cart as $id => $item) {
        stmtExecute($product, [$id]);
        $data = $product->get_result()->fetch_assoc();
        if (!$data || $data['estado'] !== 'ACTIVO' || $data['stock'] < $item['cantidad']) {
            throw new DomainException('Un producto ya no tiene stock suficiente o está inactivo. Actualiza el catálogo.');
        }
        $price = (int) round($data['precio_venta'] * 100);
        if ($price < 0 || $price !== $item['precio']) {
            throw new DomainException('Cambió el precio de ' . $data['nombre'] . '. Actualiza el catálogo.');
        }
        $total += $price * $item['cantidad'];
        $cart[$id]['stock_anterior'] = (int) $data['stock'];
    }

    if ($method === 'Efectivo' && $cash < $total) {
        throw new DomainException('El monto recibido es menor que el total.');
    }
    $subtotal = $includesIgv ? (int) round($total * 100 / 118) : $total;
    $tax = $total - $subtotal;
    $date = date('Y-m-d H:i:s');

    $serieStmt = $conexion->prepare('SELECT serie, correlativo_actual FROM serie_comprobante WHERE tipo_comprobante = ? FOR UPDATE');
    stmtExecute($serieStmt, [$type]);
    $serieRow = $serieStmt->get_result()->fetch_assoc();
    if (!$serieRow) {
        $serie = $prefixes[$type];
        $correlativo = 1;
        $insSerie = $conexion->prepare('INSERT INTO serie_comprobante (tipo_comprobante, serie, correlativo_actual) VALUES (?, ?, 1)');
        stmtExecute($insSerie, [$type, $serie]);
    } else {
        $serie = $serieRow['serie'];
        $correlativo = (int) $serieRow['correlativo_actual'] + 1;
        $updSerie = $conexion->prepare('UPDATE serie_comprobante SET correlativo_actual = ? WHERE tipo_comprobante = ?');
        stmtExecute($updSerie, [$correlativo, $type]);
    }
    $number = $serie . '-' . str_pad((string) $correlativo, 8, '0', STR_PAD_LEFT);

    $sale = $conexion->prepare("INSERT INTO venta
        (serie, correlativo, numero_comprobante, tipo_comprobante, fecha_hora, subtotal, igv, total, CLIENTE_id_cliente, USUARIO_id_usuario, clave_operacion, caja_turno_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    stmtExecute($sale, [$serie, $correlativo, $number, $type, $date, $subtotal / 100, $tax / 100, $total / 100, $customer, $user, $operation, $shiftId]);
    $saleId = $conexion->insert_id;

    $detail = $conexion->prepare('INSERT INTO venta_detalle
        (cantidad, precio_unitario, subtotal, VENTA_id_venta, PRODUCTO_id_producto) VALUES (?, ?, ?, ?, ?)');
    $stock = $conexion->prepare('UPDATE producto SET stock = stock - ? WHERE id_producto = ?');
    foreach ($cart as $id => $item) {
        stmtExecute($detail, [$item['cantidad'], $item['precio'] / 100, $item['cantidad'] * $item['precio'] / 100, $saleId, $id]);
        $detailId = $detail->insert_id;
        stmtExecute($stock, [$item['cantidad'], $id]);
        kardexRecord($conexion, $id, 'VENTA', $item['stock_anterior'], $item['stock_anterior'] - $item['cantidad'],
            $user, $number, 'Salida por venta registrada.', 'VENTA:' . $detailId, $date);
    }

    $payment = $conexion->prepare('INSERT INTO pago
        (fecha_hora, monto, metodo_pago, VENTA_id_venta, monto_recibido) VALUES (?, ?, ?, ?, ?)');
    $received = $method === 'Efectivo' ? $cash / 100 : null;
    stmtExecute($payment, [$date, $total / 100, $method, $saleId, $received]);
    $conexion->commit();

    $facturacionResult = null;
    if ($type === 'BOLETA' || $type === 'FACTURA') {
        try {
            $facCfg = facturacionGetConfig($conexion);
            if (!empty($facCfg['activo']) && !empty($facCfg['auto_envio'])) {
                $facturacionResult = facturacionEnviarVenta($conexion, (int) $saleId);
            }
        } catch (Throwable $facEx) {
            error_log('Auto-envío Facturación APIsPERU: ' . $facEx->getMessage());
        }
    }

    respond(201, ['id' => $saleId, 'facturacion' => $facturacionResult]);
} catch (DomainException $exception) {
    $conexion->rollback();
    respond(409, ['error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    $conexion->rollback();
    if ($exception->getCode() === 1062 && isset($existing)) {
        stmtExecute($existing, [$operation, $user]);
        if ($sale = $existing->get_result()->fetch_assoc()) {
            respond(200, ['id' => $sale['id_venta']]);
        }
    }
    error_log('Registro de venta: ' . $exception->getMessage());
    respond(503, ['error' => 'No se pudo guardar la venta. Verifica la instalación de la base de datos y vuelve a intentar.']);
}
