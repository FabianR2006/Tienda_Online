<?php
// Piezas de HTML compartidas por las páginas de cuenta (registro, login, perfil, paneles).
require_once __DIR__ . '/auth.php';

const NOMBRES_ROL = ['cliente' => 'Cliente', 'vendedor' => 'Vendedor', 'admin' => 'Administrador'];

function errorCampo(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? '<p class="field-error" id="error-' . $campo . '">' . e($errores[$campo]) . '</p>' : '';
}

function atributosError(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? ' aria-invalid="true" aria-describedby="error-' . $campo . '"' : '';
}

function mostrarFlash(?array $flash): void
{
    if (!$flash) {
        return;
    }
    $clase = $flash['tipo'] === 'ok' ? 'auth-alert--ok' : 'auth-alert--aviso';
    echo '<div class="auth-alert ' . $clase . '" role="status">' . e($flash['mensaje']) . '</div>';
}

// Enlaces de la cuenta que se muestran arriba en las páginas de cuenta: la tienda y las compras
// para todos, y el panel de ventas solo para el vendedor.
function navegacionCuenta(array $usuario): void
{
    $paginas = [
        'checkout.php' => 'carrito', 'mis_pedidos.php' => 'compras', 'pedido.php' => 'compras',
        'mis_licencias.php' => 'licencias',
        'vendedor.php' => 'panel', 'producto_editar.php' => 'panel', 'perfil.php' => 'perfil',
        'admin.php' => 'admin',
    ];
    $actual = $paginas[basename($_SERVER['SCRIPT_NAME'] ?? '')] ?? '';

    $enlaces = [
        'catalogo' => ['index.php#catalogo', 'Catálogo'],
        'carrito'  => ['checkout.php', 'Carrito'],
        'compras'  => ['mis_pedidos.php', etiquetaCompras($usuario['rol'])],
        'licencias' => ['mis_licencias.php', 'Mis licencias'],
    ];
    if (in_array($usuario['rol'], ['vendedor', 'admin'], true)) {
        $enlaces['panel'] = ['vendedor.php', 'Panel de vendedor'];
    }
    if ($usuario['rol'] === 'admin') {
        $enlaces['admin'] = ['admin.php', 'Panel de administrador'];
    }
    $enlaces['perfil'] = ['perfil.php', 'Mi perfil'];

    echo '<nav class="account-nav" aria-label="Mi cuenta">';
    foreach ($enlaces as $clave => [$url, $texto]) {
        if ($clave === 'panel') {
            echo '<span class="account-nav-sep" aria-hidden="true"></span>';
        }
        echo '<a href="' . e($url) . '"' . ($clave === $actual ? ' class="activo" aria-current="page"' : '') . '>' . e($texto) . '</a>';
    }
    echo '</nav>';
}

function abrirPaginaAuth(string $titulo, bool $ancha = false, array $scripts = []): void
{
    $cuenta = usuarioActual();
    ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#10121b">
    <title><?= e($titulo) ?> — PixelLoot</title>
    <link rel="stylesheet" href="<?= recurso('assets/styles.css') ?>">
    <link rel="stylesheet" href="<?= recurso('assets/auth.css') ?>">
    <link rel="stylesheet" href="<?= recurso('assets/readability.css') ?>">
    <script src="<?= recurso('assets/theme.js') ?>" defer></script>
<?php foreach ($scripts as $script): ?>
    <script src="<?= e(recurso($script)) ?>" defer></script>
<?php endforeach; ?>
</head>
<body class="auth-page">
<header class="auth-top">
    <a class="brand" href="index.php" aria-label="PixelLoot inicio"><span class="brand-mark">P</span><span>pixel<span class="brand-accent">loot</span><small>LEVEL UP YOUR GEAR</small></span></a>
    <button type="button" class="theme-toggle" data-theme-toggle aria-pressed="false">☼ Tema claro</button>
    <?php if ($cuenta): navegacionCuenta($cuenta); else: ?>
        <?php $paginaCuenta = basename($_SERVER['SCRIPT_NAME'] ?? ''); ?>
        <?php if ($paginaCuenta === 'registro.php'): ?>
            <a class="auth-back" href="login.php">¿Ya tienes cuenta? Inicia sesión</a>
        <?php else: ?>
            <a class="auth-back" href="registro.php">¿No tienes cuenta? Regístrate</a>
        <?php endif; ?>
    <?php endif; ?>
</header>
<main class="auth-main">
<section class="auth-card<?= $ancha ? ' auth-card--wide' : '' ?>">
<?php
}

function cerrarPaginaAuth(): void
{
    ?>
</section>
</main>
</body>
</html>
<?php
}

// Botón de cerrar sesión (formulario POST con token CSRF).
function formularioCerrarSesion(string $clase = 'secondary-button'): void
{
    ?>
    <form method="post" action="logout.php"><?= campoCsrf() ?><button type="submit" class="<?= e($clase) ?>">Cerrar sesión</button></form>
    <?php
}

// Se muestra en lugar del formulario cuando ya hay una sesión iniciada.
function panelSesionActiva(array $usuario): void
{
    ?>
    <div class="eyebrow">SESIÓN ACTIVA</div>
    <h1>Ya iniciaste sesión</h1>
    <p class="auth-lead">Estás conectado como <b><?= e($usuario['nombres'] . ' ' . $usuario['apellidos']) ?></b> (<?= e(NOMBRES_ROL[$usuario['rol']] ?? 'Cliente') ?>). Para usar otra cuenta, primero cierra esta sesión.</p>
    <div class="auth-actions">
        <a class="secondary-button" href="index.php">Ir a la tienda</a>
        <?php formularioCerrarSesion('primary-button'); ?>
    </div>
    <?php
}

// Página 403: hay sesión, pero el rol no tiene permiso para esta sección.
function mostrarAccesoDenegado(array $usuario, array $rolesPermitidos): void
{
    $requeridos = implode(' o ', array_map(fn ($r) => strtolower(NOMBRES_ROL[$r] ?? $r), $rolesPermitidos));
    abrirPaginaAuth('Acceso restringido');
    ?>
    <div class="eyebrow">ACCESO RESTRINGIDO</div>
    <h1>No tienes <span>permiso</span></h1>
    <p class="auth-lead">Esta sección es solo para cuentas de <?= e($requeridos) ?>. Tu sesión actual es de tipo <b><?= e(strtolower(NOMBRES_ROL[$usuario['rol']] ?? $usuario['rol'])) ?></b>.</p>
    <div class="auth-actions">
        <a class="primary-button" href="index.php">Ir a la tienda</a>
        <a class="secondary-button" href="perfil.php">Mi perfil</a>
    </div>
    <?php
    cerrarPaginaAuth();
}

// Página 503: no se pudo consultar la base de datos.
function mostrarErrorServicio(): void
{
    abrirPaginaAuth('Servicio no disponible');
    ?>
    <div class="eyebrow">SERVICIO NO DISPONIBLE</div>
    <h1>Algo salió <span>mal</span></h1>
    <p class="auth-lead">No pudimos verificar tu sesión en este momento. Revisa que MySQL esté encendido e inténtalo de nuevo.</p>
    <div class="auth-actions"><a class="primary-button" href="index.php">Ir a la tienda</a></div>
    <?php
    cerrarPaginaAuth();
}
