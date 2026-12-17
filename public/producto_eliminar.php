<?php
// Oculta una publicación propia sin borrar su historial de pedidos ni licencias asociadas.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';

$usuario = exigirRol('vendedor', 'admin');
$esAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

function responderEliminacionProducto(bool $esAjax, string $tipo, string $mensaje, int $codigo = 200): never
{
    if ($esAjax) {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $codigo < 400, 'tipo' => $tipo, 'mensaje' => $mensaje], JSON_UNESCAPED_UNICODE);
        exit;
    }

    flash($tipo, $mensaje);
    header('Location: vendedor.php#mis-productos');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: vendedor.php#mis-productos');
    exit;
}
if (!validarCsrf()) {
    responderEliminacionProducto($esAjax, 'aviso', 'El formulario expiró. Recarga el panel e inténtalo de nuevo.', 419);
}

$productoId = filter_var(campoPost('producto_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($productoId === false) {
    responderEliminacionProducto($esAjax, 'aviso', 'El producto solicitado no es válido.', 422);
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
        responderEliminacionProducto($esAjax, 'aviso', 'No encontramos una publicación activa con ese producto en tu tienda.', 404);
    }

    $eliminar = $pdo->prepare(
        "UPDATE productos SET estado = 'eliminado' WHERE id = :producto AND vendedor_id = :vendedor"
    );
    $eliminar->execute([':producto' => $productoId, ':vendedor' => $usuario['id']]);
    $pdo->commit();
    responderEliminacionProducto($esAjax, 'ok', 'La publicación se eliminó de la tienda. El historial de pedidos y las licencias se conservaron.');
} catch (Throwable $ex) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PixelLoot eliminar producto: ' . $ex->getMessage());
    responderEliminacionProducto($esAjax, 'aviso', 'No pudimos eliminar la publicación. Inténtalo de nuevo.', 500);
}
