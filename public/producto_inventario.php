<?php
// Actualiza existencias solo de productos propios del vendedor autenticado.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/catalogo.php';

$usuario = exigirRol('vendedor', 'admin');
$esAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

function responderInventario(bool $esAjax, string $tipo, string $mensaje, array $datos = [], int $codigo = 200): never
{
    if ($esAjax) {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $codigo < 400, 'tipo' => $tipo, 'mensaje' => $mensaje] + $datos, JSON_UNESCAPED_UNICODE);
        exit;
    }

    flash($tipo, $mensaje);
    header('Location: vendedor.php#mis-productos');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: vendedor.php');
    exit;
}
if (!validarCsrf()) {
    responderInventario($esAjax, 'aviso', 'El formulario expiró. Recarga el panel e inténtalo de nuevo.', [], 419);
}

$productoId = filter_var(campoPost('producto_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$cantidad = filter_var(campoPost('cantidad_disponible'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 4294967295]]);
if ($productoId === false || $cantidad === false) {
    responderInventario($esAjax, 'aviso', 'El producto o la cantidad de existencias no son válidos.', [], 422);
}

try {
    $pdo = conectar();
    $pdo->beginTransaction();
    $consulta = $pdo->prepare('SELECT estado FROM productos WHERE id = :producto AND vendedor_id = :vendedor FOR UPDATE');
    $consulta->execute([':producto' => $productoId, ':vendedor' => $usuario['id']]);
    $estadoActual = $consulta->fetchColumn();
    if ($estadoActual === false) {
        $pdo->rollBack();
        responderInventario($esAjax, 'aviso', 'No encontramos ese producto en tu tienda.', [], 404);
    }
    if ($estadoActual === 'eliminado') {
        $pdo->rollBack();
        responderInventario($esAjax, 'aviso', 'No se pueden cambiar las existencias de una publicación eliminada.', [], 409);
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
    if ($cantidad === 0) {
        $tipoMensaje = 'ok';
        $mensaje = 'Existencias actualizadas. El producto quedó agotado si estaba publicado.';
    } elseif ($estadoNuevo === 'activo' && pocasExistencias($cantidad)) {
        $tipoMensaje = 'aviso';
        $mensaje = 'Existencias actualizadas, pero quedan pocas unidades (' . $cantidad . '). Considera reponer el inventario.';
    } else {
        $tipoMensaje = 'ok';
        $mensaje = 'Existencias actualizadas correctamente.';
    }
    $etiquetasEstado = ['borrador' => 'Borrador', 'activo' => 'Activo', 'agotado' => 'Agotado', 'inactivo' => 'Inactivo'];
    responderInventario($esAjax, $tipoMensaje, $mensaje, [
        'cantidad' => $cantidad,
        'estado' => $estadoNuevo,
        'estado_etiqueta' => $etiquetasEstado[$estadoNuevo] ?? $estadoNuevo,
        'pocas_existencias' => $estadoNuevo === 'activo' && pocasExistencias($cantidad),
    ]);
} catch (Throwable $ex) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PixelLoot actualizar inventario: ' . $ex->getMessage());
    responderInventario($esAjax, 'aviso', 'No pudimos actualizar las existencias. Inténtalo de nuevo.', [], 500);
}
