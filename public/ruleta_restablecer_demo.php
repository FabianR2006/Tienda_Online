<?php
// Herramienta exclusiva de desarrollo local: deja el saldo de prueba en 100 puntos.
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validaciones.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responderResetRuleta(int $estado, array $datos): void
{
    http_response_code($estado);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderResetRuleta(405, ['ok' => false, 'error' => 'Esta acción solo acepta solicitudes del botón de prueba.']);
}
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    responderResetRuleta(403, ['ok' => false, 'error' => 'La recarga de puntos solo está disponible en localhost.']);
}

$usuario = usuarioActual();
if (!$usuario || ($usuario['rol'] ?? '') !== 'cliente') {
    responderResetRuleta(401, ['ok' => false, 'error' => 'Inicia sesión con una cuenta de cliente.']);
}
if (!validarCsrf()) {
    responderResetRuleta(419, ['ok' => false, 'error' => 'La sesión expiró. Recarga la página e inténtalo otra vez.']);
}

$pdo = null;
try {
    $pdo = conectar();
    $pdo->beginTransaction();
    $bloqueo = $pdo->prepare("SELECT id FROM usuarios WHERE id = :id AND rol = 'cliente' AND activo = 1 FOR UPDATE");
    $bloqueo->execute([':id' => $usuario['id']]);
    if (!$bloqueo->fetchColumn()) {
        $pdo->rollBack();
        responderResetRuleta(403, ['ok' => false, 'error' => 'Esta cuenta no puede usar la ruleta.']);
    }

    $consultaSaldo = $pdo->prepare('SELECT COALESCE(SUM(cambio_puntos), 0) FROM movimientos_puntos WHERE usuario_id = :id');
    $consultaSaldo->execute([':id' => $usuario['id']]);
    $saldo = (int) $consultaSaldo->fetchColumn();
    $ajuste = 100 - $saldo;
    if ($ajuste !== 0) {
        $pdo->prepare(
            "INSERT INTO movimientos_puntos (usuario_id, tipo_movimiento, cambio_puntos, descripcion)
             VALUES (:usuario_id, 'ajuste_demo', :ajuste, 'Restablecer saldo demo de ruleta a 100 puntos.')"
        )->execute([':usuario_id' => $usuario['id'], ':ajuste' => $ajuste]);
    }
    $pdo->commit();
    responderResetRuleta(200, ['ok' => true, 'balance' => 100, 'message' => 'Saldo de prueba restablecido a 100 puntos.']);
} catch (Throwable $ex) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('PixelLoot restablecer puntos demo: ' . $ex->getMessage());
    responderResetRuleta(500, ['ok' => false, 'error' => 'No pudimos restablecer los puntos de prueba.']);
}
