<?php

// Consulta las notificaciones de licencia que ya cumplieron la demora simulada de cinco segundos.
require_once __DIR__ . '/../includes/acceso.php';

$usuario = exigirRol(...ROLES_COMPRADORES);
evitarCache();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['ok' => false, 'notificaciones' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $consulta = conectar()->prepare(
        "SELECT l.id, l.codigo_licencia, d.nombre_producto_copia, p.id AS pedido_id
         FROM codigos_licencia_digital l
         INNER JOIN detalle_pedido d ON d.id = l.detalle_pedido_id
         INNER JOIN pedidos p ON p.id = d.pedido_id
         WHERE l.usuario_asignado_id = :usuario AND p.usuario_id = :comprador
           AND p.estado_pago = 'aprobado' AND l.notificacion_leida_en IS NULL
           AND d.procesado_en <= DATE_SUB(NOW(), INTERVAL 5 SECOND)
         ORDER BY l.id DESC"
    );
    $consulta->execute([
        ':usuario' => $usuario['id'],
        ':comprador' => $usuario['id'],
    ]);
    $notificaciones = array_map(static fn (array $fila): array => [
        'id' => (int) $fila['id'],
        'codigo' => $fila['codigo_licencia'],
        'producto' => $fila['nombre_producto_copia'],
        'pedido' => (int) $fila['pedido_id'],
    ], $consulta->fetchAll());

    echo json_encode(['ok' => true, 'notificaciones' => $notificaciones], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (PDOException $ex) {
    error_log('PixelLoot consultar notificaciones de licencia: ' . $ex->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'notificaciones' => []], JSON_UNESCAPED_UNICODE);
}
