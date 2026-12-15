<?php
require_once __DIR__ . '/../includes/auth_layout.php';

$usuario = usuarioActual();
$errores = [];
$datos = [
    'nombres'   => '',
    'apellidos' => '',
    'correo'    => '',
    'rol'       => (($_GET['rol'] ?? '') === 'vendedor') ? 'vendedor' : 'cliente',
];

if (!$usuario && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf()) {
        $errores['general'] = 'El formulario expiró. Vuelve a intentarlo.';
    } else {
        $datos['nombres']   = trim((string) ($_POST['nombres'] ?? ''));
        $datos['apellidos'] = trim((string) ($_POST['apellidos'] ?? ''));
        $datos['correo']    = mb_strtolower(trim((string) ($_POST['correo'] ?? '')));
        $datos['rol']       = (($_POST['rol'] ?? '') === 'vendedor') ? 'vendedor' : 'cliente';
        $clave     = (string) ($_POST['contrasena'] ?? '');
        $confirmar = (string) ($_POST['confirmar'] ?? '');

        $patronNombre = '/^[\p{L}\p{M}][\p{L}\p{M}\' .-]{1,79}$/u';
        if (!preg_match($patronNombre, $datos['nombres'])) {
            $errores['nombres'] = 'Escribe tus nombres (entre 2 y 80 letras).';
        }
        if (!preg_match($patronNombre, $datos['apellidos'])) {
            $errores['apellidos'] = 'Escribe tus apellidos (entre 2 y 80 letras).';
        }
        if ($datos['correo'] === '' || mb_strlen($datos['correo']) > 190 || !filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
            $errores['correo'] = 'Escribe un correo válido.';
        }
        if (strlen($clave) < 8) {
            $errores['contrasena'] = 'La contraseña debe tener al menos 8 caracteres.';
        } elseif (strlen($clave) > 72) {
            $errores['contrasena'] = 'La contraseña no puede superar los 72 caracteres.';
        } elseif (!preg_match('/\p{L}/u', $clave) || !preg_match('/\d/', $clave)) {
            $errores['contrasena'] = 'Usa letras y números en tu contraseña.';
        }
        if (!isset($errores['contrasena']) && $clave !== $confirmar) {
            $errores['confirmar'] = 'Las contraseñas no coinciden.';
        }

        if (!$errores) {
            try {
                $pdo = conectar();
                $consulta = $pdo->prepare(
                    'INSERT INTO usuarios (nombres, apellidos, correo, hash_contrasena, rol)
                     VALUES (:nombres, :apellidos, :correo, :hash, :rol)'
                );
                $consulta->execute([
                    ':nombres'   => $datos['nombres'],
                    ':apellidos' => $datos['apellidos'],
                    ':correo'    => $datos['correo'],
                    ':hash'      => password_hash($clave, PASSWORD_DEFAULT),
                    ':rol'       => $datos['rol'],
                ]);
                abrirSesionDeUsuario([
                    'id'        => $pdo->lastInsertId(),
                    'nombres'   => $datos['nombres'],
                    'apellidos' => $datos['apellidos'],
                    'correo'    => $datos['correo'],
                    'rol'       => $datos['rol'],
                ]);
                header('Location: index.php');
                exit;
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $errores['correo'] = 'Ya existe una cuenta con este correo.';
                } else {
                    error_log('PixelLoot registro: ' . $ex->getMessage());
                    $errores['general'] = 'No pudimos crear la cuenta en este momento. Inténtalo de nuevo más tarde.';
                }
            }
        }
    }
}

abrirPaginaAuth('Crear cuenta', false, ['assets/auth.js']);
if ($usuario) {
    panelSesionActiva($usuario);
} else {
    ?>
    <div class="eyebrow">ÚNETE A LA COMUNIDAD</div>
    <h1>Crea tu <span>cuenta</span></h1>
    <p class="auth-lead">Compra, gana puntos o publica tus propios productos.</p>

    <?php if (isset($errores['general'])) :
        ?><div class="auth-alert" role="alert"><?= e($errores['general']) ?></div><?php
    endif; ?>

    <form method="post" action="registro.php" novalidate>
        <?= campoCsrf() ?>

        <fieldset class="role-picker">
            <legend>¿Cómo quieres usar PixelLoot?</legend>
            <label class="role-option">
                <input type="radio" name="rol" value="cliente"<?= $datos['rol'] === 'cliente' ? ' checked' : '' ?>>
                <span><b>Cliente</b><small>Compra periféricos y licencias y gana puntos.</small></span>
            </label>
            <label class="role-option">
                <input type="radio" name="rol" value="vendedor"<?= $datos['rol'] === 'vendedor' ? ' checked' : '' ?>>
                <span><b>Vendedor</b><small>Publica tus productos en la tienda.</small></span>
            </label>
        </fieldset>

        <div class="field-row">
            <div class="field">
                <label for="nombres">Nombres</label>
                <input id="nombres" name="nombres" type="text" maxlength="80" autocomplete="given-name" required value="<?= e($datos['nombres']) ?>"<?= atributosError($errores, 'nombres') ?>>
                <?= errorCampo($errores, 'nombres') ?>
            </div>
            <div class="field">
                <label for="apellidos">Apellidos</label>
                <input id="apellidos" name="apellidos" type="text" maxlength="80" autocomplete="family-name" required value="<?= e($datos['apellidos']) ?>"<?= atributosError($errores, 'apellidos') ?>>
                <?= errorCampo($errores, 'apellidos') ?>
            </div>
        </div>

        <div class="field">
            <label for="correo">Correo electrónico</label>
            <input id="correo" name="correo" type="email" maxlength="190" autocomplete="email" required value="<?= e($datos['correo']) ?>"<?= atributosError($errores, 'correo') ?>>
            <?= errorCampo($errores, 'correo') ?>
        </div>

        <div class="field">
            <label for="contrasena">Contraseña</label>
            <div class="password-control">
                <input id="contrasena" name="contrasena" type="password" maxlength="72" autocomplete="new-password" required aria-describedby="ayuda-clave"<?= isset($errores['contrasena']) ? ' aria-invalid="true"' : '' ?>>
                <button class="password-toggle" type="button" data-password-toggle aria-controls="contrasena" aria-pressed="false">Mostrar</button>
            </div>
            <p class="field-hint" id="ayuda-clave">Mínimo 8 caracteres, con letras y números.</p>
            <?= errorCampo($errores, 'contrasena') ?>
        </div>

        <div class="field">
            <label for="confirmar">Confirmar contraseña</label>
            <div class="password-control">
                <input id="confirmar" name="confirmar" type="password" maxlength="72" autocomplete="new-password" required<?= atributosError($errores, 'confirmar') ?>>
                <button class="password-toggle" type="button" data-password-toggle aria-controls="confirmar" aria-pressed="false">Mostrar</button>
            </div>
            <?= errorCampo($errores, 'confirmar') ?>
        </div>

        <button type="submit" class="primary-button auth-submit">Crear cuenta <span>→</span></button>
    </form>

    <p class="auth-switch">¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a></p>
    <?php
}
cerrarPaginaAuth();
