<?php
// Restaura un producto retirado por moderación y conserva la acción en el historial.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';

$administrador = exigirRol('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !validarCsrf()) {
    flash('aviso', 'La solicitud expiró o no es válida. Recarga el panel e inténtalo de nuevo.');
    header('Location: admin.php#productos');
    exit;
}

$productoId = filter_var(campoPost('producto_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$vendedorId = filter_var(campoPost('vendedor'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$motivo = trim(campoPost('motivo'));
$buscarProducto = mb_substr(trim(campoPost('buscar_producto')), 0, 100, 'UTF-8');
$estadoFiltro = campoPost('estado');
if (!in_array($estadoFiltro, ['', 'activo', 'agotado', 'inactivo', 'borrador', 'eliminado'], true)) $estadoFiltro = '';
$parametros = array_filter([
    'vendedor' => $vendedorId ?: null,
    'buscar_producto' => $buscarProducto ?: null,
    'estado' => $estadoFiltro ?: null,
], static fn ($valor): bool => $valor !== null);
$destino = 'Location: admin.php' . ($parametros ? '?' . http_build_query($parametros) : '') . '#productos';

if ($productoId === false || mb_strlen($motivo, 'UTF-8') < 5 || mb_strlen($motivo, 'UTF-8') > 500) {
    flash('aviso', 'Selecciona el producto y escribe un motivo de restauración de entre 5 y 500 caracteres.');
    header($destino);
    exit;
}

$pdo = conectar();
try {
    $pdo->beginTransaction();
    $productoQuery = $pdo->prepare('SELECT vendedor_id, estado, cantidad_disponible FROM productos WHERE id = :id FOR UPDATE');
    $productoQuery->execute([':id' => $productoId]);
    $producto = $productoQuery->fetch();
    if (!$producto || (int) $producto['vendedor_id'] !== (int) $vendedorId || $producto['estado'] !== 'eliminado') {
        throw new RuntimeException('La publicación ya no está retirada o no corresponde al vendedor indicado.');
    }

    $retiroQuery = $pdo->prepare("SELECT estado_anterior FROM moderaciones_productos WHERE producto_id = :id AND accion = 'retiro' ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $retiroQuery->execute([':id' => $productoId]);
    $estadoAnterior = $retiroQuery->fetchColumn();
    if ($estadoAnterior === false) {
        throw new RuntimeException('No existe un retiro administrativo registrado para esta publicación.');
    }
    if (!in_array($estadoAnterior, ['activo', 'agotado', 'inactivo', 'borrador'], true)) $estadoAnterior = 'inactivo';
    if ($estadoAnterior === 'activo' && (int) $producto['cantidad_disponible'] === 0) $estadoAnterior = 'agotado';

    $pdo->prepare('UPDATE productos SET estado = :estado WHERE id = :id')
        ->execute([':estado' => $estadoAnterior, ':id' => $productoId]);
    $pdo->prepare("INSERT INTO moderaciones_productos (accion, administrador_id, producto_id, estado_anterior, motivo) VALUES ('restauracion', :admin, :producto, 'eliminado', :motivo)")
        ->execute([':admin' => $administrador['id'], ':producto' => $productoId, ':motivo' => $motivo]);
    $pdo->commit();
    flash('ok', 'La publicación fue restaurada. El historial conserva el retiro y la restauración.');
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($error instanceof RuntimeException) {
        flash('aviso', $error->getMessage());
    } else {
        error_log('PixelLoot restauración administrativa: ' . $error->getMessage());
        flash('aviso', 'No pudimos restaurar la publicación.');
    }
}

header($destino);
exit;
