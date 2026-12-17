<?php
// Historial de LO QUE COMPRÓ la cuenta (cliente o vendedor).
// Las ventas de un vendedor se atienden en su panel (vendedor.php) y no se mezclan con esta lista.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/checkout.php';
require_once __DIR__ . '/../includes/puntos.php';

$usuario = exigirRol(...ROLES_COMPRADORES);
$esVendedor = in_array($usuario['rol'], ['vendedor', 'admin'], true);

$pedidos = [];
$saldo = 0;
$errorDatos = false;
try {
    // Solo se listan las compras HECHAS por esta cuenta (pedidos.usuario_id), nunca las ventas.
    $consulta = conectar()->prepare(
        'SELECT p.id, p.estado_pedido, p.estado_pago, p.total, p.creado_en,
                (SELECT COUNT(*) FROM detalle_pedido d WHERE d.pedido_id = p.id) AS total_productos,
                (SELECT COUNT(*) FROM detalle_pedido d WHERE d.pedido_id = p.id AND d.estado_entrega <> \'pendiente\') AS productos_listos
         FROM pedidos p WHERE p.usuario_id = :id ORDER BY p.creado_en DESC, p.id DESC'
    );
    $consulta->execute([':id' => $usuario['id']]);
    $pedidos = $consulta->fetchAll();
    $saldo = saldoPuntos(conectar(), $usuario['id']);
} catch (PDOException $ex) {
    error_log('PixelLoot pedidos: ' . $ex->getMessage());
    $errorDatos = true;
}

abrirPaginaAuth(etiquetaCompras($usuario['rol']), true);
?>
    <div class="eyebrow"><?= $esVendedor ? 'TUS COMPRAS COMO COMPRADOR' : 'ZONA DE CLIENTES' ?></div>
    <h1>Mis <span><?= $esVendedor ? 'compras' : 'pedidos' ?></span></h1>
    <p class="auth-lead">
        Hola, <b><?= e($usuario['nombres']) ?></b>. Aquí aparecen las compras que hiciste.
        <?php if ($esVendedor): ?>Los pedidos de tus clientes se atienden en <a href="vendedor.php#ventas">tu panel de vendedor</a>.<?php endif; ?>
    </p>

    <p class="points-balance">Tus puntos: <b><?= e(number_format($saldo, 0, ',', '.')) ?></b> · <a href="index.php#recompensas">Girar la ruleta</a></p>

    <section class="account-section">
        <h2>Historial</h2>
        <?php if ($errorDatos): ?>
            <div class="auth-alert" role="alert">No pudimos cargar tus compras en este momento.</div>
        <?php elseif (!$pedidos): ?>
            <div class="empty-state">Aún no tienes compras registradas. Cuando hagas una, aparecerá aquí.</div>
            <div class="auth-actions auth-actions--top"><a class="primary-button" href="index.php#catalogo">Ir al catálogo</a></div>
        <?php else: ?>
            <div class="account-table-wrap">
                <table class="account-table">
                    <thead><tr><th>Pedido</th><th>Fecha</th><th>Estado</th><th>Entrega de productos</th><th>Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($pedidos as $p): ?>
                        <tr>
                            <td><a href="pedido.php?id=<?= (int) $p['id'] ?>">#<?= (int) $p['id'] ?></a></td>
                            <td><?= e(date('d/m/Y', strtotime($p['creado_en']))) ?></td>
                            <td><?= e(ESTADOS_PEDIDO[$p['estado_pedido']] ?? $p['estado_pedido']) ?></td>
                            <td>
                                <?php
                                $totalProductos = (int) $p['total_productos'];
                                $listos = (int) $p['productos_listos'];
                                if ($p['estado_pago'] !== 'aprobado' || $totalProductos === 0): ?>
                                    <span class="field-hint">—</span>
                                <?php elseif ($listos >= $totalProductos): ?>
                                    <span class="seller-product-status seller-product-status--entregado">Todo entregado</span>
                                <?php elseif ($listos > 0): ?>
                                    <span class="seller-product-status seller-product-status--parcial"><?= $listos ?> de <?= $totalProductos ?> entregados</span>
                                <?php else: ?>
                                    <span class="seller-product-status seller-product-status--pendiente">Pendiente</span>
                                <?php endif; ?>
                            </td>
                            <td>$<?= e(number_format((float) $p['total'], 0, ',', '.')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <div class="auth-actions">
        <a class="secondary-button" href="perfil.php">Mi perfil</a>
        <?php if ($esVendedor): ?><a class="secondary-button" href="vendedor.php">Panel de vendedor</a><?php endif; ?>
        <?php formularioCerrarSesion(); ?>
    </div>
<?php
cerrarPaginaAuth();
