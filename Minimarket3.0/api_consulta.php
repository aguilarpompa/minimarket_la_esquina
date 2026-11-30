<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/api_config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function apiJson(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!hasActiveSession()) {
    apiJson(401, ['ok' => false, 'error' => 'Tu sesión terminó. Vuelve a iniciar sesión.']);
}

$tipo = strtolower(trim((string) ($_GET['tipo'] ?? '')));
$numero = preg_replace('/\D+/', '', (string) ($_GET['numero'] ?? ''));

if ($tipo === 'dni' && strlen($numero) !== 8) {
    apiJson(422, ['ok' => false, 'error' => 'El DNI debe tener exactamente 8 dígitos.']);
}
if ($tipo === 'ruc' && strlen($numero) !== 11) {
    apiJson(422, ['ok' => false, 'error' => 'El RUC debe tener exactamente 11 dígitos.']);
}
if (!in_array($tipo, ['dni', 'ruc'], true)) {
    apiJson(422, ['ok' => false, 'error' => 'Tipo de documento inválido. Usa dni o ruc.']);
}

$token = trim(getenv('MINIMARKET_API_TOKEN') ?: API_TOKEN);
$proveedor = strtolower(trim(getenv('MINIMARKET_API_PROVEEDOR') ?: API_PROVEEDOR));

// =========================================================================
// MODO PRUEBA AUTOMÁTICO (se activa solo si API_TOKEN está vacío)
// =========================================================================
if ($token === '') {
    $dnisDemo = [
        '33826248' => 'JUAN CARLOS PEREZ GOMEZ',
        '44397755' => 'ESTHER NATALIA MACHUCA CEVALLOS',
        '74859612' => 'CARLOS MENDOZA SILVA',
        '45871236' => 'MARIA FERNANDA TORRES',
    ];
    $rucsDemo = [
        '20487537871' => [
            'nombre' => 'INFORSYSTEMS COMPUTER S.A.C.',
            'direccion' => 'JR. SAN MARTIN NRO. 310 OTR. PUEBLO NUEVO - BAGUA GRANDE - UTCUBAMBA - AMAZONAS',
        ],
        '20603027613' => [
            'nombre' => 'NEO STORE PERU S.A.C.',
            'direccion' => 'CAL. LIBERTAD NRO. 172 SEC. MORRO SOLAR - JAEN - CAJAMARCA',
        ],
        '20100070970' => [
            'nombre' => 'ALICORP S.A.A.',
            'direccion' => 'AV. ARGENTINA NRO. 4793 - CARMEN DE LA LEGUA REYNOSO - CALLAO',
        ],
    ];

    if ($tipo === 'dni') {
        $nombre = $dnisDemo[$numero] ?? "CLIENTE DE PRUEBA DNI {$numero}";
        apiJson(200, [
            'ok' => true,
            'modo_prueba' => true,
            'tipo' => 'DNI',
            'numero' => $numero,
            'nombre' => $nombre,
            'direccion' => '',
        ]);
    } else {
        $empresa = $rucsDemo[$numero] ?? [
            'nombre' => "EMPRESA DE PRUEBA {$numero} S.A.C.",
            'direccion' => 'AV. CHACHAPOYAS NRO. 123 - BAGUA GRANDE - UTCUBAMBA - AMAZONAS',
        ];
        apiJson(200, [
            'ok' => true,
            'modo_prueba' => true,
            'tipo' => 'RUC',
            'numero' => $numero,
            'nombre' => $empresa['nombre'],
            'direccion' => $empresa['direccion'],
        ]);
    }
}

// =========================================================================
// CONSULTA REAL A API (cuando ya configuraste tu API_TOKEN)
// =========================================================================
if (!function_exists('curl_init')) {
    apiJson(500, ['ok' => false, 'error' => 'La extensión cURL de PHP no está habilitada en XAMPP.']);
}

$ch = curl_init();
if ($proveedor === 'apiperu') {
    $url = $tipo === 'dni' ? 'https://apiperu.dev/api/dni' : 'https://apiperu.dev/api/ruc';
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([$tipo => $numero]),
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
} else {
    $url = "https://dniruc.apisperu.com/api/v1/{$tipo}/{$numero}?token=" . urlencode($token);
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
}

$raw = curl_exec($ch);
$curlErr = curl_error($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($raw === false || $httpCode >= 500 || $httpCode === 0) {
    apiJson(502, ['ok' => false, 'error' => 'No se pudo conectar con la API externa. ' . $curlErr]);
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    apiJson(502, ['ok' => false, 'error' => 'Respuesta inválida de la API.']);
}

if ($proveedor === 'apiperu') {
    if (empty($data['success']) || empty($data['data'])) {
        apiJson(404, ['ok' => false, 'error' => $data['message'] ?? 'Documento no encontrado en la API.']);
    }
    $d = $data['data'];
    if ($tipo === 'dni') {
        $nombre = trim($d['nombre_completo'] ?? trim(($d['nombres'] ?? '') . ' ' . ($d['apellido_paterno'] ?? '') . ' ' . ($d['apellido_materno'] ?? '')));
        apiJson(200, ['ok' => true, 'tipo' => 'DNI', 'numero' => $numero, 'nombre' => $nombre, 'direccion' => '']);
    } else {
        apiJson(200, [
            'ok' => true,
            'tipo' => 'RUC',
            'numero' => $numero,
            'nombre' => trim((string) ($d['nombre_o_razon_social'] ?? '')),
            'direccion' => trim((string) ($d['direccion_completa'] ?? ($d['direccion'] ?? ''))),
        ]);
    }
}

if (isset($data['success']) && $data['success'] === false) {
    apiJson(404, ['ok' => false, 'error' => $data['message'] ?? 'Documento no encontrado en ApisPeru.']);
}

if ($tipo === 'dni') {
    $nombre = trim(($data['nombres'] ?? '') . ' ' . ($data['apellidoPaterno'] ?? '') . ' ' . ($data['apellidoMaterno'] ?? ''));
    if ($nombre === '') {
        apiJson(404, ['ok' => false, 'error' => 'No se encontraron datos para ese DNI.']);
    }
    apiJson(200, ['ok' => true, 'tipo' => 'DNI', 'numero' => $numero, 'nombre' => $nombre, 'direccion' => '']);
}

$razon = trim((string) ($data['razonSocial'] ?? ''));
if ($razon === '') {
    apiJson(404, ['ok' => false, 'error' => 'No se encontraron datos para ese RUC.']);
}
$dirParts = array_filter([
    trim((string) ($data['direccion'] ?? '')),
    trim((string) ($data['distrito'] ?? '')),
    trim((string) ($data['provincia'] ?? '')),
    trim((string) ($data['departamento'] ?? '')),
]);
apiJson(200, [
    'ok' => true,
    'tipo' => 'RUC',
    'numero' => $numero,
    'nombre' => $razon,
    'direccion' => implode(' - ', $dirParts),
]);