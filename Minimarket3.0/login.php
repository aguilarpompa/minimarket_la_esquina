<?php
require __DIR__ . '/includes/session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: acceso.php');
    exit;
}

require __DIR__ . '/conexion.php';
if ($db_error) {
    header('Location: acceso.php?error=conexion');
    exit;
}

$login = is_string($_POST['login'] ?? null) ? trim($_POST['login']) : '';
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

if ($login !== '' && $password !== '' && validFormToken($_POST['csrf'] ?? null)) {
    $stmt = $conexion->prepare('SELECT id_usuario, nombre, login, password, estado, rol FROM usuario WHERE login = ?');
    if (!$stmt) {
        header('Location: acceso.php?error=conexion');
        exit;
    }
    $stmt->bind_param('s', $login);
    $result = $stmt->execute() ? $stmt->get_result() : false;
    $row = $result ? $result->fetch_assoc() : null;
    if ($row && strtoupper($row['estado']) === 'ACTIVO') {
        $stored = $row['password'];
        // Las instalaciones antiguas todavía pueden tener contraseñas en texto plano.
        $isHashed = password_get_info($stored)['algo'] !== null;
        $verified = $isHashed ? password_verify($password, $stored) : hash_equals($stored, $password);
        if ($verified) {
            $column = $isHashed ? null : $conexion->query("SHOW COLUMNS FROM usuario LIKE 'password'");
            $canStoreHash = $column && (int) filter_var($column->fetch_assoc()['Type'], FILTER_SANITIZE_NUMBER_INT) >= 60;
            if ($canStoreHash && strlen($password) <= 72 && ($upgrade = $conexion->prepare(
                'UPDATE usuario SET password = ? WHERE id_usuario = ? AND BINARY password = ?'
            ))) {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $upgrade->bind_param('sis', $hash, $row['id_usuario'], $stored);
                $upgrade->execute();
            }
            session_regenerate_id(true);
            $_SESSION = array_intersect_key($row, array_flip(['id_usuario', 'nombre', 'rol', 'login']));
            header('Location: ' . (isAdmin() ? 'dashboard.php' : 'ventas.php'));
            exit;
        }
    }
}

header('Location: acceso.php?error=credenciales');
