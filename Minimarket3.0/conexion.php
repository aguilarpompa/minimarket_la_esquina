<?php
$host = getenv('MINIMARKET_DB_HOST') ?: 'localhost';
$user = getenv('MINIMARKET_DB_USER') ?: 'root';
$password = getenv('MINIMARKET_DB_PASSWORD') ?: '';
$dbname = getenv('MINIMARKET_DB_NAME') ?: 'bd_minimarket';
$port = (int) (getenv('MINIMARKET_DB_PORT') ?: 3306);

mysqli_report(MYSQLI_REPORT_OFF);
$conexion = mysqli_init();

if ($host !== 'localhost' && $host !== '127.0.0.1') {
    $conexion->ssl_set(null, null, '/etc/ssl/certs/ca-certificates.crt', null, null);
    $conectado = @$conexion->real_connect($host, $user, $password, $dbname, $port, null, MYSQLI_CLIENT_SSL);
} else {
    $conectado = @$conexion->real_connect($host, $user, $password, $dbname, $port);
}

$db_error = !$conectado || $conexion->connect_errno !== 0 || !$conexion->set_charset('utf8mb4');
