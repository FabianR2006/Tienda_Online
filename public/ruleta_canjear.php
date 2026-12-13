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
if (!$usuario || ($usuario['rol'] ?? '') !== 'cliente') {
    responderCupon(401, ['ok' => false, 'error' => 'Inicia sesión con una cuenta de cliente para canjear códigos.']);
}
if (!validarCsrf()) {
    responderCupon(419, ['ok' => false, 'error' => 'La sesión expiró. Recarga la página e inténtalo otra vez.']);
}

$codigo = strtoupper(trim(campoPost('codigo_canje')));
if ($codigo === '' || strlen($codigo) > 80) {
    responderCupon(400, ['ok' => false, 'error' => 'Escribe un código de descuento válido.']);
}

try {
    $consulta = conectar()->prepare(
        "SELECT cr.id, r.nombre, r.porcentaje_descuento
         FROM canjes_recompensas cr
         INNER JOIN recompensas r ON r.id = cr.recompensa_id
         WHERE cr.usuario_id = :usuario_id AND cr.codigo_canje = :codigo
           AND cr.estado = 'disponible' AND r.tipo_recompensa = 'descuento'
           AND r.activa = 1 AND (cr.vence_en IS NULL OR cr.vence_en > NOW())
         LIMIT 1"
    );
    $consulta->execute([':usuario_id' => $usuario['id'], ':codigo' => $codigo]);
    $cupon = $consulta->fetch();
    if (!$cupon) {
        responderCupon(404, ['ok' => false, 'error' => 'El código no existe, ya fue usado, venció o no pertenece a una recompensa de descuento.']);
    }
    $_SESSION['pixelLootCuponRuleta'] = $codigo;
    responderCupon(200, [
        'ok' => true,
        'name' => $cupon['nombre'],
        'discount' => (float) $cupon['porcentaje_descuento'],
        'message' => 'Código válido. El descuento se aplicará en tu próxima compra aprobada, respetando el máximo del 50 % por producto.',
    ]);
} catch (Throwable $ex) {
    error_log('PixelLoot canjear código ruleta: ' . $ex->getMessage());
    responderCupon(500, ['ok' => false, 'error' => 'No pudimos validar el código. Inténtalo de nuevo.']);
}
