<?php
require_once __DIR__ . '/../includes/auth_layout.php';

// Hash de relleno (contraseña "password", costo 10). Se verifica cuando el correo no existe,
// para que la respuesta tarde lo mismo y no se pueda adivinar qué correos están registrados.
const HASH_RELLENO = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

$usuario = usuarioActual();
$errores = [];
$correo = '';
$volver = destinoSeguro($_GET['volver'] ?? ($_POST['volver'] ?? ''));

if (!$usuario && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf()) {
        $errores['general'] = 'El formulario expiró. Vuelve a intentarlo.';
    } else {
        $correo = mb_strtolower(trim((string) ($_POST['correo'] ?? '')));
        $clave  = (string) ($_POST['contrasena'] ?? '');

        if ($correo === '' || $clave === '') {
            $errores['general'] = 'Escribe tu correo y tu contraseña.';
        } else {
            try {
                $pdo = conectar();
                $consulta = $pdo->prepare(
                    'SELECT id, nombres, apellidos, correo, hash_contrasena, rol, activo
                     FROM usuarios WHERE correo = :correo LIMIT 1'
                );
                $consulta->execute([':correo' => $correo]);
                $fila = $consulta->fetch();

                $claveCorrecta = password_verify($clave, $fila['hash_contrasena'] ?? HASH_RELLENO);
                if ($fila && $claveCorrecta && (int) $fila['activo'] === 1) {
                    if (password_needs_rehash($fila['hash_contrasena'], PASSWORD_DEFAULT)) {
                        $pdo->prepare('UPDATE usuarios SET hash_contrasena = :hash WHERE id = :id')
                            ->execute([':hash' => password_hash($clave, PASSWORD_DEFAULT), ':id' => $fila['id']]);
                    }
                    abrirSesionDeUsuario($fila);
                    header('Location: ' . $volver);
                    exit;
                }
                if (!isset($errores['general'])) {
                    $errores['general'] = 'Correo o contraseña incorrectos.';
                }
            } catch (PDOException $ex) {
                error_log('PixelLoot login: ' . $ex->getMessage());
                $errores['general'] = 'No pudimos iniciar sesión en este momento. Inténtalo de nuevo más tarde.';
            }
        }
    }
}

$aviso = tomarFlash();

abrirPaginaAuth('Iniciar sesión', false, ['assets/auth.js']);
if ($usuario) {
    panelSesionActiva($usuario);
} else {
?>
    <div class="eyebrow">BIENVENIDO DE VUELTA</div>
    <h1>Inicia <span>sesión</span></h1>
    <p class="auth-lead">Entra a tu cuenta de cliente, vendedor o administrador.</p>

    <?php mostrarFlash($aviso); ?>
    <?php if (isset($errores['general'])): ?><div class="auth-alert" role="alert"><?= e($errores['general']) ?></div><?php endif; ?>

    <form method="post" action="login.php" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="volver" value="<?= e($volver) ?>">
        <div class="field">
            <label for="correo">Correo electrónico</label>
            <input id="correo" name="correo" type="email" maxlength="190" autocomplete="email" required value="<?= e($correo) ?>">
        </div>
        <div class="field">
            <label for="contrasena">Contraseña</label>
            <div class="password-control">
                <input id="contrasena" name="contrasena" type="password" maxlength="72" autocomplete="current-password" required>
                <button class="password-toggle" type="button" data-password-toggle aria-controls="contrasena" aria-pressed="false">Mostrar</button>
            </div>
        </div>
        <button type="submit" class="primary-button auth-submit">Entrar <span>→</span></button>
    </form>

    <p class="auth-switch">¿Aún no tienes cuenta? <a href="registro.php">Regístrate</a></p>
    <div class="auth-actions auth-actions--top"><a class="secondary-button" href="index.php?explorar=1">Explorar la tienda como invitado</a></div>
<?php
}
cerrarPaginaAuth();
