<?php
date_default_timezone_set('America/Lima');

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'use_strict_mode' => 1,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
}

function hasActiveSession(): bool
{
    if (empty($_SESSION['id_usuario'])) {
        return false;
    }

    static $active = null;
    if ($active !== null) {
        return $active;
    }

    global $conexion, $db_error;
    require_once __DIR__ . '/../conexion.php';
    if ($db_error) {
        return $active = false;
    }

    $stmt = $conexion->prepare('SELECT nombre, login, rol, estado FROM usuario WHERE id_usuario = ?');
    $result = $stmt && $stmt->execute([(int) $_SESSION['id_usuario']]) ? $stmt->get_result() : false;
    if (!$result) {
        $db_error = true;
        return $active = false;
    }

    $account = $result->fetch_assoc();
    if (!$account || strtoupper($account['estado']) !== 'ACTIVO') {
        $_SESSION = [];
        return $active = false;
    }

    $_SESSION['nombre'] = $account['nombre'];
    $_SESSION['login'] = $account['login'];
    $_SESSION['rol'] = $account['rol'];
    return $active = true;
}

function requireLogin(): void
{
    if (!hasActiveSession()) {
        header('Location: acceso.php' . (!empty($GLOBALS['db_error']) ? '?error=conexion' : ''));
        exit;
    }
}

function isAdmin(): bool
{
    return ($_SESSION['rol'] ?? '') === 'Administrador';
}

function requireAdmin(): void
{
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Acceso reservado al administrador.');
    }
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function validFormToken($token): bool
{
    return is_string($token) && hash_equals(formToken(), $token);
}
