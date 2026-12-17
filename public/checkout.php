<?php
// Finalizar compra: revisar el carrito, ingresar los datos de envío y confirmar un pedido de prueba.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/checkout.php';

$usuario = exigirRol(...ROLES_COMPRADORES);   // cliente o vendedor (el vendedor compra con su misma cuenta)

// Entrada por GET: una página mínima que lee el carrito guardado en el navegador y lo envía por POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abrirPaginaAuth('Finalizar compra', true, ['assets/checkout.js']);
    ?>
    <div class="eyebrow">FINALIZAR COMPRA</div>
    <h1>Revisa tu <span>pedido</span></h1>
    <p class="auth-lead" data-cargando>Cargando tu carrito…</p>
    <form method="post" action="checkout.php" data-cargar-carrito hidden>
        <input type="hidden" name="accion" value="revisar">
        <input type="hidden" name="carrito" value="">
    </form>
    <div data-carrito-vacio hidden>
        <div class="empty-state">Tu carrito está vacío. Agrega productos desde la tienda para continuar.</div>
        <div class="auth-actions auth-actions--top"><a class="primary-button" href="index.php">Ir a la tienda</a></div>
    </div>
    <noscript><div class="auth-alert" role="alert">Activa JavaScript para continuar con tu compra.</div></noscript>
    <?php
    cerrarPaginaAuth();
    exit;
}

$pdo = conectar();
$accion = campoPost('accion');
$carrito = leerCarrito(campoPost('carrito'));
$errGeneral = null;
$errEnvio = [];
$vista = ['lineas' => [], 'errores' => [], 'avisos' => []];
$envio = [];
$resultadoSim = 'aprobado';
$codigoCupon = isset($_SESSION['pixelLootCuponRuleta']) ? (string) $_SESSION['pixelLootCuponRuleta'] : null;
$cuponRuleta = null;
$porcentajeCupon = 0.0;
$envioGratisCupon = false;
$alertaCupon = null;

try {
    if ($codigoCupon !== null && $codigoCupon !== '') {
        $cuponRuleta = buscarCuponRuleta($pdo, (int) $usuario['id'], $codigoCupon);
        if ($cuponRuleta) {
            if ($cuponRuleta['tipo_recompensa'] === 'descuento') {
                $porcentajeCupon = (float) $cuponRuleta['porcentaje_descuento'];
            } else {
                $envioGratisCupon = true;
            }
        } else {
            unset($_SESSION['pixelLootCuponRuleta']);
            $codigoCupon = null;
            $alertaCupon = 'El cupón guardado ya venció o fue usado. La compra continuará sin ese descuento.';
        }
    }
    $vista = resolverCarrito($pdo, $carrito, false, $porcentajeCupon, (int) $usuario['id']);
    $envio = datosEnvioPorDefecto($pdo, $usuario);

    if ($accion === 'confirmar') {
        $tokenEsperado = (string) ($_SESSION['checkout_token'] ?? '');
        if (!validarCsrf()) {
            $errGeneral = 'El formulario expiró. Vuelve a intentarlo.';
        } elseif ($tokenEsperado === '' || !hash_equals($tokenEsperado, campoPost('token'))) {
            $errGeneral = 'Este pedido ya se procesó o el formulario expiró. Revisa "' . etiquetaCompras($usuario['rol']) . '" antes de volver a intentarlo.';
        } elseif (!$vista['lineas']) {
            $errGeneral = 'Tu carrito está vacío.';
        } elseif ($vista['errores']) {
            $errGeneral = 'Hay productos que no se pueden comprar. Revisa los avisos del pedido y ajusta tu carrito.';
        } else {
            $totalesPrevios = calcularTotales($vista['lineas'], $envioGratisCupon);
            $resultadoSim = campoPost('resultado') === 'rechazado' ? 'rechazado' : 'aprobado';
            $datosEnvio = null;
            if ($totalesPrevios['requiere_envio']) {
                [$envio, $errEnvio] = validarDatosEnvio();
                $datosEnvio = $envio;
            }
            if (!$errEnvio) {
                $registro = registrarPedido($pdo, $usuario, $carrito, $datosEnvio, $resultadoSim, $codigoCupon);
                unset($_SESSION['checkout_token']);
                if ($registro['aprobado']) {
                    $_SESSION['vaciar_carrito'] = true;   // el carrito del navegador se vacía al ver la confirmación
                    $_SESSION['pedido_licencia_reciente'] = $registro['id'];
                    if ($registro['cupon_aplicado']) {
                        unset($_SESSION['pixelLootCuponRuleta']);
                        $_SESSION['codigo_ruleta_canjeado_pedido'] = $registro['id'];
                    }
                }
                header('Location: pedido.php?id=' . $registro['id']);
                exit;
            }
        }
    }
} catch (PDOException $ex) {
    error_log('PixelLoot checkout: ' . $ex->getMessage());
    $errGeneral = str_contains($ex->getMessage(), 'estado_entrega')
        ? 'La base de datos necesita la actualización de entregas. En phpMyAdmin ejecuta una sola vez database/03_entregas_por_vendedor.sql y vuelve a intentar. No se realizó ningún cobro.'
        : 'No pudimos procesar tu pedido. No se realizó ningún cobro. Revisa las migraciones de la base de datos y vuelve a intentarlo.';
} catch (RuntimeException $ex) {
    $errGeneral = $ex->getMessage();
    try {
        $vista = resolverCarrito($pdo, $carrito, false, $porcentajeCupon, (int) $usuario['id']);
    } catch (PDOException $ignorar) {
        // se mantiene la vista anterior
    }
}

// Token de un solo uso: evita que un doble clic o recargar la página cree dos pedidos.
$token = bin2hex(random_bytes(16));
$_SESSION['checkout_token'] = $token;

$totales = calcularTotales($vista['lineas'], $envioGratisCupon);

abrirPaginaAuth('Finalizar compra', true, ['assets/checkout.js']);
?>
    <div class="eyebrow">FINALIZAR COMPRA</div>
    <h1>Revisa tu <span>pedido</span></h1>
    <p class="auth-lead">Confirma tu pedido de prueba. En este prototipo no se realiza ningún cobro real.</p>

    <?php foreach ($vista['avisos'] as $aviso) { mostrarFlash(['tipo' => 'aviso', 'mensaje' => $aviso]); } ?>
    <?php if ($errGeneral): ?><div class="auth-alert" role="alert"><?= e($errGeneral) ?></div><?php endif; ?>
    <?php if ($alertaCupon): ?><div class="auth-alert" role="status"><?= e($alertaCupon) ?></div><?php endif; ?>

<?php if (!$vista['lineas']): ?>
    <div class="empty-state">Tu carrito está vacío. Agrega productos desde la tienda para continuar.</div>
    <div class="auth-actions auth-actions--top"><a class="primary-button" href="index.php">Ir a la tienda</a></div>
<?php else: ?>
    <form method="post" action="checkout.php" novalidate data-una-vez>
        <?= campoCsrf() ?>
        <input type="hidden" name="accion" value="confirmar">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <input type="hidden" name="carrito" value="<?= e(json_encode($carrito, JSON_FORCE_OBJECT)) ?>">

        <section class="account-section">
            <h2>1. Tu pedido</h2>
            <div class="account-table-wrap">
                <table class="account-table">
                    <thead><tr><th>Producto</th><th class="num">Cant.</th><th class="num">Precio</th><th class="num">Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($vista['lineas'] as $linea): ?>
                        <tr>
                            <td class="wrap"><?= e($linea['nombre']) ?><?php if ($linea['problema'] !== null): ?><span class="line-problem"><?= e($linea['problema']) ?></span><?php endif; ?></td>
                            <td class="num"><?= (int) $linea['cantidad'] ?></td>
                            <td class="num"><?= e(dinero($linea['precio'])) ?></td>
                            <td class="num"><?= e(dinero($linea['total_linea'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <dl class="totales">
                <div><dt>Subtotal</dt><dd><?= e(dinero($totales['subtotal'])) ?></dd></div>
                <?php if ($totales['descuento'] > 0): ?><div><dt>Descuentos</dt><dd>−<?= e(dinero($totales['descuento'])) ?></dd></div><?php endif; ?>
                <div><dt>Envío</dt><dd><?= !$totales['requiere_envio'] ? 'No aplica (entrega digital)' : ($totales['envio'] > 0 ? e(dinero($totales['envio'])) : 'Gratis') ?></dd></div>
                <div class="total-final"><dt>Total</dt><dd><?= e(dinero($totales['total'])) ?></dd></div>
            </dl>
            <?php if ($cuponRuleta && $cuponRuleta['tipo_recompensa'] === 'descuento'): ?><p class="field-hint">Cupón aplicado: <b><?= e($cuponRuleta['nombre']) ?></b> (<?= e(number_format($porcentajeCupon, 0, ',', '.')) ?> % adicional, máximo combinado del 50 % por producto).</p><?php elseif ($cuponRuleta && $cuponRuleta['tipo_recompensa'] === 'envio_gratis' && $totales['requiere_envio']): ?><p class="field-hint">Cupón aplicado: <b><?= e($cuponRuleta['nombre']) ?></b>. El envío de periféricos será gratis.</p><?php elseif ($cuponRuleta && $cuponRuleta['tipo_recompensa'] === 'envio_gratis'): ?><p class="field-hint">Tu pedido solo contiene licencias digitales; no necesita envío y el código quedará disponible para otro pedido con periféricos.</p><?php endif; ?>
            <?php if ($totales['requiere_envio'] && !$envioGratisCupon): ?>
                <p class="field-hint">El envío cuesta <?= e(dinero(ENVIO_COSTO)) ?>. Solo queda gratis al aplicar un cupón de envío gratis de la ruleta.</p>
            <?php endif; ?>
        </section>

        <section class="account-section">
            <h2>2. Datos de envío</h2>
        <?php if ($totales['requiere_envio']): ?>
            <div class="field">
                <label for="nombre_destinatario">Nombre de quien recibe</label>
                <input id="nombre_destinatario" name="nombre_destinatario" type="text" maxlength="160" autocomplete="name" required value="<?= e($envio['nombre_destinatario'] ?? '') ?>"<?= atributosError($errEnvio, 'nombre_destinatario') ?>>
                <?= errorCampo($errEnvio, 'nombre_destinatario') ?>
            </div>
            <div class="field">
                <label for="telefono">Teléfono</label>
                <input id="telefono" name="telefono" type="tel" maxlength="40" autocomplete="tel" required value="<?= e($envio['telefono'] ?? '') ?>"<?= atributosError($errEnvio, 'telefono') ?>>
                <?= errorCampo($errEnvio, 'telefono') ?>
            </div>
            <div class="field">
                <label for="direccion_linea">Dirección</label>
                <input id="direccion_linea" name="direccion_linea" type="text" maxlength="240" autocomplete="street-address" required value="<?= e($envio['direccion_linea'] ?? '') ?>"<?= atributosError($errEnvio, 'direccion_linea') ?>>
                <?= errorCampo($errEnvio, 'direccion_linea') ?>
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="ciudad">Ciudad</label>
                    <input id="ciudad" name="ciudad" type="text" maxlength="100" autocomplete="address-level2" required value="<?= e($envio['ciudad'] ?? '') ?>"<?= atributosError($errEnvio, 'ciudad') ?>>
                    <?= errorCampo($errEnvio, 'ciudad') ?>
                </div>
                <div class="field">
                    <label for="departamento">Departamento</label>
                    <input id="departamento" name="departamento" type="text" maxlength="100" autocomplete="address-level1" required value="<?= e($envio['departamento'] ?? '') ?>"<?= atributosError($errEnvio, 'departamento') ?>>
                    <?= errorCampo($errEnvio, 'departamento') ?>
                </div>
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="codigo_postal">Código postal <span class="optional">(opcional)</span></label>
                    <input id="codigo_postal" name="codigo_postal" type="text" maxlength="24" autocomplete="postal-code" value="<?= e($envio['codigo_postal'] ?? '') ?>"<?= atributosError($errEnvio, 'codigo_postal') ?>>
                    <?= errorCampo($errEnvio, 'codigo_postal') ?>
                </div>
                <div class="field">
                    <label for="pais">País</label>
                    <input id="pais" name="pais" type="text" maxlength="80" autocomplete="country-name" required value="<?= e($envio['pais'] ?? 'Colombia') ?>"<?= atributosError($errEnvio, 'pais') ?>>
                    <?= errorCampo($errEnvio, 'pais') ?>
                </div>
            </div>
        <?php else: ?>
            <div class="empty-state">Tu pedido solo tiene licencias digitales, así que no necesitas dirección de envío. Si el pago se aprueba, los códigos aparecerán en tus notificaciones y en «Mis licencias».</div>
        <?php endif; ?>
        </section>

        <section class="account-section">
            <h2>3. Pago simulado</h2>
            <div class="field">
                <label for="resultado">Resultado de la simulación</label>
                <select id="resultado" name="resultado">
                    <option value="aprobado"<?= $resultadoSim === 'aprobado' ? ' selected' : '' ?>>Aprobar el pago</option>
                    <option value="rechazado"<?= $resultadoSim === 'rechazado' ? ' selected' : '' ?>>Rechazar el pago</option>
                </select>
                <p class="field-hint">Solo para pruebas: aquí no se ingresa ninguna tarjeta ni se cobra dinero. Elige qué resultado quieres simular.</p>
            </div>
        </section>

        <button type="submit" class="primary-button auth-submit"<?= $vista['errores'] ? ' disabled' : '' ?>>Confirmar pedido de prueba <span>→</span></button>
    </form>
    <p class="auth-switch"><a href="index.php">← Volver a la tienda</a></p>
<?php endif; ?>
<?php
cerrarPaginaAuth();
