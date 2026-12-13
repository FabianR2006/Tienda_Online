<?php
// Marca un pedido como entregado (si lleva periféricos) o canjeado (si es solo licencias
// digitales) y acredita los puntos de la compra. Solo para vendedores, solo por POST.
// Cambio de estado y puntos se guardan en una sola transacción: o se hacen los dos o ninguno.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/puntos.php';

const ESTADOS_ENTREGABLES = ['pagado', 'preparando', 'enviado'];

$usuario = exigirRol('vendedor');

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

    // El pedido debe incluir al menos un producto de ESTE vendedor. Se bloquea la fila.
    $consulta = $pdo->prepare(
        'SELECT p.estado_pedido, p.estado_pago
         FROM pedidos p
         WHERE p.id = :id
           AND EXISTS (SELECT 1 FROM detalle_pedido d WHERE d.pedido_id = p.id AND d.vendedor_id = :vendedor)
         FOR UPDATE'
    );
    $consulta->execute([':id' => $pedidoId, ':vendedor' => $usuario['id']]);
    $pedido = $consulta->fetch();

    if (!$pedido) {
        $pdo->rollBack();
        flash('aviso', 'No encontramos ese pedido entre tus ventas.');
        header('Location: vendedor.php');
        exit;
    }
    if ($pedido['estado_pago'] !== 'aprobado' || !in_array($pedido['estado_pedido'], ESTADOS_ENTREGABLES, true)) {
        $pdo->rollBack();
        flash('aviso', 'Ese pedido ya no se puede marcar como entregado.');
        header('Location: vendedor.php');
        exit;
    }

    // Con algún periférico el pedido se "entrega"; si solo hay licencias, se "canjea".
    $fisicos = $pdo->prepare("SELECT COUNT(*) FROM detalle_pedido WHERE pedido_id = :id AND tipo_producto_copia = 'periferico'");
    $fisicos->execute([':id' => $pedidoId]);
    $nuevoEstado = (int) $fisicos->fetchColumn() > 0 ? 'entregado' : 'canjeado';

    $pdo->prepare('UPDATE pedidos SET estado_pedido = :estado WHERE id = :id')
        ->execute([':estado' => $nuevoEstado, ':id' => $pedidoId]);

    $puntos = acreditarPuntosPedido($pdo, $pedidoId);

    $pdo->commit();

    $mensaje = 'Pedido #' . $pedidoId . ' marcado como ' . ($nuevoEstado === 'entregado' ? 'entregado' : 'canjeado') . '.';
    if ($puntos > 0) {
        $mensaje .= ' Se acreditaron ' . number_format($puntos, 0, ',', '.') . ' puntos al cliente.';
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
