<?php
// Confirmación y detalle de una COMPRA (solo quien la hizo puede verla: cliente o vendedor como comprador).
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/checkout.php';

$usuario = exigirRol(...ROLES_COMPRADORES);

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$pedido = false;
$lineas = [];
$licenciasPedido = [];
$pago = false;
$errorDatos = false;

if ($id !== false) {
    try {
        $pdo = conectar();
        // Se filtra también por usuario_id: nadie puede ver pedidos de otra persona.
        $consulta = $pdo->prepare(
            'SELECT id, estado_pedido, estado_pago, direccion_envio_copia,
                    subtotal, descuento_total, costo_envio, total, creado_en
             FROM pedidos WHERE id = :id AND usuario_id = :usuario LIMIT 1'
        );
        $consulta->execute([':id' => $id, ':usuario' => $usuario['id']]);
        $pedido = $consulta->fetch();

        if ($pedido) {
            $detalle = $pdo->prepare(
                'SELECT d.id, d.producto_id, d.nombre_producto_copia, d.tipo_producto_copia, d.precio_unitario, d.cantidad, d.total_linea,
                        d.estado_entrega, d.procesado_en,
                        (SELECT COUNT(*) FROM opiniones_producto o WHERE o.detalle_pedido_id=d.id AND o.usuario_id=:usuario) AS opinion_existente
                 FROM detalle_pedido d WHERE d.pedido_id = :id ORDER BY d.id'
            );
            $detalle->execute([':id' => $id, ':usuario' => $usuario['id']]);
            $lineas = $detalle->fetchAll();

            $consultaPago = $pdo->prepare('SELECT estado, codigo_referencia, monto FROM pagos_simulados WHERE pedido_id = :id LIMIT 1');
            $consultaPago->execute([':id' => $id]);
            $pago = $consultaPago->fetch();

            if ($pedido['estado_pago'] === 'aprobado') {
                $consultaLicencias = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM codigos_licencia_digital l
                     INNER JOIN detalle_pedido d ON d.id = l.detalle_pedido_id
                     WHERE d.pedido_id = :pedido AND l.usuario_asignado_id = :usuario"
                );
                $consultaLicencias->execute([':pedido' => $id, ':usuario' => $usuario['id']]);
                $licenciasPedido = (int) $consultaLicencias->fetchColumn();
            }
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
    <div class="auth-actions"><a class="primary-button" href="mis_pedidos.php"><?= e(etiquetaCompras($usuario['rol'])) ?></a><a class="secondary-button" href="index.php">Ir a la tienda</a></div>
    <?php
    cerrarPaginaAuth();
    exit;
}

$aprobado = $pedido['estado_pago'] === 'aprobado';
$productosListos = count(array_filter($lineas, static fn (array $l): bool => $l['estado_entrega'] !== 'pendiente'));
$mostrarAvisoLicencia = $aprobado
    && isset($_SESSION['pedido_licencia_reciente'])
    && (int) $_SESSION['pedido_licencia_reciente'] === (int) $pedido['id'];
if ($mostrarAvisoLicencia) {
    unset($_SESSION['pedido_licencia_reciente']);
}

// Si el pago fue aprobado, el carrito guardado en el navegador se vacía al ver esta página (una sola vez).
$vaciarCarrito = $aprobado && !empty($_SESSION['vaciar_carrito']);
unset($_SESSION['vaciar_carrito']);
$codigoCanjeadoEnEstePedido = $aprobado
    && isset($_SESSION['codigo_ruleta_canjeado_pedido'])
    && (int) $_SESSION['codigo_ruleta_canjeado_pedido'] === (int) $pedido['id'];
if ($codigoCanjeadoEnEstePedido) {
    unset($_SESSION['codigo_ruleta_canjeado_pedido']);
}

abrirPaginaAuth('Pedido #' . $pedido['id'], true, ['assets/checkout.js']);
?>
    <div class="eyebrow">CONFIRMACIÓN DE PEDIDO</div>
    <h1>Pedido <span>#<?= (int) $pedido['id'] ?></span></h1>
    <?php mostrarFlash(tomarFlash()); ?>

    <?php if ($aprobado): ?>
        <div class="auth-alert auth-alert--ok" role="status"><b>¡Pago aprobado!</b> Tu pedido de prueba quedó registrado en tu cuenta.</div>
        <?php if ($codigoCanjeadoEnEstePedido): ?><div class="auth-alert auth-alert--ok" role="status"><b>Código canjeado correctamente.</b> El beneficio de la ruleta se aplicó a este pedido.</div><?php endif; ?>
    <?php elseif ($pedido['estado_pago'] === 'reembolsado'): ?>
        <div class="auth-alert auth-alert--ok" role="status"><b>Reembolso registrado.</b> El stock de venta se recuperó, los códigos digitales del pedido se anularon y los puntos asociados se revirtieron.</div>
    <?php else: ?>
        <div class="auth-alert" role="alert"><b>El pago simulado fue rechazado.</b> No se realizó ningún cobro y tu carrito sigue intacto, así que puedes intentarlo de nuevo.</div>
    <?php endif; ?>
    <?php if ($vaciarCarrito): ?><span data-vaciar-carrito hidden></span><?php endif; ?>

    <p class="meta-line">
        <em class="role-badge"><?= e(ESTADOS_PEDIDO[$pedido['estado_pedido']] ?? $pedido['estado_pedido']) ?></em>
        <?= e(date('d/m/Y H:i', strtotime($pedido['creado_en']))) ?>
    </p>

    <?php if ($aprobado && !in_array($pedido['estado_pedido'], ['reembolsado','cancelado'], true)): ?>
        <?php $paso = in_array($pedido['estado_pedido'], ['entregado','canjeado'], true) ? 3 : ($pedido['estado_pedido'] === 'enviado' ? 2 : 1); $progreso = ['Pago aprobado','Preparando','Enviado', $pedido['estado_pedido'] === 'canjeado' ? 'Licencia entregada' : 'Entregado']; ?>
        <ol class="order-progress" aria-label="Progreso del pedido">
            <?php foreach ($progreso as $i=>$etiqueta): ?><li class="<?= $i <= $paso ? 'is-complete' : '' ?>"<?= $i === $paso ? ' aria-current="step"' : '' ?>><span><?= $i < $paso ? '✓' : ($i+1) ?></span><?= e($etiqueta) ?></li><?php endforeach; ?>
        </ol>
    <?php endif; ?>

    <section class="account-section">
        <h2>Productos</h2>
        <div class="account-table-wrap">
            <table class="account-table">
                <thead><tr><th>Producto</th><th>Entrega</th><th class="num">Cant.</th><th class="num">Precio</th><th class="num">Total</th></tr></thead>
                <tbody>
                <?php foreach ($lineas as $linea): ?>
                    <?php $entrega = estadoEntregaProducto($linea['tipo_producto_copia'], $linea['estado_entrega'], $aprobado); ?>
                    <tr>
                        <td class="wrap"><?= e($linea['nombre_producto_copia']) ?></td>
                        <td>
                            <span class="seller-product-status seller-product-status--<?= e($entrega['clase']) ?>"><?= e($entrega['texto']) ?></span>
                            <?php if ($aprobado && $linea['estado_entrega'] !== 'pendiente' && $linea['procesado_en'] !== null): ?>
                                <small class="delivery-date"><?= e(date('d/m/Y', strtotime($linea['procesado_en']))) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= (int) $linea['cantidad'] ?></td>
                        <td class="num"><?= e(dinero((float) $linea['precio_unitario'])) ?></td>
                        <td class="num"><?= e(dinero((float) $linea['total_linea'])) ?></td>
                    </tr>
                    <?php if ($aprobado && in_array($linea['estado_entrega'], ['entregado','canjeado'], true) && $linea['producto_id']): ?>
                    <tr><td colspan="5">
                        <?php if (!(int)$linea['opinion_existente']): ?><form class="review-form" method="post" action="opinion_guardar.php"><?= campoCsrf() ?><input type="hidden" name="detalle_id" value="<?= (int)$linea['id'] ?>"><label>Tu calificación <select name="calificacion" required aria-label="Calificación de <?= e($linea['nombre_producto_copia']) ?>"><option value="">Elige</option><?php for($star=5;$star>=1;$star--): ?><option value="<?= $star ?>"><?= $star ?> de 5</option><?php endfor; ?></select></label><label>Comentario <input name="comentario" minlength="3" maxlength="1000" required aria-label="Comentario sobre <?= e($linea['nombre_producto_copia']) ?>"></label><button class="secondary-button" type="submit">Publicar opinión</button></form><?php else: ?><span class="field-hint">Ya compartiste tu opinión de este producto.</span><?php endif; ?>
                    </td></tr><?php endif; ?>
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
        <p class="auth-lead"><?= $pedido['direccion_envio_copia'] !== null ? e($pedido['direccion_envio_copia']) : 'Entrega digital disponible en esta aplicación.' ?></p>
        <?php if ($aprobado && $lineas): ?>
            <p class="field-hint delivery-summary"><?= $productosListos ?> de <?= count($lineas) ?> producto<?= count($lineas) === 1 ? '' : 's' ?> ya <?= $productosListos === 1 ? 'fue entregado o canjeado' : 'fueron entregados o canjeados' ?>. El estado de cada uno lo confirma su vendedor.</p>
        <?php endif; ?>
    </section>

    <?php if ($mostrarAvisoLicencia && $licenciasPedido): ?>
        <section class="account-section" aria-labelledby="licencias-pedido-titulo">
            <h2 id="licencias-pedido-titulo">Entrega digital</h2>
            <div class="auth-alert auth-alert--ok" role="status"><?= $licenciasPedido === 1 ? 'El código de tu licencia' : 'Los códigos de tus licencias' ?> aparecerá<?= $licenciasPedido === 1 ? '' : 'n' ?> en la campana de notificaciones en 5 segundos. Después podrás consultarlo<?= $licenciasPedido === 1 ? '' : 's' ?> en <a href="mis_licencias.php">Mis licencias</a>.</div>
        </section>
    <?php endif; ?>

    <?php if ($aprobado && !in_array($pedido['estado_pedido'], ['entregado','canjeado','reembolsado','cancelado'], true)): ?><section class="account-section"><h2>Solicitar reembolso</h2><p class="field-hint">Se devuelve el pedido completo antes de confirmar entregas. Se recuperan las unidades de stock, se anulan los códigos digitales del pedido (no se reutilizan) y se revierten los puntos que hubiera generado.</p><form method="post" action="reembolsar.php" class="review-form" onsubmit="return confirm('¿Registrar el reembolso completo de este pedido?')"><?= campoCsrf() ?><input type="hidden" name="pedido_id" value="<?= (int)$pedido['id'] ?>"><label>Motivo <input name="motivo" minlength="5" maxlength="500" required></label><button class="secondary-button" type="submit">Reembolsar pedido</button></form></section><?php endif; ?>

    <div class="auth-actions">
        <?php if (!$aprobado): ?><a class="primary-button" href="checkout.php">Intentar de nuevo</a><?php endif; ?>
        <a class="secondary-button" href="index.php">Seguir comprando</a>
        <a class="secondary-button" href="mis_pedidos.php"><?= e(etiquetaCompras($usuario['rol'])) ?></a>
    </div>
<?php
cerrarPaginaAuth();
