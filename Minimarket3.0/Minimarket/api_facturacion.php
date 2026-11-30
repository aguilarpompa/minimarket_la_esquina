<?php
require __DIR__ . '/includes/session.php';
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/includes/facturacion_apisperu.php';

function facJson(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!hasActiveSession()) {
    facJson(401, ['ok' => false, 'error' => 'Tu sesión terminó. Vuelve a iniciar sesión.']);
}
if (!empty($db_error)) {
    facJson(503, ['ok' => false, 'error' => 'La base de datos no está disponible.']);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$cashierId = isAdmin() ? null : (int) $_SESSION['id_usuario'];

if ($method === 'POST') {
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? null);
    if (!validFormToken($csrf)) {
        facJson(403, ['ok' => false, 'error' => 'El formulario venció. Recarga la página e intenta de nuevo.']);
    }

    $body = json_decode(file_get_contents('php://input', false, null, 0, 16384), true);
    $accion = strtolower(trim((string) ($body['accion'] ?? $_POST['accion'] ?? '')));
    $saleId = filter_var($body['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$saleId) {
        facJson(422, ['ok' => false, 'error' => 'ID de venta inválido.']);
    }

    $loaded = facturacionLoadSale($conexion, (int) $saleId, $cashierId);
    if (!$loaded) {
        facJson(404, ['ok' => false, 'error' => 'No se encontró ese comprobante o no tienes permiso para consultarlo.']);
    }

    try {
        if ($accion === 'enviar') {
            $res = facturacionEnviarVenta($conexion, (int) $saleId);
            facJson(200, $res);
        }
        if ($accion === 'estado') {
            $res = facturacionConsultarEstado($conexion, (int) $saleId);
            facJson(200, $res);
        }
        facJson(422, ['ok' => false, 'error' => 'Acción no reconocida.']);
    } catch (Throwable $e) {
        error_log('API Facturación: ' . $e->getMessage());
        facJson(400, ['ok' => false, 'error' => $e->getMessage()]);
    }
}

if ($method !== 'GET') {
    header('Allow: GET, POST');
    facJson(405, ['ok' => false, 'error' => 'Método no permitido.']);
}

$accion = strtolower(trim((string) ($_GET['accion'] ?? '')));
$saleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$saleId) {
    http_response_code(422);
    exit('ID de venta inválido.');
}

$loaded = facturacionLoadSale($conexion, (int) $saleId, $cashierId);
if (!$loaded) {
    http_response_code(404);
    exit('Comprobante no encontrado.');
}

try {
    if ($accion === 'pdf') {
        $res = facturacionObtenerPdf($conexion, (int) $saleId);
        if (!$res['ok']) {
            http_response_code(400);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>PDF APIsPERU</title><link rel="stylesheet" href="assets/vendor/bootstrap.min.css"></head><body class="p-4">';
            echo '<div class="alert alert-warning"><strong>APIsPERU PDF:</strong> ' . e($res['error']) . '</div>';
            echo '<a class="btn btn-primary" href="ticket.php?id=' . (int) $saleId . '">Volver al comprobante</a>';
            echo '</body></html>';
            exit;
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $res['filename'] . '"');
        header('Cache-Control: no-store');
        echo $res['content'];
        exit;
    }

    if ($accion === 'xml') {
        $res = facturacionObtenerXml($conexion, (int) $saleId);
        if (!$res['ok']) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=utf-8');
            exit($res['error']);
        }
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $res['filename'] . '"');
        header('Cache-Control: no-store');
        echo $res['content'];
        exit;
    }

    if ($accion === 'cdr') {
        $fac = $loaded['facturacion'];
        if (!$fac || empty($fac['cdr_zip_base64'])) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Este comprobante aún no cuenta con un CDR de SUNAT descargado.');
        }
        $binary = base64_decode((string) $fac['cdr_zip_base64'], true);
        if ($binary === false) {
            http_response_code(500);
            exit('El archivo CDR guardado está dañado.');
        }
        $cfg = facturacionGetConfig($conexion);
        $filename = 'R-' . $cfg['empresa_ruc'] . '-' . $fac['tipo_doc'] . '-' . $fac['serie'] . '-' . $fac['correlativo'] . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');
        echo $binary;
        exit;
    }

    if ($accion === 'json') {
        $cfg = facturacionGetConfig($conexion);
        $payload = facturacionBuildPayload($loaded['sale'], $loaded['details'], $cfg);
        facJson(200, [
            'ok' => true,
            'endpoint' => $cfg['api_url'] . '/invoice/send',
            'modo' => $cfg['api_token'] !== '' ? 'REAL' : 'DEMO',
            'payload' => $payload,
            'facturacion' => $loaded['facturacion'] ? [
                'estado_sunat' => $loaded['facturacion']['estado_sunat'],
                'codigo_sunat' => $loaded['facturacion']['codigo_sunat'],
                'mensaje_sunat' => $loaded['facturacion']['mensaje_sunat'],
                'hash_cpe' => $loaded['facturacion']['hash_cpe'],
                'enviado_en' => $loaded['facturacion']['enviado_en'],
            ] : null,
        ]);
    }

    http_response_code(422);
    exit('Acción no válida.');
} catch (Throwable $e) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit($e->getMessage());
}
