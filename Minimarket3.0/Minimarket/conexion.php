<?php
$host = getenv('MINIMARKET_DB_HOST') ?: 'localhost';
$user = getenv('MINIMARKET_DB_USER') ?: 'root';
$password = getenv('MINIMARKET_DB_PASSWORD') ?: '';
$dbname = getenv('MINIMARKET_DB_NAME') ?: 'bd_minimarket';
$port = (int) (getenv('MINIMARKET_DB_PORT') ?: 3306);

mysqli_report(MYSQLI_REPORT_OFF);
$conexion = @new mysqli($host, $user, $password, $dbname, $port);
$db_error = $conexion->connect_errno !== 0 || !$conexion->set_charset('utf8mb4');
