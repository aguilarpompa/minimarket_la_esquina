<?php
require __DIR__ . '/includes/session.php';
requireAdmin();
require_once __DIR__ . '/conexion.php';

function saveUserDetails(mysqli $db, int $editorId, int $targetId, array $details, ?string $hash): string
{
    $failure = 'No se pudieron guardar los datos del usuario.';
    if (!$db->begin_transaction()) {
        return $failure;
    }

    $saved = false;
    try {
        // Bloquea ambas cuentas para comprobar los permisos durante el guardado.
        $lock = $db->prepare('SELECT id_usuario, rol, estado FROM usuario WHERE id_usuario IN (?, ?) ORDER BY id_usuario FOR UPDATE');
        $result = $lock && stmtExecute($lock, [$editorId, $targetId]) ? $lock->get_result() : false;
        if (!$result) {
            return $failure;
        }
        $accounts = array_column($result->fetch_all(MYSQLI_ASSOC), null, 'id_usuario');
        $editor = $accounts[$editorId] ?? null;
        if (!$editor || $editor['rol'] !== 'Administrador' || strtoupper($editor['estado']) !== 'ACTIVO') {
            return 'Tu cuenta ya no tiene permiso para editar usuarios.';
        }
        if (!isset($accounts[$targetId])) {
            return 'La cuenta seleccionada ya no está disponible.';
        }

        $stmt = $db->prepare('UPDATE usuario SET nombre = ?, login = ?, rol = ?, estado = ?,
            password = COALESCE(?, password) WHERE id_usuario = ?');
        if (!$stmt || !stmtExecute($stmt, [...$details, $hash, $targetId])) {
            return $stmt && $stmt->errno === 1062 ? 'Ese nombre de usuario ya existe.' : $failure;
        }

        $saved = $db->commit();
        return $saved ? '' : $failure;
    } finally {
        if (!$saved) {
            $db->rollback();
        }
    }
}

$notice = $_SESSION['usuario_aviso'] ?? '';
unset($_SESSION['usuario_aviso']);

$userRows = $db_error ? false : $conexion->query('SELECT id_usuario, nombre, login, rol, estado FROM usuario ORDER BY nombre, id_usuario');
$users = $userRows ? array_column($userRows->fetch_all(MYSQLI_ASSOC), null, 'id_usuario') : [];
$changingPassword = isset($_GET['cambiar']);
$editing = !$changingPassword && isset($_GET['editar']);
$action = $changingPassword ? 'cambiar' : 'editar';
$targetId = filter_input(INPUT_GET, $action, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$selected = $targetId ? ($users[$targetId] ?? null) : null;
$editorId = (int) $_SESSION['id_usuario'];
$ownAccount = $editing && $targetId === $editorId;
$error = ($editing || $changingPassword) && !$selected ? 'Selecciona una cuenta de la lista.' : '';
$name = $selected['nombre'] ?? '';
$login = $selected['login'] ?? '';
$role = $selected['rol'] ?? 'Cajero';
$state = strtoupper($selected['estado'] ?? 'ACTIVO') === 'ACTIVO' ? 'ACTIVO' : 'INACTIVO';

if (!$db_error && $_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    if (!validFormToken($_POST['csrf'] ?? null)) {
        $error = 'El formulario venció. Vuelve a ingresar los datos.';
    } else {
        if (!$changingPassword) {
            $name = is_string($_POST['nombre'] ?? null) ? trim($_POST['nombre']) : '';
            $login = is_string($_POST['login'] ?? null) ? trim($_POST['login']) : '';
            if (!$editing || $login !== $selected['login']) {
                $login = strtolower($login);
            }
            $role = $_POST['rol'] ?? ($ownAccount ? 'Administrador' : '');
        }
        if ($editing) {
            $state = $_POST['estado'] ?? ($ownAccount ? 'ACTIVO' : '');
        }
        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['confirmar_password'] ?? '';
        $setPassword = !$editing || $password !== '' || $confirmation !== '';
        $message = '';

        if (!$changingPassword && !preg_match('/\A[^\p{C}]{1,145}\z/u', $name)) {
            $error = 'Escribe un nombre de hasta 145 caracteres.';
        } elseif (!$changingPassword && (!$editing || $login !== $selected['login'])
            && !preg_match('/\A[a-z0-9][a-z0-9._-]{2,44}\z/', $login)) {
            $error = 'El usuario debe tener entre 3 y 45 caracteres y empezar con una letra o un número.';
        } elseif (!$changingPassword && !in_array($role, ['Cajero', 'Administrador'], true)) {
            $error = 'Selecciona un perfil válido.';
        } elseif ($editing && !in_array($state, ['ACTIVO', 'INACTIVO'], true)) {
            $error = 'Selecciona un estado válido.';
        } elseif ($ownAccount && ($role !== 'Administrador' || $state !== 'ACTIVO')) {
            $error = 'Tu cuenta debe seguir activa con el perfil de administrador.';
        } elseif ($setPassword && (!is_string($password) || strlen($password) > 72
            || trim($password) === '' || !preg_match('/\A[^\p{Cc}]{8,}\z/u', $password))) {
            $error = 'Usa una contraseña de al menos 8 caracteres y un máximo de 72 bytes.';
        } elseif ($setPassword && $password !== $confirmation) {
            $error = 'Las contraseñas deben coincidir.';
        }

        $hash = null;
        if ($error === '' && $setPassword) {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $column = $conexion->query("SHOW COLUMNS FROM usuario LIKE 'password'");
            $definition = $column ? $column->fetch_assoc() : null;
            $capacity = (int) filter_var($definition['Type'] ?? '', FILTER_SANITIZE_NUMBER_INT);
            if ($capacity < strlen($hash)) {
                $error = 'La base de datos necesita la columna password de usuario con longitud VARCHAR(255).';
            }
        }

        if ($error === '' && $editing) {
            $error = saveUserDetails($conexion, $editorId, $targetId, [$name, $login, $role, $state], $hash);
            $message = ($setPassword ? 'Datos y contraseña guardados para ' : 'Datos guardados para ') . $login . '.';
        } elseif ($error === '') {
            if ($changingPassword) {
                $stmt = $conexion->prepare('UPDATE usuario SET password = ? WHERE id_usuario = ?');
                $params = [$hash, $targetId];
            } else {
                $stmt = $conexion->prepare("INSERT INTO usuario (nombre, login, password, estado, rol)
                    VALUES (?, ?, ?, 'ACTIVO', ?)");
                $params = [$name, $login, $hash, $role];
            }
            if (!$stmt || !stmtExecute($stmt, $params) || $stmt->affected_rows !== 1) {
                $error = $stmt && $stmt->errno === 1062 ? 'Ese nombre de usuario ya existe.' : 'No se pudo guardar el cambio.';
            } else {
                $message = $changingPassword
                    ? 'Contraseña actualizada para ' . $selected['login'] . '.'
                    : 'Cuenta creada. Ya puedes ingresar como ' . $login . '.';
            }
        }
        if ($error === '') {
            $_SESSION['usuario_aviso'] = $message;
            header('Location: usuarios.php', true, 303);
            exit;
        }
    }
}

require __DIR__ . '/includes/header.php';
?>
<header class="module-heading">
    <div>
        <span class="section-label">Administración</span>
        <h1>Usuarios</h1>
        <p>Crea cuentas, edita sus datos y actualiza sus contraseñas.</p>
    </div>
    <a class="btn btn-outline-primary" href="reportes.php#ventas-empleados">
        <i class="fa-solid fa-chart-column me-2" aria-hidden="true"></i>Ventas por empleado
    </a>
</header>

<?php if ($notice): ?><p class="alert alert-success" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert alert-warning" role="alert"><?= e($error) ?></p><?php endif; ?>

<div class="row g-3">
    <div class="col-xl-5">
        <section class="modern-card p-3 p-md-4" aria-labelledby="user-form-title">
            <h2 class="h5 mb-2" id="user-form-title"><?= $changingPassword ? 'Cambiar contraseña' : ($editing ? 'Editar usuario' : 'Nuevo usuario') ?></h2>
            <?php if (($editing || $changingPassword) && !$selected): ?>
                <a class="btn btn-light" href="usuarios.php">Volver a Usuarios</a>
            <?php else: ?>
                <?php if ($changingPassword): ?>
                    <p class="small text-muted"><?= e($selected['nombre']) ?> · <strong><?= e($selected['login']) ?></strong></p>
                <?php elseif ($ownAccount): ?>
                    <p class="small text-muted">Tu perfil y tu estado están protegidos para mantener tu acceso de administrador.</p>
                <?php elseif (!$editing): ?>
                    <p class="small text-muted">Elige Cajero para personal que atiende la caja y registra ventas.</p>
                <?php endif; ?>
                <form class="row g-3" method="post" action="usuarios.php<?= $selected ? '?' . $action . '=' . $targetId : '' ?>">
                    <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                    <?php if (!$changingPassword): ?>
                        <div class="col-12">
                            <label class="form-label" for="nombre">Nombre completo</label>
                            <input class="form-control" type="text" id="nombre" name="nombre" value="<?= e($name) ?>" maxlength="145" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="login">Usuario</label>
                            <input class="form-control" type="text" id="login" name="login" value="<?= e($login) ?>"
                                autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="45" aria-describedby="login-help"
                                <?php if (!$editing): ?>pattern="[A-Za-z0-9][A-Za-z0-9._\-]{2,44}" minlength="3"<?php endif; ?> required>
                            <div class="form-text" id="login-help">Ejemplo <strong>cajero2</strong></div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="rol">Perfil</label>
                            <select class="form-select" id="rol" name="rol" <?= $ownAccount ? 'disabled' : 'required' ?>>
                                <option value="Cajero">Cajero</option>
                                <option value="Administrador"<?= $role === 'Administrador' ? ' selected' : '' ?>>Administrador</option>
                            </select>
                        </div>
                        <?php if ($editing): ?>
                            <div class="col-sm-6">
                                <label class="form-label" for="estado">Estado</label>
                                <select class="form-select" id="estado" name="estado" <?= $ownAccount ? 'disabled' : 'required' ?>>
                                    <option value="ACTIVO">Activo</option>
                                    <option value="INACTIVO"<?= $state === 'INACTIVO' ? ' selected' : '' ?>>Inactivo</option>
                                </select>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <div class="col-sm-6">
                        <label class="form-label" for="password"><?= $selected ? 'Nueva contraseña' : 'Contraseña' ?></label>
                        <div class="input-group">
                            <input class="form-control" type="password" id="password" name="password"
                                autocomplete="new-password" minlength="8" maxlength="72" aria-describedby="password-help" <?= $editing ? '' : 'required' ?>>
                            <button class="btn btn-outline-primary" type="button" aria-controls="password"
                                aria-label="Mostrar contraseña" title="Mostrar contraseña" data-password-toggle="contraseña" hidden>
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="form-text" id="password-help">
                            <?= $editing ? 'Opcional. Usa al menos 8 caracteres para la nueva contraseña.' : 'Mínimo 8 caracteres.' ?>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="confirmar_password">Repite la contraseña</label>
                        <div class="input-group">
                            <input class="form-control" type="password" id="confirmar_password" name="confirmar_password"
                                autocomplete="new-password" minlength="8" maxlength="72" <?= $editing ? '' : 'required' ?>>
                            <button class="btn btn-outline-primary" type="button" aria-controls="confirmar_password"
                                aria-label="Mostrar confirmación" title="Mostrar confirmación" data-password-toggle="confirmación" hidden>
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-2">
                        <button class="btn btn-brand-primary" type="submit">
                            <?= $changingPassword ? 'Guardar contraseña' : ($editing ? 'Guardar cambios' : 'Crear usuario') ?>
                        </button>
                        <?php if ($selected): ?><a class="btn btn-light" href="usuarios.php">Cancelar</a><?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-xl-7">
        <section class="modern-card" aria-labelledby="users-title">
            <div class="p-3 border-bottom">
                <h2 class="h5 mb-0" id="users-title">Usuarios registrados</h2>
            </div>
            <?php if (!$userRows): ?>
                <p class="alert alert-warning m-3" role="alert">No se pudo cargar la lista de usuarios.</p>
            <?php elseif (!$users): ?>
                <p class="text-muted p-3 mb-0">Aún no hay usuarios registrados.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th scope="col">Nombre</th><th scope="col">Usuario</th><th scope="col">Perfil</th><th scope="col">Estado</th><th scope="col">Acción</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <?php $active = strtoupper($user['estado']) === 'ACTIVO'; ?>
                                <tr>
                                    <th scope="row"><?= e($user['nombre']) ?></th>
                                    <td><?= e($user['login']) ?></td>
                                    <td><?= e($user['rol']) ?></td>
                                    <td><span class="badge-custom <?= $active ? 'badge-success-soft' : 'badge-neutral-soft' ?>"><?= $active ? 'Activo' : 'Inactivo' ?></span></td>
                                    <td>
                                        <a class="btn btn-outline-primary btn-sm text-nowrap" href="usuarios.php?editar=<?= (int) $user['id_usuario'] ?>">
                                            Editar<span class="visually-hidden"> a <?= e($user['login']) ?></span>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
<script>
document.querySelectorAll('[data-password-toggle]').forEach(button => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    const icon = button.querySelector('i');
    button.hidden = false;
    button.addEventListener('click', () => {
        const showing = input.type === 'password';
        input.type = showing ? 'text' : 'password';
        const action = showing ? 'Ocultar' : 'Mostrar';
        const label = action + ' ' + button.dataset.passwordToggle;
        button.setAttribute('aria-label', label);
        button.title = label;
        icon.classList.toggle('fa-eye', !showing);
        icon.classList.toggle('fa-eye-slash', showing);
    });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
