<?php

// Oculta una publicación propia sin borrar su historial de pedidos ni licencias asociadas.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';

$usuario = exigirRol('vendedor');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: vendedor.php#mis-productos');
    exit;
}
if (!validarCsrf()) {
    flash('aviso', 'El formulario expiró. Recarga el panel e inténtalo de nuevo.');
    header('Location: vendedor.php#mis-productos');
    exit;
}

$productoId = filter_var(campoPost('producto_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($productoId === false) {
    flash('aviso', 'El producto solicitado no es válido.');
    header('Location: vendedor.php#mis-productos');
    exit;
}

try {
    $pdo = conectar();
    $pdo->beginTransaction();
    $consulta = $pdo->prepare(
        'SELECT estado FROM productos WHERE id = :producto AND vendedor_id = :vendedor FOR UPDATE'
    );
    $consulta->execute([':producto' => $productoId, ':vendedor' => $usuario['id']]);
    $estado = $consulta->fetchColumn();

    if ($estado === false || $estado === 'eliminado') {
        $pdo->rollBack();
        flash('aviso', 'No encontramos una publicación activa con ese producto en tu tienda.');
        header('Location: vendedor.php#mis-productos');
        exit;
    }

    $eliminar = $pdo->prepare(
        "UPDATE productos SET estado = 'eliminado' WHERE id = :producto AND vendedor_id = :vendedor"
    );
    $eliminar->execute([':producto' => $productoId, ':vendedor' => $usuario['id']]);
    $pdo->commit();
    flash('ok', 'La publicación se eliminó de la tienda. El historial de pedidos y las licencias se conservaron.');
} catch (Throwable $ex) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PixelLoot eliminar producto: ' . $ex->getMessage());
    flash('aviso', 'No pudimos eliminar la publicación. Inténtalo de nuevo.');
}

header('Location: vendedor.php#mis-productos');
exit;
