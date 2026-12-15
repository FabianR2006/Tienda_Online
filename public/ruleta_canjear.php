<?php

// Valida que el código de descuento pertenezca al cliente y lo aplica a su próximo checkout.
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responderCupon(int $estado, array $datos): void
{
    http_response_code($estado);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderCupon(405, ['ok' => false, 'error' => 'Envía el código desde el formulario de la ruleta.']);
}
$usuario = usuarioActual();
if (!puedeComprar($usuario)) {
    responderCupon(401, ['ok' => false, 'error' => 'Inicia sesión para canjear códigos.']);
}
if (!validarCsrf()) {
    responderCupon(419, ['ok' => false, 'error' => 'La sesión expiró. Recarga la página e inténtalo otra vez.']);
}

$codigo = strtoupper(trim(campoPost('codigo_canje')));
if ($codigo === '' || strlen($codigo) > 80) {
    responderCupon(400, ['ok' => false, 'error' => 'Escribe un código de descuento válido.']);
}

try {
    $pdo = conectar();
    $consulta = $pdo->prepare(
        "SELECT cr.id, r.nombre, r.tipo_recompensa, r.porcentaje_descuento
         FROM canjes_recompensas cr
         INNER JOIN recompensas r ON r.id = cr.recompensa_id
         WHERE cr.usuario_id = :usuario_id AND cr.codigo_canje = :codigo
           AND cr.estado = 'disponible' AND r.tipo_recompensa IN ('descuento', 'envio_gratis', 'periferico')
           AND r.activa = 1 AND (cr.vence_en IS NULL OR cr.vence_en > NOW())
         LIMIT 1"
    );
    $consulta->execute([':usuario_id' => $usuario['id'], ':codigo' => $codigo]);
    $cupon = $consulta->fetch();
    if (!$cupon) {
        responderCupon(404, ['ok' => false, 'error' => 'El código no existe, ya fue usado, venció o no corresponde a un cupón aplicable al carrito.']);
    }
    if ($cupon['tipo_recompensa'] === 'periferico') {
        $pdo->beginTransaction();
        $marcarCanjeado = $pdo->prepare(
            "UPDATE canjes_recompensas
             SET estado = 'canjeado', canjeado_en = NOW()
             WHERE id = :id AND usuario_id = :usuario AND estado = 'disponible'"
        );
        $marcarCanjeado->execute([':id' => $cupon['id'], ':usuario' => $usuario['id']]);
        if ($marcarCanjeado->rowCount() !== 1) {
            $pdo->rollBack();
            responderCupon(409, ['ok' => false, 'error' => 'Este premio ya fue canjeado.']);
        }
        $pdo->commit();
        responderCupon(200, [
            'ok' => true,
            'type' => 'periferico',
            'code' => $codigo,
            'name' => $cupon['nombre'],
            'redeemed' => true,
            'message' => '¡Periférico sorpresa canjeado correctamente! El canje quedó registrado en tu cuenta; la entrega se coordinaría fuera de este prototipo.',
        ]);
    }
    $_SESSION['pixelLootCuponRuleta'] = $codigo;
    $mensaje = $cupon['tipo_recompensa'] === 'envio_gratis'
        ? 'Código aplicado correctamente. El envío gratis quedó activo y se marcará como canjeado cuando el pago simulado sea aprobado.'
        : 'Código aplicado correctamente. El descuento quedó activo y se marcará como canjeado cuando el pago simulado sea aprobado.';
    responderCupon(200, [
        'ok' => true,
        'name' => $cupon['nombre'],
        'type' => $cupon['tipo_recompensa'],
        'discount' => (float) $cupon['porcentaje_descuento'],
        'code' => $codigo,
        'message' => $mensaje,
    ]);
} catch (Throwable $ex) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PixelLoot canjear código ruleta: ' . $ex->getMessage());
    responderCupon(500, ['ok' => false, 'error' => 'No pudimos validar el código. Inténtalo de nuevo.']);
}
