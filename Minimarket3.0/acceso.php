<?php
require __DIR__ . '/includes/session.php';

if (hasActiveSession()) {
    header('Location: ' . (isAdmin() ? 'dashboard.php' : 'ventas.php'));
    exit;
}
$error = !empty($db_error) ? 'conexion' : ($_GET['error'] ?? '');
if (!in_array($error, ['conexion', 'credenciales'], true)) {
    $error = '';
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso al sistema | Minimarket A la Vuelta</title>
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
    <link rel="stylesheet" href="assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/fontawesome.min.css">
    <link rel="stylesheet" href="assets/css/a-la-vuelta.css">
</head>
<body class="access-page">
    <main class="access-card" aria-labelledby="access-title">
        <div class="access-brand">
            <span class="access-brand-label">Punto de venta</span>
            <div class="access-logo">
                <img src="assets/img/logo-a-la-vuelta.png" width="2172" height="724" alt="Minimarket A la Vuelta">
            </div>
            <p class="access-note">Caja, inventario y ventas en un solo lugar.</p>
        </div>

        <div class="access-form">
            <header class="access-heading">
                <span class="section-label">Acceso para el personal</span>
                <h1 id="access-title">Acceso al sistema</h1>
                <p>Ingresa a la caja y al inventario de tu tienda.</p>
            </header>

            <?php if ($error !== ''): ?>
                <p class="alert alert-danger" role="alert">
                    <?= $error === 'conexion'
                        ? 'La base de datos no está disponible. Verifica MySQL y la instalación.'
                        : 'Verifica tu usuario y contraseña o consulta con el administrador.' ?>
                </p>
            <?php endif; ?>

            <form action="login.php" method="post">
                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                <div class="mb-3">
                    <label for="login" class="form-label fw-semibold">Usuario</label>
                    <input class="form-control" type="text" id="login" name="login" autocomplete="username" required autofocus>
                </div>
                <div class="mb-4">
                    <label for="password" class="form-label fw-semibold">Contraseña</label>
                    <div class="input-group">
                        <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
                        <button class="btn btn-outline-primary" type="button" id="passwordToggle" aria-controls="password"
                            aria-label="Mostrar contraseña" title="Mostrar contraseña" hidden>
                            <i class="fa-solid fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                <button class="btn btn-brand-primary w-100" type="submit">
                    Ingresar <span aria-hidden="true">→</span>
                </button>
            </form>
        </div>
    </main>
    <script>
    const passwordToggle = document.getElementById('passwordToggle');
    const passwordInput = document.getElementById('password');
    const passwordIcon = passwordToggle.querySelector('i');
    passwordToggle.hidden = false;
    passwordToggle.addEventListener('click', () => {
        const showing = passwordInput.type === 'password';
        passwordInput.type = showing ? 'text' : 'password';
        const label = showing ? 'Ocultar contraseña' : 'Mostrar contraseña';
        passwordToggle.setAttribute('aria-label', label);
        passwordToggle.title = label;
        passwordIcon.classList.toggle('fa-eye', !showing);
        passwordIcon.classList.toggle('fa-eye-slash', showing);
    });
    </script>
</body>
</html>
