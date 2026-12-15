<?php

// Endpoint de la ruleta: recibe un POST (con token CSRF) y responde en JSON.
// Solo pueden girar cuentas activas que compran (cliente o vendedor); el costo y el premio se deciden aquí, nunca en el navegador.
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ruleta.php';

function responderJson(int $codigo, array $datos): void
{
    http_response_code($codigo);
    evitarCache();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responderJson(405, ['ok' => false, 'error' => 'Método no permitido.']);
}

$sesion = usuarioActual();
if (!$sesion) {
    responderJson(401, ['ok' => false, 'error' => 'Inicia sesión para girar la ruleta.']);
}

if (!validarCsrf()) {
    responderJson(403, ['ok' => false, 'error' => 'La página expiró. Recárgala e inténtalo de nuevo.']);
}

try {
    $pdo = conectar();

    // El permiso se comprueba siempre en la base de datos, no solo con lo que hay en la sesión.
    $cuenta = $pdo->prepare('SELECT rol, activo FROM usuarios WHERE id = :id LIMIT 1');
    $cuenta->execute([':id' => $sesion['id']]);
    $fila = $cuenta->fetch();
    if (!$fila || (int) $fila['activo'] !== 1 || !in_array($fila['rol'], ROLES_COMPRADORES, true)) {
        responderJson(403, ['ok' => false, 'error' => 'Tu tipo de cuenta no puede girar la ruleta.']);
    }

    $giro = girarRuleta($pdo, (int) $sesion['id']);
} catch (SaldoInsuficienteError $ex) {
    responderJson(409, ['ok' => false, 'error' => 'Necesitas al menos ' . COSTO_GIRO . ' puntos para girar.']);
} catch (Throwable $ex) {
    error_log('PixelLoot ruleta: ' . $ex->getMessage());
    responderJson(500, ['ok' => false, 'error' => 'No pudimos girar la ruleta. Inténtalo de nuevo.']);
}

responderJson(200, [
    'ok'     => true,
    'indice' => $giro['indice'],
    'premio' => $giro['premio'],
    'canje'  => $giro['canje'],
    'saldo'  => $giro['saldo'],
    'movimientos' => $giro['movimientos'],
]);
