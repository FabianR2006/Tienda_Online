<?php
// Retira una publicación señalada y registra quién la moderó y por qué.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';

$administrador = exigirRol('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: admin.php');
    exit;
}
if (!validarCsrf()) {
    flash('aviso', 'El formulario expiró. Recarga el panel e inténtalo de nuevo.');
    header('Location: admin.php');
    exit;
}

$productoId = filter_var(campoPost('producto_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$vendedorId = filter_var(campoPost('vendedor'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$motivo = trim(campoPost('motivo'));
$buscarProducto = mb_substr(trim(campoPost('buscar_producto')), 0, 100, 'UTF-8');
$estado = campoPost('estado');
if (!in_array($estado, ['', 'activo', 'agotado', 'inactivo', 'borrador', 'eliminado'], true)) $estado = '';
$volver = ['vendedor' => $vendedorId ?: null, 'buscar_producto' => $buscarProducto ?: null, 'estado' => $estado ?: null];
$volver = array_filter($volver, static fn ($valor): bool => $valor !== null);
$destino = 'Location: admin.php' . ($volver ? '?' . http_build_query($volver) : '') . '#productos';

if ($productoId === false || mb_strlen($motivo, 'UTF-8') < 5 || mb_strlen($motivo, 'UTF-8') > 500) {
    flash('aviso', 'Selecciona un producto y escribe un motivo de entre 5 y 500 caracteres.');
    header($destino);
    exit;
}

$pdo = conectar();
try {
    $pdo->beginTransaction();
    $consulta = $pdo->prepare('SELECT vendedor_id, estado FROM productos WHERE id = :producto FOR UPDATE');
    $consulta->execute([':producto' => $productoId]);
    $producto = $consulta->fetch();
    if (!$producto || $producto['vendedor_id'] === null) {
        throw new RuntimeException('No encontramos una publicación de vendedor con ese identificador.');
    }
    if ($producto['estado'] === 'eliminado') {
        throw new RuntimeException('Esta publicación ya fue retirada.');
    }

    $pdo->prepare("UPDATE productos SET estado = 'eliminado' WHERE id = :producto")
        ->execute([':producto' => $productoId]);
    $pdo->prepare('INSERT INTO moderaciones_productos (administrador_id, producto_id, estado_anterior, motivo) VALUES (:admin, :producto, :estado, :motivo)')
        ->execute([
            ':admin' => $administrador['id'],
            ':producto' => $productoId,
            ':estado' => $producto['estado'],
            ':motivo' => $motivo,
        ]);
    $pdo->commit();
    flash('ok', 'La publicación fue retirada del catálogo y el motivo quedó guardado en el historial.');
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($ex instanceof RuntimeException) {
        flash('aviso', $ex->getMessage());
    } else {
        error_log('PixelLoot moderación de producto: ' . $ex->getMessage());
        flash('aviso', 'No pudimos retirar la publicación. Inténtalo de nuevo.');
    }
}

header($destino);
exit;
