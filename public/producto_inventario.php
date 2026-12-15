<?php

// Actualiza existencias solo de productos propios del vendedor autenticado.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';

$usuario = exigirRol('vendedor');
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
$cantidad = filter_var(campoPost('cantidad_disponible'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 4294967295]]);
if ($productoId === false || $cantidad === false) {
    flash('aviso', 'El producto o la cantidad de existencias no son válidos.');
    header('Location: vendedor.php#mis-productos');
    exit;
}

try {
    $pdo = conectar();
    $pdo->beginTransaction();
    $consulta = $pdo->prepare('SELECT estado FROM productos WHERE id = :producto AND vendedor_id = :vendedor FOR UPDATE');
    $consulta->execute([':producto' => $productoId, ':vendedor' => $usuario['id']]);
    $estadoActual = $consulta->fetchColumn();
    if ($estadoActual === false) {
        $pdo->rollBack();
        flash('aviso', 'No encontramos ese producto en tu tienda.');
        header('Location: vendedor.php#mis-productos');
        exit;
    }
    if ($estadoActual === 'eliminado') {
        $pdo->rollBack();
        flash('aviso', 'No se pueden cambiar las existencias de una publicación eliminada.');
        header('Location: vendedor.php#mis-productos');
        exit;
    }

    // Los productos pausados o en borrador mantienen su estado. Activos y agotados
    // se sincronizan con la cantidad para evitar mostrar disponibilidad incorrecta.
    $estadoNuevo = $estadoActual;
    if (in_array($estadoActual, ['activo', 'agotado'], true)) {
        $estadoNuevo = $cantidad > 0 ? 'activo' : 'agotado';
    }
    $actualizar = $pdo->prepare(
        'UPDATE productos SET cantidad_disponible = :cantidad, estado = :estado
         WHERE id = :producto AND vendedor_id = :vendedor'
    );
    $actualizar->execute([
        ':cantidad' => $cantidad,
        ':estado' => $estadoNuevo,
        ':producto' => $productoId,
        ':vendedor' => $usuario['id'],
    ]);
    $pdo->commit();
    flash('ok', $cantidad === 0
        ? 'Existencias actualizadas. El producto quedó agotado si estaba publicado.'
        : 'Existencias actualizadas correctamente.');
} catch (Throwable $ex) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PixelLoot actualizar inventario: ' . $ex->getMessage());
    flash('aviso', 'No pudimos actualizar las existencias. Inténtalo de nuevo.');
}

header('Location: vendedor.php#mis-productos');
exit;
