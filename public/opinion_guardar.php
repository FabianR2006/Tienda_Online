<?php
require_once __DIR__ . '/../includes/acceso.php';
$usuario = exigirRol(...ROLES_COMPRADORES);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !validarCsrf()) { flash('aviso','Formulario vencido.'); header('Location: mis_pedidos.php'); exit; }
$detalleId = filter_var($_POST['detalle_id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$rating = filter_var($_POST['calificacion'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>5]]);
$comentario = trim((string)($_POST['comentario'] ?? ''));
try {
    if (!$detalleId || !$rating || mb_strlen($comentario) < 3 || mb_strlen($comentario) > 1000) throw new RuntimeException('La calificación debe ser de 1 a 5 y el comentario de 3 a 1000 caracteres.');
    $q = conectar()->prepare("INSERT INTO opiniones_producto (producto_id, usuario_id, detalle_pedido_id, calificacion, comentario) SELECT d.producto_id, p.usuario_id, d.id, :rating, :comentario FROM detalle_pedido d JOIN pedidos p ON p.id=d.pedido_id WHERE d.id=:detalle AND p.usuario_id=:usuario AND p.estado_pago='aprobado' AND d.estado_entrega IN ('entregado','canjeado') AND d.producto_id IS NOT NULL");
    $q->execute([':rating'=>$rating, ':comentario'=>$comentario, ':detalle'=>$detalleId, ':usuario'=>$usuario['id']]);
    if (!$q->rowCount()) throw new RuntimeException('Solo puedes opinar una vez sobre un producto que ya recibiste.');
    flash('ok','Gracias. Tu opinión quedó publicada y vinculada a una compra completada.');
} catch (Throwable $e) { flash('aviso', $e instanceof RuntimeException ? $e->getMessage() : 'No pudimos guardar la opinión.'); }
$q = conectar()->prepare('SELECT pedido_id FROM detalle_pedido WHERE id=:id'); $q->execute([':id'=>$detalleId ?: 0]);
header('Location: pedido.php?id='.(int)$q->fetchColumn()); exit;
