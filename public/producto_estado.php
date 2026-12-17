<?php
// Activa o pausa una publicación propia, con control de propiedad y stock.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';

$usuario = exigirRol('vendedor', 'admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: vendedor.php');
    exit;
}
if (!validarCsrf()) {
    flash('aviso', 'El formulario expiró. Recarga el panel e inténtalo de nuevo.');
    header('Location: vendedor.php#mis-productos');
    exit;
}

$productoId = filter_var(campoPost('producto_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$accion = campoPost('accion');
if ($productoId === false || !in_array($accion, ['activar', 'pausar'], true)) {
    flash('aviso', 'La acción solicitada no es válida.');
    header('Location: vendedor.php#mis-productos');
    exit;
}

try {
    $pdo = conectar();
    $pdo->beginTransaction();
    $consulta = $pdo->prepare(
        'SELECT estado, cantidad_disponible FROM productos WHERE id = :producto AND vendedor_id = :vendedor FOR UPDATE'
    );
    $consulta->execute([':producto' => $productoId, ':vendedor' => $usuario['id']]);
    $producto = $consulta->fetch();
    if (!$producto) {
        $pdo->rollBack();
        flash('aviso', 'No encontramos ese producto en tu tienda.');
        header('Location: vendedor.php#mis-productos');
        exit;
    }
    if ($producto['estado'] === 'eliminado') {
        $pdo->rollBack();
        flash('aviso', 'Esta publicación ya fue eliminada.');
        header('Location: vendedor.php#mis-productos');
        exit;
    }

    if ($accion === 'activar' && (int) $producto['cantidad_disponible'] < 1) {
        $pdo->rollBack();
        flash('aviso', 'Agrega existencias antes de activar este producto.');
        header('Location: vendedor.php#mis-productos');
        exit;
    }

    $estadoNuevo = $accion === 'pausar' ? 'inactivo' : 'activo';
    $actualizar = $pdo->prepare(
        'UPDATE productos SET estado = :estado WHERE id = :producto AND vendedor_id = :vendedor'
    );
    $actualizar->execute([
        ':estado' => $estadoNuevo,
        ':producto' => $productoId,
        ':vendedor' => $usuario['id'],
    ]);
    $pdo->commit();
    flash('ok', $accion === 'pausar' ? 'La publicación quedó pausada.' : 'La publicación quedó activa.');
} catch (Throwable $ex) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PixelLoot estado producto: ' . $ex->getMessage());
    flash('aviso', 'No pudimos cambiar el estado de la publicación. Inténtalo de nuevo.');
}

header('Location: vendedor.php#mis-productos');
exit;
