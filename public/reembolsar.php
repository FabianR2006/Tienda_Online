<?php
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/puntos.php';
$usuario = exigirRol(...ROLES_COMPRADORES);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !validarCsrf()) {
    flash('aviso', 'La solicitud expiró. Vuelve a intentarlo.'); header('Location: mis_pedidos.php'); exit;
}
$pedidoId = filter_var($_POST['pedido_id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$motivo = trim((string)($_POST['motivo'] ?? ''));
if (!$pedidoId || mb_strlen($motivo) < 5 || mb_strlen($motivo) > 500) {
    flash('aviso', 'Indica un motivo de entre 5 y 500 caracteres.'); header('Location: mis_pedidos.php'); exit;
}
$pdo = conectar();
try {
    $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT id, total FROM pedidos WHERE id = :id AND usuario_id = :u AND estado_pago = 'aprobado' AND estado_pedido NOT IN ('entregado','canjeado','reembolsado','cancelado') FOR UPDATE");
    $q->execute([':id'=>$pedidoId, ':u'=>$usuario['id']]); $pedido = $q->fetch();
    if (!$pedido) throw new RuntimeException('Solo se pueden reembolsar pedidos aprobados que aún no se hayan entregado.');
    $q = $pdo->prepare("SELECT id, producto_id, cantidad, tipo_producto_copia, estado_entrega FROM detalle_pedido WHERE pedido_id = :id FOR UPDATE");
    $q->execute([':id'=>$pedidoId]); $lineas = $q->fetchAll();
    if (!$lineas || array_filter($lineas, static fn($l) => $l['estado_entrega'] !== 'pendiente')) throw new RuntimeException('El reembolso completo solo está disponible antes de confirmar cualquier entrega o canje.');
    $pdo->prepare("INSERT INTO reembolsos_pedido (pedido_id, usuario_id, monto, motivo, inventario_restaurado) VALUES (:p,:u,:m,:r,0)")
        ->execute([':p'=>$pedidoId, ':u'=>$usuario['id'], ':m'=>$pedido['total'], ':r'=>$motivo]);
    $inventarioRestaurado = true;
    foreach ($lineas as $linea) {
        if ($linea['producto_id']) {
            $restaurar = $pdo->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible + :cantidad, estado = CASE WHEN estado = 'agotado' THEN 'activo' ELSE estado END WHERE id = :id AND estado <> 'eliminado'");
            $restaurar
                ->execute([':cantidad'=>$linea['cantidad'], ':id'=>$linea['producto_id']]);
            if ($restaurar->rowCount() === 0) $inventarioRestaurado = false;
        } else {
            $inventarioRestaurado = false;
        }
        if ($linea['tipo_producto_copia'] === 'licencia_digital') {
            $pdo->prepare("UPDATE codigos_licencia_digital SET estado='anulada', notificacion_leida_en=NOW() WHERE detalle_pedido_id=:id AND estado='asignada'")
                ->execute([':id'=>$linea['id']]);
        }
    }
    $pdo->prepare('UPDATE reembolsos_pedido SET inventario_restaurado=:ok WHERE pedido_id=:p')->execute([':ok'=>$inventarioRestaurado ? 1 : 0, ':p'=>$pedidoId]);
    $pdo->prepare("UPDATE pedidos SET estado_pedido='reembolsado', estado_pago='reembolsado' WHERE id=:id")->execute([':id'=>$pedidoId]);
    $pdo->prepare("UPDATE pagos_simulados SET estado='reembolsado' WHERE pedido_id=:id")->execute([':id'=>$pedidoId]);
    revertirPuntosPedido($pdo, (int)$pedidoId);
    $pdo->commit();
    flash('ok', 'Reembolso registrado. Se restauró el stock de venta, se anularon los códigos digitales de ese pedido y se revirtieron los puntos asociados.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash('aviso', $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo registrar el reembolso.');
}
header('Location: pedido.php?id='.(int)$pedidoId); exit;
