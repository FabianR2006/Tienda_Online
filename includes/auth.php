<?php
// Sesiones y funciones de seguridad para cuentas de cliente y vendedor.
require_once __DIR__ . '/../config/db.php';

// Tiempo máximo sin actividad antes de cerrar la sesión automáticamente (30 minutos).
const INACTIVIDAD_MAX = 1800;

// Tipos de cuenta que pueden comprar. El vendedor compra con su misma cuenta, sin convertirla en
// cliente: lo que compra y lo que vende se manejan por separado.
const ROLES_COMPRADORES = ['cliente', 'vendedor', 'admin'];

function puedeComprar(?array $usuario): bool
{
    return $usuario !== null && in_array($usuario['rol'] ?? '', ROLES_COMPRADORES, true);
}

// Nombre de la sección donde cada cuenta ve lo que COMPRÓ.
function etiquetaCompras(string $rol): string
{
    return in_array($rol, ['vendedor', 'admin'], true) ? 'Mis compras' : 'Mis pedidos';
}

// Dirección de un archivo de assets con un número de versión según su contenido
// (por ejemplo assets/app.js?v=3f9a1c20b7). Si el archivo cambia, la dirección cambia y el
// navegador descarga la copia nueva en lugar de usar una vieja guardada en caché.
function recurso(string $ruta): string
{
    $archivo = __DIR__ . '/../public/' . $ruta;
    return $ruta . (is_file($archivo) ? '?v=' . substr(md5_file($archivo), 0, 10) : '');
}

// Escapa texto antes de imprimirlo en HTML (protección contra XSS).
function e(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function iniciarSesion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // Nombre propio para no chocar con otros proyectos que corran en localhost.
    session_name('pixelloot_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Cierre automático por inactividad.
    if (isset($_SESSION['usuario'])) {
        $ahora = time();
        if ($ahora - ($_SESSION['ultima_actividad'] ?? $ahora) > INACTIVIDAD_MAX) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['flash'] = ['tipo' => 'aviso', 'mensaje' => 'Tu sesión se cerró por inactividad. Inicia sesión de nuevo.'];
        } else {
            $_SESSION['ultima_actividad'] = $ahora;
        }
    }
}

function usuarioActual(): ?array
{
    iniciarSesion();
    return $_SESSION['usuario'] ?? null;
}

// Guarda al usuario en la sesión. Cambia el id de sesión para evitar fijación de sesión.
function abrirSesionDeUsuario(array $fila): void
{
    iniciarSesion();
    session_regenerate_id(true);
    $_SESSION['usuario'] = [
        'id'        => (int) $fila['id'],
        'nombres'   => $fila['nombres'],
        'apellidos' => $fila['apellidos'],
        'correo'    => $fila['correo'],
        'rol'       => $fila['rol'],
    ];
    $_SESSION['ultima_actividad'] = time();
    unset($_SESSION['csrf']);
}

function cerrarSesion(): void
{
    iniciarSesion();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $c = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $c['path'],
            'domain'   => $c['domain'],
            'secure'   => $c['secure'],
            'httponly' => $c['httponly'],
            'samesite' => 'Lax',
        ]);
    }
    session_destroy();
}

// Evita que el navegador guarde la página (así, al volver atrás tras cerrar sesión,
// no se muestran datos de la cuenta).
function evitarCache(): void
{
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

// Mensaje de una sola vez (se muestra en la siguiente página y se borra).
function flash(string $tipo, string $mensaje): void
{
    iniciarSesion();
    $_SESSION['flash'] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function tomarFlash(): ?array
{
    iniciarSesion();
    $mensaje = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $mensaje;
}

// Solo permite volver a archivos .php de esta misma carpeta (evita redirecciones a otros sitios).
function destinoSeguro($destino): string
{
    return is_string($destino) && preg_match('/^[a-z_]+\.php$/', $destino) ? $destino : 'index.php';
}

// ----- Protección CSRF -----
function tokenCsrf(): string
{
    iniciarSesion();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function campoCsrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(tokenCsrf()) . '">';
}

function validarCsrf(): bool
{
    iniciarSesion();
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && is_string($_POST['csrf'])
        && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}
