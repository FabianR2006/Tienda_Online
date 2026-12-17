<?php
// El vendedor confirma únicamente sus líneas; sus puntos se acreditan en ese momento.
// El estado global del pedido se finaliza cuando todos los vendedores completen sus artículos.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/puntos.php';

const ESTADOS_ENTREGABLES = ['pagado', 'preparando', 'enviado'];
const ESTADOS_CONFIRMABLES = ['pagado', 'preparando', 'enviado', 'entregado', 'canjeado'];

$usuario = exigirRol('vendedor', 'admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: vendedor.php');
    exit;
}

if (!validarCsrf()) {
    flash('aviso', 'El formulario expiró. Vuelve a intentarlo.');
    header('Location: vendedor.php');
    exit;
}

$pedidoId = filter_var($_POST['pedido_id'] ?? '', FILTER_VALIDATE_INT);
if ($pedidoId === false || $pedidoId < 1) {
    flash('aviso', 'Pedido no válido.');
    header('Location: vendedor.php');
    exit;
}

$pdo = conectar();
try {
    $pdo->beginTransaction();

    // Bloqueamos el pedido para serializar las confirmaciones de distintos vendedores.
    $consulta = $pdo->prepare(
        "SELECT p.estado_pedido, p.estado_pago
         FROM pedidos p
         WHERE p.id = :id
           AND p.usuario_id <> :comprador
           AND EXISTS (
               SELECT 1 FROM detalle_pedido d
               WHERE d.pedido_id = p.id AND d.vendedor_id = :vendedor AND d.estado_entrega = 'pendiente'
           )
         FOR UPDATE"
    );
    $consulta->execute([':id' => $pedidoId, ':vendedor' => $usuario['id'], ':comprador' => $usuario['id']]);
    $pedido = $consulta->fetch();

    if (!$pedido) {
        $pdo->rollBack();
        flash('aviso', 'No encontramos ese pedido entre tus ventas.');
        header('Location: vendedor.php');
        exit;
    }
    // Algunos pedidos antiguos pueden tener el estado general "entregado" aunque aún queden
    // líneas pendientes de otro vendedor. El EXISTS de la consulta anterior garantiza que este
    // vendedor sí tenga líneas pendientes; por eso permitimos completar esas líneas mientras el
    // pago esté aprobado y el pedido no esté cancelado ni reembolsado.
    $estadoConfirmable = in_array($pedido['estado_pedido'], ESTADOS_CONFIRMABLES, true);
    if ($pedido['estado_pago'] !== 'aprobado' || !$estadoConfirmable) {
        $pdo->rollBack();
        flash('aviso', 'Ese pedido ya no se puede marcar como entregado.');
        header('Location: vendedor.php');
        exit;
    }

    // Cambiar solo los productos pendientes que pertenecen a este vendedor.
    $actualizar = $pdo->prepare(
        "UPDATE detalle_pedido
         SET estado_entrega = CASE
                 WHEN tipo_producto_copia = 'periferico' THEN 'entregado'
                 ELSE 'canjeado'
             END,
             procesado_en = NOW()
         WHERE pedido_id = :pedido AND vendedor_id = :vendedor AND estado_entrega = 'pendiente'"
    );
    $actualizar->execute([':pedido' => $pedidoId, ':vendedor' => $usuario['id']]);

    $lineasConfirmadas = $pdo->prepare(
        "SELECT id FROM detalle_pedido
         WHERE pedido_id = :pedido AND vendedor_id = :vendedor
           AND estado_entrega IN ('entregado', 'canjeado')"
    );
    $lineasConfirmadas->execute([':pedido' => $pedidoId, ':vendedor' => $usuario['id']]);
    $puntos = 0;
    foreach ($lineasConfirmadas->fetchAll(PDO::FETCH_COLUMN) as $detalleId) {
        $puntos += acreditarPuntosDetalle($pdo, (int) $detalleId);
    }

    $pendientes = $pdo->prepare("SELECT COUNT(*) FROM detalle_pedido WHERE pedido_id = :id AND estado_entrega = 'pendiente'");
    $pendientes->execute([':id' => $pedidoId]);
    $nuevoEstado = null;
    if ((int) $pendientes->fetchColumn() === 0) {
        // El estado global y los puntos solo se actualizan al completar todas las líneas.
        $fisicos = $pdo->prepare("SELECT COUNT(*) FROM detalle_pedido WHERE pedido_id = :id AND tipo_producto_copia = 'periferico'");
        $fisicos->execute([':id' => $pedidoId]);
        $nuevoEstado = (int) $fisicos->fetchColumn() > 0 ? 'entregado' : 'canjeado';
        $pdo->prepare('UPDATE pedidos SET estado_pedido = :estado WHERE id = :id')
            ->execute([':estado' => $nuevoEstado, ':id' => $pedidoId]);
    }

    $pdo->commit();

    $mensaje = 'Tus productos del pedido #' . $pedidoId . ' quedaron confirmados.';
    if ($nuevoEstado !== null) {
        $mensaje = 'Pedido #' . $pedidoId . ' completado: ' . ($nuevoEstado === 'entregado' ? 'entregado' : 'canjeado') . '.';
    } else {
        $mensaje .= ' El pedido seguirá pendiente hasta que los demás vendedores completen sus productos.';
    }
    if ($puntos > 0) {
        $mensaje .= ' Se acreditaron ' . number_format($puntos, 0, ',', '.') . ' puntos al comprador por tus artículos.';
    }
    flash('ok', $mensaje);
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PixelLoot entrega: ' . $ex->getMessage());
    flash('aviso', 'No pudimos actualizar el pedido. Inténtalo de nuevo.');
}

header('Location: vendedor.php');
exit;
