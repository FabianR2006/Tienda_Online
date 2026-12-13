<?php
// Mis pedidos: solo para cuentas con rol "cliente".
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/checkout.php';
require_once __DIR__ . '/../includes/puntos.php';

$usuario = exigirRol('cliente');

$pedidos = [];
$saldo = 0;
$errorDatos = false;
try {
    // Solo se listan los pedidos de ESTE cliente.
    $consulta = conectar()->prepare(
        'SELECT id, estado_pedido, total, creado_en FROM pedidos WHERE usuario_id = :id ORDER BY creado_en DESC'
    );
    $consulta->execute([':id' => $usuario['id']]);
    $pedidos = $consulta->fetchAll();
    $saldo = saldoPuntos(conectar(), $usuario['id']);
} catch (PDOException $ex) {
    error_log('PixelLoot pedidos: ' . $ex->getMessage());
    $errorDatos = true;
}

abrirPaginaAuth('Mis pedidos', true);
?>
    <div class="eyebrow">ZONA DE CLIENTES</div>
    <h1>Mis <span>pedidos</span></h1>
    <p class="auth-lead">Hola, <b><?= e($usuario['nombres']) ?></b>. Aquí aparecerán tus compras.</p>

    <p class="points-balance">Tus puntos: <b><?= e(number_format($saldo, 0, ',', '.')) ?></b> · <a href="index.php#recompensas">Girar la ruleta</a></p>

    <section class="account-section">
        <h2>Historial</h2>
        <?php if ($errorDatos): ?>
            <div class="auth-alert" role="alert">No pudimos cargar tus pedidos en este momento.</div>
        <?php elseif (!$pedidos): ?>
            <div class="empty-state">Aún no tienes pedidos. Cuando el pago simulado esté disponible, tus compras aparecerán aquí.</div>
        <?php else: ?>
            <div class="account-table-wrap">
                <table class="account-table">
                    <thead><tr><th>Pedido</th><th>Fecha</th><th>Estado</th><th>Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($pedidos as $p): ?>
                        <tr>
                            <td><a href="pedido.php?id=<?= (int) $p['id'] ?>">#<?= (int) $p['id'] ?></a></td>
                            <td><?= e(date('d/m/Y', strtotime($p['creado_en']))) ?></td>
                            <td><?= e(ESTADOS_PEDIDO[$p['estado_pedido']] ?? $p['estado_pedido']) ?></td>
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
        <?php formularioCerrarSesion(); ?>
    </div>
<?php
cerrarPaginaAuth();
