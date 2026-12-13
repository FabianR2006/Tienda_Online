<?php
// Confirmación y detalle de un pedido (solo el cliente dueño del pedido puede verlo).
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/checkout.php';

$usuario = exigirRol('cliente');

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$pedido = false;
$lineas = [];
$pago = false;
$errorDatos = false;

if ($id !== false) {
    try {
        $pdo = conectar();
        // Se filtra también por usuario_id: nadie puede ver pedidos de otra persona.
        $consulta = $pdo->prepare(
            'SELECT id, estado_pedido, estado_pago, correo_cliente, direccion_envio_copia,
                    subtotal, descuento_total, costo_envio, total, creado_en
             FROM pedidos WHERE id = :id AND usuario_id = :usuario LIMIT 1'
        );
        $consulta->execute([':id' => $id, ':usuario' => $usuario['id']]);
        $pedido = $consulta->fetch();

        if ($pedido) {
            $detalle = $pdo->prepare(
                'SELECT nombre_producto_copia, precio_unitario, cantidad, total_linea
                 FROM detalle_pedido WHERE pedido_id = :id ORDER BY id'
            );
            $detalle->execute([':id' => $id]);
            $lineas = $detalle->fetchAll();

            $consultaPago = $pdo->prepare('SELECT estado, codigo_referencia, monto FROM pagos_simulados WHERE pedido_id = :id LIMIT 1');
            $consultaPago->execute([':id' => $id]);
            $pago = $consultaPago->fetch();
        }
    } catch (PDOException $ex) {
        error_log('PixelLoot pedido: ' . $ex->getMessage());
        $errorDatos = true;
    }
}

if (!$pedido) {
    http_response_code($errorDatos ? 503 : 404);
    abrirPaginaAuth('Pedido no encontrado');
    ?>
    <div class="eyebrow">PEDIDOS</div>
    <h1><?= $errorDatos ? 'Algo salió <span>mal</span>' : 'Pedido no <span>encontrado</span>' ?></h1>
    <p class="auth-lead"><?= $errorDatos ? 'No pudimos cargar el pedido en este momento. Inténtalo de nuevo más tarde.' : 'No existe un pedido con ese número en tu cuenta.' ?></p>
    <div class="auth-actions"><a class="primary-button" href="mis_pedidos.php">Mis pedidos</a><a class="secondary-button" href="index.php">Ir a la tienda</a></div>
    <?php
    cerrarPaginaAuth();
    exit;
}

$aprobado = $pedido['estado_pago'] === 'aprobado';

// Si el pago fue aprobado, el carrito guardado en el navegador se vacía al ver esta página (una sola vez).
$vaciarCarrito = $aprobado && !empty($_SESSION['vaciar_carrito']);
unset($_SESSION['vaciar_carrito']);

abrirPaginaAuth('Pedido #' . $pedido['id'], true, ['assets/checkout.js']);
?>
    <div class="eyebrow">CONFIRMACIÓN DE PEDIDO</div>
    <h1>Pedido <span>#<?= (int) $pedido['id'] ?></span></h1>

    <?php if ($aprobado): ?>
        <div class="auth-alert auth-alert--ok" role="status"><b>¡Pago aprobado!</b> Tu pedido de prueba quedó registrado. Te enviaríamos la confirmación a <?= e($pedido['correo_cliente']) ?>.</div>
    <?php else: ?>
        <div class="auth-alert" role="alert"><b>El pago simulado fue rechazado.</b> No se realizó ningún cobro y tu carrito sigue intacto, así que puedes intentarlo de nuevo.</div>
    <?php endif; ?>
    <?php if ($vaciarCarrito): ?><span data-vaciar-carrito hidden></span><?php endif; ?>

    <p class="meta-line">
        <em class="role-badge"><?= e(ESTADOS_PEDIDO[$pedido['estado_pedido']] ?? $pedido['estado_pedido']) ?></em>
        <?= e(date('d/m/Y H:i', strtotime($pedido['creado_en']))) ?>
    </p>

    <section class="account-section">
        <h2>Productos</h2>
        <div class="account-table-wrap">
            <table class="account-table">
                <thead><tr><th>Producto</th><th class="num">Cant.</th><th class="num">Precio</th><th class="num">Total</th></tr></thead>
                <tbody>
                <?php foreach ($lineas as $linea): ?>
                    <tr>
                        <td class="wrap"><?= e($linea['nombre_producto_copia']) ?></td>
                        <td class="num"><?= (int) $linea['cantidad'] ?></td>
                        <td class="num"><?= e(dinero((float) $linea['precio_unitario'])) ?></td>
                        <td class="num"><?= e(dinero((float) $linea['total_linea'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <dl class="totales">
            <div><dt>Subtotal</dt><dd><?= e(dinero((float) $pedido['subtotal'])) ?></dd></div>
            <?php if ((float) $pedido['descuento_total'] > 0): ?><div><dt>Descuentos</dt><dd>−<?= e(dinero((float) $pedido['descuento_total'])) ?></dd></div><?php endif; ?>
            <div><dt>Envío</dt><dd><?= (float) $pedido['costo_envio'] > 0 ? e(dinero((float) $pedido['costo_envio'])) : ($pedido['direccion_envio_copia'] === null ? 'No aplica' : 'Gratis') ?></dd></div>
            <div class="total-final"><dt>Total</dt><dd><?= e(dinero((float) $pedido['total'])) ?></dd></div>
        </dl>
    </section>

    <section class="account-section">
        <h2>Pago simulado</h2>
        <dl class="datos-pedido">
            <div><dt>Resultado</dt><dd><span class="pill <?= $aprobado ? 'pill--ok' : 'pill--mal' ?>"><?= e(ESTADOS_PAGO[$pedido['estado_pago']] ?? $pedido['estado_pago']) ?></span></dd></div>
            <?php if ($pago): ?><div><dt>Referencia</dt><dd><?= e((string) $pago['codigo_referencia']) ?></dd></div><?php endif; ?>
            <div><dt>Método</dt><dd>Simulado (sin cobro real)</dd></div>
        </dl>
    </section>

    <section class="account-section">
        <h2>Entrega</h2>
        <p class="auth-lead"><?= $pedido['direccion_envio_copia'] !== null ? e($pedido['direccion_envio_copia']) : 'Entrega digital por correo (simulada).' ?></p>
    </section>

    <div class="auth-actions">
        <?php if (!$aprobado): ?><a class="primary-button" href="checkout.php">Intentar de nuevo</a><?php endif; ?>
        <a class="secondary-button" href="index.php">Seguir comprando</a>
        <a class="secondary-button" href="mis_pedidos.php">Mis pedidos</a>
    </div>
<?php
cerrarPaginaAuth();
