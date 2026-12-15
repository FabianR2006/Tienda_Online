<?php

// Marca como leídas las notificaciones de licencias cuando el usuario abre la campana.
require_once __DIR__ . '/../includes/acceso.php';

function responderNotificaciones(int $estado, array $datos): void
{
    http_response_code($estado);
    evitarCache();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responderNotificaciones(405, ['ok' => false, 'error' => 'Método no permitido.']);
}

$usuario = exigirRol(...ROLES_COMPRADORES);
if (!validarCsrf()) {
    responderNotificaciones(403, ['ok' => false, 'error' => 'La sesión expiró. Recarga la página.']);
}

try {
    $actualizar = conectar()->prepare(
        "UPDATE codigos_licencia_digital l
         INNER JOIN detalle_pedido d ON d.id = l.detalle_pedido_id
         INNER JOIN pedidos p ON p.id = d.pedido_id
         SET l.notificacion_leida_en = NOW()
         WHERE l.usuario_asignado_id = :usuario AND l.estado = 'asignada'
           AND p.usuario_id = :comprador AND p.estado_pago = 'aprobado'
           AND l.notificacion_leida_en IS NULL
           AND d.procesado_en <= DATE_SUB(NOW(), INTERVAL 5 SECOND)"
    );
    $actualizar->execute([':usuario' => $usuario['id'], ':comprador' => $usuario['id']]);
    responderNotificaciones(200, ['ok' => true, 'leidas' => $actualizar->rowCount()]);
} catch (PDOException $ex) {
    error_log('PixelLoot marcar notificaciones leídas: ' . $ex->getMessage());
    responderNotificaciones(500, ['ok' => false, 'error' => 'No pudimos actualizar las notificaciones.']);
}
