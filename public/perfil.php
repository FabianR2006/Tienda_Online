<?php
// Perfil: consultar y actualizar los datos básicos de la cuenta (cualquier usuario con sesión).
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';

$sesion = exigirSesion();
$pdo = conectar();

$consulta = $pdo->prepare('SELECT nombres, apellidos, correo, idioma_preferido, rol, creado_en FROM usuarios WHERE id = :id LIMIT 1');
$consulta->execute([':id' => $sesion['id']]);
$cuenta = $consulta->fetch();

$datos = [
    'nombres'   => $cuenta['nombres'],
    'apellidos' => $cuenta['apellidos'],
    'correo'    => $cuenta['correo'],
    'idioma'    => $cuenta['idioma_preferido'],
];
$errDatos = [];
$errClave = [];
$errGeneral = null;

// Hash actual de la contraseña (para confirmar la identidad antes de cambios sensibles).
function hashActual(PDO $pdo, int $id): string
{
    $c = $pdo->prepare('SELECT hash_contrasena FROM usuarios WHERE id = :id');
    $c->execute([':id' => $id]);
    return (string) $c->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = campoPost('accion');

    if (!validarCsrf()) {
        $errGeneral = 'El formulario expiró. Vuelve a intentarlo.';

    } elseif ($accion === 'datos') {
        $datos['nombres']   = trim(campoPost('nombres'));
        $datos['apellidos'] = trim(campoPost('apellidos'));
        $datos['correo']    = mb_strtolower(trim(campoPost('correo')));
        $idioma = campoPost('idioma');
        $datos['idioma']    = isset(IDIOMAS[$idioma]) ? $idioma : $cuenta['idioma_preferido'];

        if (!nombreValido($datos['nombres'])) {
            $errDatos['nombres'] = 'Escribe tus nombres (entre 2 y 80 letras).';
        }
        if (!nombreValido($datos['apellidos'])) {
            $errDatos['apellidos'] = 'Escribe tus apellidos (entre 2 y 80 letras).';
        }
        if (!correoValido($datos['correo'])) {
            $errDatos['correo'] = 'Escribe un correo válido.';
        } elseif ($datos['correo'] !== mb_strtolower($cuenta['correo'])) {
            // Cambiar el correo exige confirmar con la contraseña actual.
            if (!password_verify(campoPost('correo_clave'), hashActual($pdo, (int) $sesion['id']))) {
                $errDatos['correo_clave'] = 'Para cambiar el correo, escribe tu contraseña actual.';
            }
        }

        if (!$errDatos) {
            try {
                $pdo->prepare(
                    'UPDATE usuarios SET nombres = :nombres, apellidos = :apellidos, correo = :correo, idioma_preferido = :idioma
                     WHERE id = :id'
                )->execute([
                    ':nombres'   => $datos['nombres'],
                    ':apellidos' => $datos['apellidos'],
                    ':correo'    => $datos['correo'],
                    ':idioma'    => $datos['idioma'],
                    ':id'        => $sesion['id'],
                ]);
                $_SESSION['usuario']['nombres']   = $datos['nombres'];
                $_SESSION['usuario']['apellidos'] = $datos['apellidos'];
                $_SESSION['usuario']['correo']    = $datos['correo'];
                flash('ok', 'Tus datos se actualizaron correctamente.');
                header('Location: perfil.php');
                exit;
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $errDatos['correo'] = 'Ya existe otra cuenta con este correo.';
                } else {
                    error_log('PixelLoot perfil: ' . $ex->getMessage());
                    $errGeneral = 'No pudimos guardar los cambios en este momento. Inténtalo de nuevo más tarde.';
                }
            }
        }

    } elseif ($accion === 'clave') {
        $actual    = campoPost('clave_actual');
        $nueva     = campoPost('clave_nueva');
        $confirmar = campoPost('clave_confirmar');
        $hash      = hashActual($pdo, (int) $sesion['id']);

        if (!password_verify($actual, $hash)) {
            $errClave['clave_actual'] = 'La contraseña actual no es correcta.';
        }
        $mensajeClave = errorClaveNueva($nueva);
        if ($mensajeClave !== null) {
            $errClave['clave_nueva'] = $mensajeClave;
        } elseif ($nueva !== $confirmar) {
            $errClave['clave_confirmar'] = 'Las contraseñas no coinciden.';
        } elseif (password_verify($nueva, $hash)) {
            $errClave['clave_nueva'] = 'La nueva contraseña debe ser distinta de la actual.';
        }

        if (!$errClave) {
            try {
                $pdo->prepare('UPDATE usuarios SET hash_contrasena = :hash WHERE id = :id')
                    ->execute([':hash' => password_hash($nueva, PASSWORD_DEFAULT), ':id' => $sesion['id']]);
                session_regenerate_id(true);   // credenciales nuevas: id de sesión nuevo
                unset($_SESSION['csrf']);
                flash('ok', 'Tu contraseña se cambió correctamente.');
                header('Location: perfil.php');
                exit;
            } catch (PDOException $ex) {
                error_log('PixelLoot perfil clave: ' . $ex->getMessage());
                $errGeneral = 'No pudimos cambiar la contraseña en este momento. Inténtalo de nuevo más tarde.';
            }
        }
    }
}

$aviso = tomarFlash();
$esVendedor = in_array($sesion['rol'], ['vendedor', 'admin'], true);

abrirPaginaAuth('Mi perfil', true);
?>
    <div class="eyebrow">MI CUENTA</div>
    <h1>Mi <span>perfil</span></h1>
    <p class="meta-line">
        <em class="role-badge"><?= e(NOMBRES_ROL[$cuenta['rol']] ?? 'Cliente') ?></em>
        Miembro desde el <?= e(date('d/m/Y', strtotime($cuenta['creado_en']))) ?>
    </p>

    <?php mostrarFlash($aviso); ?>
    <?php if ($errGeneral): ?><div class="auth-alert" role="alert"><?= e($errGeneral) ?></div><?php endif; ?>

    <section class="account-section">
        <h2>Datos básicos</h2>
        <form method="post" action="perfil.php" novalidate>
            <?= campoCsrf() ?>
            <input type="hidden" name="accion" value="datos">

            <div class="field-row">
                <div class="field">
                    <label for="nombres">Nombres</label>
                    <input id="nombres" name="nombres" type="text" maxlength="80" autocomplete="given-name" required value="<?= e($datos['nombres']) ?>"<?= atributosError($errDatos, 'nombres') ?>>
                    <?= errorCampo($errDatos, 'nombres') ?>
                </div>
                <div class="field">
                    <label for="apellidos">Apellidos</label>
                    <input id="apellidos" name="apellidos" type="text" maxlength="80" autocomplete="family-name" required value="<?= e($datos['apellidos']) ?>"<?= atributosError($errDatos, 'apellidos') ?>>
                    <?= errorCampo($errDatos, 'apellidos') ?>
                </div>
            </div>

            <div class="field">
                <label for="correo">Correo electrónico</label>
                <input id="correo" name="correo" type="email" maxlength="190" autocomplete="email" required value="<?= e($datos['correo']) ?>"<?= atributosError($errDatos, 'correo') ?>>
                <?= errorCampo($errDatos, 'correo') ?>
            </div>

            <div class="field">
                <label for="correo_clave">Contraseña actual <span class="optional">(solo si cambias el correo)</span></label>
                <input id="correo_clave" name="correo_clave" type="password" maxlength="72" autocomplete="current-password"<?= atributosError($errDatos, 'correo_clave') ?>>
                <?= errorCampo($errDatos, 'correo_clave') ?>
            </div>

            <div class="field">
                <label for="idioma">Idioma preferido</label>
                <select id="idioma" name="idioma">
                    <?php foreach (IDIOMAS as $codigo => $nombre): ?>
                        <option value="<?= e($codigo) ?>"<?= $datos['idioma'] === $codigo ? ' selected' : '' ?>><?= e($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="field-hint">Se aplicará cuando la tienda tenga varios idiomas.</p>
            </div>

            <button type="submit" class="primary-button auth-submit">Guardar cambios <span>→</span></button>
        </form>
    </section>

    <section class="account-section">
        <h2>Cambiar contraseña</h2>
        <form method="post" action="perfil.php" novalidate>
            <?= campoCsrf() ?>
            <input type="hidden" name="accion" value="clave">

            <div class="field">
                <label for="clave_actual">Contraseña actual</label>
                <input id="clave_actual" name="clave_actual" type="password" maxlength="72" autocomplete="current-password" required<?= atributosError($errClave, 'clave_actual') ?>>
                <?= errorCampo($errClave, 'clave_actual') ?>
            </div>
            <div class="field">
                <label for="clave_nueva">Contraseña nueva</label>
                <input id="clave_nueva" name="clave_nueva" type="password" maxlength="72" autocomplete="new-password" required aria-describedby="ayuda-clave-nueva"<?= isset($errClave['clave_nueva']) ? ' aria-invalid="true"' : '' ?>>
                <p class="field-hint" id="ayuda-clave-nueva">Mínimo 8 caracteres, con letras y números.</p>
                <?= errorCampo($errClave, 'clave_nueva') ?>
            </div>
            <div class="field">
                <label for="clave_confirmar">Confirmar contraseña nueva</label>
                <input id="clave_confirmar" name="clave_confirmar" type="password" maxlength="72" autocomplete="new-password" required<?= atributosError($errClave, 'clave_confirmar') ?>>
                <?= errorCampo($errClave, 'clave_confirmar') ?>
            </div>

            <button type="submit" class="primary-button auth-submit">Cambiar contraseña <span>→</span></button>
        </form>
    </section>

    <section class="account-section">
        <h2>Mi espacio</h2>
        <div class="auth-actions">
            <?php if ($esVendedor): ?>
                <a class="secondary-button" href="vendedor.php">Panel de vendedor</a>
            <?php endif; ?>
            <?php if ($sesion['rol'] === 'admin'): ?><a class="secondary-button" href="admin.php">Panel de administrador</a><?php endif; ?>
            <a class="secondary-button" href="mis_pedidos.php"><?= e(etiquetaCompras($sesion['rol'])) ?></a>
            <?php formularioCerrarSesion(); ?>
        </div>
    </section>
<?php
cerrarPaginaAuth();
