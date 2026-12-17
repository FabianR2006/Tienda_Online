<?php
// Suspende o reactiva una cuenta de vendedor desde el panel administrativo.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';

exigirRol('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !validarCsrf()) {
    flash('aviso', 'La solicitud expiró o no es válida. Recarga el panel e inténtalo de nuevo.');
    header('Location: admin.php#vendedores');
    exit;
}

$vendedorId = filter_var(campoPost('vendedor_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$accion = campoPost('accion');
if ($vendedorId === false || !in_array($accion, ['suspender', 'reactivar'], true)) {
    flash('aviso', 'La acción solicitada no es válida.');
    header('Location: admin.php#vendedores');
    exit;
}

try {
    $pdo = conectar();
    $actualizar = $pdo->prepare("UPDATE usuarios SET activo = :activo WHERE id = :id AND rol = 'vendedor'");
    $actualizar->execute([':activo' => $accion === 'reactivar' ? 1 : 0, ':id' => $vendedorId]);
    if ($actualizar->rowCount() === 0) {
        $consulta = $pdo->prepare("SELECT activo FROM usuarios WHERE id = :id AND rol = 'vendedor'");
        $consulta->execute([':id' => $vendedorId]);
        $estadoActual = $consulta->fetchColumn();
        if ($estadoActual === false || (int) $estadoActual !== ($accion === 'reactivar' ? 1 : 0)) {
            throw new RuntimeException('No encontramos ese vendedor.');
        }
    }
    flash('ok', $accion === 'suspender'
        ? 'Vendedor suspendido. Sus productos activos quedan ocultos y el servidor impedirá nuevas compras.'
        : 'Vendedor reactivado. Sus productos activos vuelven a estar disponibles en el catálogo.');
} catch (Throwable $error) {
    if ($error instanceof RuntimeException) {
        flash('aviso', $error->getMessage());
    } else {
        error_log('PixelLoot estado de vendedor admin: ' . $error->getMessage());
        flash('aviso', 'No pudimos actualizar la cuenta del vendedor.');
    }
}

header('Location: admin.php#vendedores');
exit;
