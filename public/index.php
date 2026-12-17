<?php
// Los invitados comienzan en el formulario de inicio de sesión.
require_once __DIR__ . '/../includes/auth.php';
$usuario = usuarioActual();
if ($usuario && isset($_SESSION['pixelLootInvitadoExplorando'])) {
    unset($_SESSION['pixelLootInvitadoExplorando']);
}
$explorarComoInvitado = isset($_GET['explorar']) && $_GET['explorar'] === '1';
if (!$usuario && $explorarComoInvitado) {
    $_SESSION['pixelLootInvitadoExplorando'] = true;
}
if (!$usuario && empty($_SESSION['pixelLootInvitadoExplorando'])) {
    header('Location: login.php?volver=index.php');
    exit;
}
$modoInvitado = !$usuario;
evitarCache();

// El catálogo se carga desde MySQL (base pixel_loot). Ver config/db.php e includes/catalogo.php.
// Carrito, favoritos y vistos recientemente siguen guardándose en el navegador (localStorage).
require_once __DIR__ . '/../includes/catalogo.php';
require_once __DIR__ . '/../includes/ruleta.php';

$products = [];
$productosPorPagina = 8; // productos que se muestran por página del catálogo (cámbialo aquí si hace falta)
$catalogError = false;
$rouletteRewards = [];
$rouletteBalance = 0;
$rouletteCodes = [];
$cartCoupon = null;
$rouletteError = false;
$licenciasNuevas = [];
$errorNotificacionesLicencias = false;
$isLocalDemo = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
try {
    $pdo = conectar();
    $products = obtenerProductos($pdo);
} catch (PDOException $e) {
    error_log('PixelLoot: no se pudo cargar el catálogo: ' . $e->getMessage());
    $catalogError = true;
}
try {
    $pdoRuleta = conectar();
    $rouletteRewards = recompensasActivas($pdoRuleta);
    if (puedeComprar($usuario)) {
        $rouletteBalance = saldoPuntos($pdoRuleta, (int) $usuario['id']);
        $consultaCodigos = $pdoRuleta->prepare(
            "SELECT c.codigo_canje, r.nombre, r.descripcion, r.tipo_recompensa,
                    DATE_FORMAT(c.vence_en, '%d/%m/%Y') AS vence
             FROM canjes_recompensas c
             INNER JOIN recompensas r ON r.id = c.recompensa_id
             WHERE c.usuario_id = :usuario AND c.codigo_canje IS NOT NULL
               AND c.estado = 'disponible' AND (c.vence_en IS NULL OR c.vence_en > NOW())
             ORDER BY c.id DESC"
        );
        $consultaCodigos->execute([':usuario' => $usuario['id']]);
        $rouletteCodes = $consultaCodigos->fetchAll();

        if (!empty($_SESSION['pixelLootCuponRuleta'])) {
            $consultaCupon = $pdoRuleta->prepare(
                "SELECT c.codigo_canje, r.nombre, r.tipo_recompensa, r.porcentaje_descuento
                 FROM canjes_recompensas c
                 INNER JOIN recompensas r ON r.id = c.recompensa_id
                 WHERE c.usuario_id = :usuario AND c.codigo_canje = :codigo
                   AND c.estado = 'disponible' AND r.tipo_recompensa IN ('descuento', 'envio_gratis') AND r.activa = 1
                   AND (c.vence_en IS NULL OR c.vence_en > NOW())
                 LIMIT 1"
            );
            $consultaCupon->execute([
                ':usuario' => $usuario['id'],
                ':codigo' => (string) $_SESSION['pixelLootCuponRuleta'],
            ]);
            $cuponActivo = $consultaCupon->fetch();
            if ($cuponActivo) {
                $cartCoupon = [
                    'code' => $cuponActivo['codigo_canje'],
                    'name' => $cuponActivo['nombre'],
                    'type' => $cuponActivo['tipo_recompensa'],
                    'discount' => (float) $cuponActivo['porcentaje_descuento'],
                ];
            } else {
                unset($_SESSION['pixelLootCuponRuleta']);
            }
        }
    }
} catch (Throwable $e) {
    error_log('PixelLoot ruleta portada: ' . $e->getMessage());
    $rouletteError = true;
}

// Las licencias sin fecha de lectura alimentan la campana y permanecen nuevas hasta abrirla.
if (puedeComprar($usuario)) {
    try {
        $consultaNotificaciones = conectar()->prepare(
            "SELECT l.id, l.codigo_licencia, d.nombre_producto_copia, p.id AS pedido_id
             FROM codigos_licencia_digital l
             INNER JOIN detalle_pedido d ON d.id = l.detalle_pedido_id
             INNER JOIN pedidos p ON p.id = d.pedido_id
             WHERE l.usuario_asignado_id = :usuario AND p.usuario_id = :comprador
               AND p.estado_pago = 'aprobado' AND l.notificacion_leida_en IS NULL
               AND d.procesado_en <= DATE_SUB(NOW(), INTERVAL 5 SECOND)
             ORDER BY l.id DESC"
        );
        $consultaNotificaciones->execute([
            ':usuario' => $usuario['id'],
            ':comprador' => $usuario['id'],
        ]);
        $licenciasNuevas = $consultaNotificaciones->fetchAll();
    } catch (PDOException $e) {
        error_log('PixelLoot notificaciones de licencias: ' . $e->getMessage());
        $errorNotificacionesLicencias = true;
    }
}

$rouletteWeights = array_map(static fn (array $premio): float => (float) $premio['probabilidad_porcentaje'], $rouletteRewards);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($usuario): ?><meta name="pixel-user" content="<?= (int)$usuario['id'] ?>"><meta name="pixel-csrf" content="<?= e(tokenCsrf()) ?>"><?php endif; ?>
    <meta name="theme-color" content="#10121b">
    <title>PixelLoot — Tienda gamer</title>
    <link rel="stylesheet" href="<?= recurso('assets/styles.css') ?>">
    <link rel="stylesheet" href="<?= recurso('assets/favorites.css') ?>">
    <link rel="stylesheet" href="<?= recurso('assets/auth.css') ?>">
    <link rel="stylesheet" href="<?= recurso('assets/nav.css') ?>">
    <link rel="stylesheet" href="<?= recurso('assets/readability.css') ?>">
    <script src="<?= recurso('assets/theme.js') ?>" defer></script>
</head>
<body data-guest-mode="<?= $modoInvitado ? '1' : '0' ?>">
<div class="announcement"><?php if ($modoInvitado): ?>Estás explorando como invitado · <a href="login.php">Inicia sesión para comprar</a><?php else: ?>✦ Gana puntos con cada compra<?php endif; ?></div>
<header class="topbar">
    <a class="brand" href="#inicio" aria-label="PixelLoot inicio"><span class="brand-mark">P</span><span>pixel<span class="brand-accent">loot</span><small>LEVEL UP YOUR GEAR</small></span></a>
    <nav class="main-nav" aria-label="Navegación principal">
        <a class="active" href="#inicio" data-view="inicio">Tienda</a><a href="#ofertas" data-view="ofertas">Ofertas <span class="nav-dot"></span></a><a href="#recompensas" data-view="recompensas">Recompensas</a>
    </nav>
    <div class="header-actions">
        <button type="button" class="theme-toggle" data-theme-toggle aria-pressed="false">☼ Tema claro</button>
        <button class="icon-button search-toggle" aria-label="Buscar">⌕</button>
        <?php if ($usuario && puedeComprar($usuario)): ?>
            <div class="notification-menu" data-license-notifications data-csrf="<?= e(tokenCsrf()) ?>" data-endpoint="licencias_notificaciones.php" data-read-endpoint="licencias_notificaciones_leer.php">
                <button type="button" class="notification-bell" id="licenseNotificationBell" aria-label="Notificaciones<?= $licenciasNuevas ? ', ' . count($licenciasNuevas) . ' nuevas' : '' ?>" aria-expanded="false" aria-controls="licenseNotificationPanel">
                    <span aria-hidden="true">🔔</span>
                    <?php if ($licenciasNuevas): ?><span class="notification-count" id="licenseNotificationCount"><?= count($licenciasNuevas) ?></span><?php endif; ?>
                </button>
                <section class="notification-panel" id="licenseNotificationPanel" aria-label="Notificaciones de licencias" hidden>
                    <h2>Notificaciones</h2>
                    <?php if ($errorNotificacionesLicencias): ?>
                        <p class="notification-empty">Actualiza la base con <code>database/06_notificaciones_licencias.sql</code> para activar los avisos nuevos.</p>
                    <?php elseif ($licenciasNuevas): ?>
                        <ul class="notification-list">
                            <?php foreach ($licenciasNuevas as $notificacion): ?>
                                <li class="notification-item">
                                    <strong>Nueva licencia disponible</strong>
                                    <span><?= e($notificacion['nombre_producto_copia']) ?> · Pedido #<?= (int) $notificacion['pedido_id'] ?></span>
                                    <div class="notification-code-row">
                                        <code><?= e($notificacion['codigo_licencia']) ?></code>
                                        <button type="button" class="copy-button" data-copiar="<?= e($notificacion['codigo_licencia']) ?>" title="Copiar el código de <?= e($notificacion['nombre_producto_copia']) ?>">Copiar</button>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="notification-empty">No tienes mensajes nuevos.</p>
                    <?php endif; ?>
                    <a class="notification-all" href="mis_licencias.php">Ver mis licencias</a>
                </section>
            </div>
        <?php endif; ?>
        <?php if ($usuario): ?>
            <div class="user-menu">
                <button type="button" class="account-button" id="accountButton" aria-haspopup="true" aria-expanded="false" aria-controls="userDropdown"><span class="avatar"><?= e(mb_strtoupper(mb_substr($usuario['nombres'], 0, 1))) ?></span><span class="account-name">Hola, <?= e(explode(' ', trim($usuario['nombres']))[0]) ?></span><span class="chevron">⌄</span></button>
                <div class="user-dropdown" id="userDropdown" hidden>
                    <div class="user-info"><strong><?= e($usuario['nombres'] . ' ' . $usuario['apellidos']) ?></strong><span><?= e($usuario['correo']) ?></span><em class="role-badge"><?= e(['cliente' => 'Cliente', 'vendedor' => 'Vendedor', 'admin' => 'Administrador'][$usuario['rol']] ?? 'Cuenta') ?></em></div>
                    <nav class="user-links" aria-label="Mi cuenta">
                        <a href="perfil.php">Mi perfil</a><a href="#catalogo">Catálogo</a><a href="checkout.php" data-abrir-carrito>Carrito</a><a href="mis_pedidos.php"><?= e(etiquetaCompras($usuario['rol'])) ?></a><a href="mis_licencias.php">Mis licencias</a>
                        <?php if (in_array($usuario['rol'], ['vendedor', 'admin'], true)): ?><a href="vendedor.php">Panel de vendedor</a><?php endif; ?>
                        <?php if ($usuario['rol'] === 'admin'): ?><a href="admin.php">Panel de administrador</a><?php endif; ?>
                    </nav>
                    <form method="post" action="logout.php"><?= campoCsrf() ?><button type="submit" class="logout-button">Cerrar sesión</button></form>
                </div>
            </div>
        <?php else: ?>
            <a class="account-button" href="login.php"><span class="avatar">👤</span><span class="account-name">Iniciar sesión</span></a>
        <?php endif; ?>
        <button class="cart-button" id="openCart" aria-label="Abrir carrito">▱ <span>Carrito</span><b id="cartCount">0</b></button>
        <button class="menu-toggle" id="menuToggle" aria-label="Abrir menú">☰</button>
    </div>
</header>
<main>
<section class="hero" id="inicio">
    <div class="hero-copy"><div class="eyebrow"><span class="live-dot"></span> TU PRÓXIMO NIVEL EMPIEZA AQUÍ</div><h1>Equípate para<br>jugar <span>en serio.</span></h1><p>Periféricos increíbles, licencias digitales y recompensas que hacen cada compra más emocionante.</p><div class="hero-actions"><a href="#catalogo" class="primary-button">Explorar tienda <span>↗</span></a><a href="#recompensas" class="text-button">Conoce las recompensas <span>→</span></a></div><div class="hero-proof"><div class="proof-avatars"><i>🎮</i><i>⚡</i><i>👾</i></div><span><strong>+2.4k</strong> gamers ya están aquí</span><span class="proof-separator"></span><span>★★★★★ <small>4.9/5</small></span></div></div>
    <div class="hero-art" aria-label="Ilustración de productos gamer"><div class="orb orb-one"></div><div class="orb orb-two"></div><div class="hero-ring"></div><div class="hero-product hero-keyboard">⌨️</div><div class="hero-product hero-headphones">🎧</div><div class="hero-product hero-mouse">🖱️</div><div class="floating-label label-top"><span>✦</span> SETUP READY</div><div class="floating-label label-bottom"><span class="mini-fire">🔥</span><div><strong>+189 XP</strong><small>por esta compra</small></div></div><div class="hero-caption">LEVEL UP YOUR<br><b>EVERYDAY</b></div></div>
</section>
<section class="benefits" aria-label="Beneficios"><div><span class="benefit-icon">✦</span><p><b>Compra y gana</b><small>Acumula puntos en cada compra</small></p></div><div><span class="benefit-icon">⌁</span><p><b>Envíos a tu ritmo</b><small>Seguimiento de tus pedidos</small></p></div><div><span class="benefit-icon">▣</span><p><b>Licencias digitales</b><small>Recíbelas al instante en tu cuenta</small></p></div><div><span class="benefit-icon">♧</span><p><b>Vende con nosotros</b><small>Tu tienda, tu comunidad</small></p></div></section>
<section class="catalog-section" id="catalogo"><div class="section-heading"><div><div class="eyebrow">SELECCIÓN DE LA COMUNIDAD</div><h2 id="catalogTitle">Lo más <span>vendido</span></h2><p>Los productos destacados de nuestra comunidad gamer.</p></div><a class="view-all" href="#catalogo" id="viewAll">Ver todo <span>→</span></a></div>
    <?php if ($catalogError): ?><div class="catalog-alert" role="alert">No pudimos conectar con la base de datos. Verifica que MySQL esté encendido en XAMPP y que la base <b>pixel_loot</b> esté importada.</div><?php endif; ?>
    <div class="catalog-toolbar"><div class="filter-chips"><button class="filter-chip selected" data-filter="Todos">Todo el gear</button><button class="filter-chip" data-filter="Audio">Audio</button><button class="filter-chip" data-filter="Teclados">Teclados</button><button class="filter-chip" data-filter="Accesorios">Accesorios</button><button class="filter-chip" data-filter="Licencias">Licencias digitales</button></div><div class="catalog-tools"><label class="search-field"><span aria-hidden="true">⌕</span><input id="productSearch" type="search" placeholder="Buscar productos…" aria-label="Buscar por nombre o categoría"></label><label class="sort-control">Ordenar por <select id="sortSelect"><option value="featured">Destacados</option><option value="price-low">Menor precio</option><option value="price-high">Mayor precio</option></select></label></div></div>
    <div id="licenseSubfilters" class="license-subfilters" hidden aria-label="Tipos de licencias"><span>Explorar:</span><button type="button" class="license-chip selected" data-license-filter="Todos">Todas</button><button type="button" class="license-chip" data-license-filter="juegos">Juegos</button><button type="button" class="license-chip" data-license-filter="aplicaciones">Aplicaciones</button><button type="button" class="license-chip" data-license-filter="ia">Inteligencia artificial</button><button type="button" class="license-chip" data-license-filter="ofimatica">Ofimática</button></div>
    <div class="product-grid" id="productGrid" data-page-size="<?= (int) $productosPorPagina ?>"></div>
    <nav class="catalog-pagination" id="catalogPagination" aria-label="Paginación del catálogo" hidden></nav>
</section>
<section class="recent-section" id="recientes" aria-label="Vistos recientemente" hidden><div class="section-heading"><div><div class="eyebrow">TU HISTORIAL</div><h2>Vistos <span>recientemente</span></h2><p>Retoma donde lo dejaste.</p></div><button type="button" class="clear-recent" id="clearRecent">Limpiar historial <span>✕</span></button></div><div class="recent-list" id="recentList"></div></section>
<section class="catalog-section roulette-home-section" id="recompensas">
    <div class="section-heading"><div><div class="eyebrow">COMPRA · ACUMULA · GIRA</div><h2>Ruleta de <span>recompensas</span></h2><p>Usa tus puntos para ganar premios. Cada giro cuesta 100 puntos.</p></div></div>
    <?php if ($rouletteError): ?>
        <div class="catalog-alert" role="alert">No pudimos cargar la ruleta. Revisa que MySQL esté encendido.</div>
    <?php elseif (!$rouletteRewards): ?>
        <div class="empty-state">La ruleta aún no tiene premios disponibles.</div>
    <?php else: ?>
        <section class="roulette" data-ruleta data-total="<?= count($rouletteRewards) ?>" data-probabilidades="<?= e(json_encode($rouletteWeights)) ?>" data-premios="<?= e(json_encode($rouletteRewards, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>"<?= puedeComprar($usuario) ? ' data-csrf="' . e(tokenCsrf()) . '" data-saldo="' . (int) $rouletteBalance . '" data-costo="' . COSTO_GIRO . '"' : '' ?>>
            <div class="roulette-stage"><div class="roulette-pointer" aria-hidden="true">▼</div><svg class="roulette-disc" viewBox="0 0 360 360" role="img" aria-label="Ruleta con premios y sus colores"><g id="rouletteRotor"></g></svg><div class="roulette-hub" aria-hidden="true">✦</div></div>
            <div class="roulette-panel">
                <?php if (puedeComprar($usuario)): ?>
                    <p class="points-balance">Tus puntos: <b id="pointsBalance"><?= e(number_format($rouletteBalance, 0, ',', '.')) ?></b></p>
                    <button type="button" class="primary-button" id="spinButton">Girar (<?= COSTO_GIRO ?> puntos)</button>
                    <?php if ($isLocalDemo): ?><button type="button" class="secondary-button roulette-demo-reset" id="rouletteResetPoints">Restablecer saldo demo a 100 puntos</button><?php endif; ?>
                    <p class="roulette-result" id="spinResult" role="status" aria-live="polite"></p>
                <?php elseif ($usuario): ?>
                    <p class="auth-lead">La ruleta está disponible para cuentas de cliente y de vendedor.</p>
                <?php else: ?>
                    <p class="auth-lead">Inicia sesión para consultar tus puntos y girar.</p>
                    <a class="primary-button" href="login.php">Iniciar sesión</a>
                <?php endif; ?>
                <ul class="roulette-legend" aria-label="Premios y probabilidades">
                    <?php foreach ($rouletteRewards as $premio): ?>
                        <?php $colorPremio = preg_match('/^#[0-9a-f]{6}$/i', (string) $premio['color_ruleta']) ? $premio['color_ruleta'] : '#7661A8'; ?>
                        <li><i style="background:<?= e($colorPremio) ?>"></i><?= e($premio['nombre']) ?> <small>(<?= e(number_format((float) $premio['probabilidad_porcentaje'], 0, ',', '.')) ?> %)</small></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (puedeComprar($usuario)): ?>
                    <div class="roulette-coupon-panel">
                        <h3>Aplicar un código de recompensa</h3>
                        <p>Valida aquí tus descuentos o premios de envío gratis. Los descuentos respetan el máximo combinado del 50 % por producto.</p>
                        <form id="rouletteCouponForm" class="roulette-coupon-form" novalidate>
                            <label for="rouletteCouponCode">Código de recompensa</label>
                            <div><input id="rouletteCouponCode" name="codigo" type="text" maxlength="80" placeholder="PL-XXXXXXXXXX" autocomplete="off" required><button type="submit" class="secondary-button">Validar</button></div>
                            <p id="rouletteCouponMessage" class="field-hint" role="status"></p>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php if (puedeComprar($usuario)): ?>
            <section class="roulette-account-section">
                <button type="button" id="rouletteCodesToggle" class="secondary-button roulette-codes-toggle" aria-expanded="false" aria-controls="rouletteAccountDetails">Ver mis códigos <span id="rouletteCodesCount"><?= count($rouletteCodes) ?></span></button>
                <div id="rouletteAccountDetails" hidden>
                    <section class="account-section roulette-codes-section">
                        <h2>Códigos disponibles</h2>
                        <div id="rouletteCodesList" class="roulette-codes-list">
                    <?php if (!$rouletteCodes): ?><p id="rouletteCodesEmpty" class="empty-state">No tienes códigos pendientes por ahora.</p><?php endif; ?>
                    <?php foreach ($rouletteCodes as $codigo): ?>
                        <article class="roulette-code-card" data-claim-code="<?= e($codigo['codigo_canje']) ?>">
                            <div><strong><?= e($codigo['nombre']) ?></strong><small><?= e($codigo['descripcion']) ?><?= $codigo['vence'] ? ' · Vence ' . e($codigo['vence']) : '' ?></small></div>
                            <div class="roulette-code-value"><code><?= e($codigo['codigo_canje']) ?></code><button type="button" class="roulette-code-copy" data-copy-code="<?= e($codigo['codigo_canje']) ?>">Copiar</button></div>
                            <?php if (in_array($codigo['tipo_recompensa'], ['descuento', 'envio_gratis', 'periferico'], true)): ?><button type="button" class="roulette-code-use" data-use-code="<?= e($codigo['codigo_canje']) ?>"><?= $codigo['tipo_recompensa'] === 'envio_gratis' ? 'Aplicar envío gratis' : ($codigo['tipo_recompensa'] === 'periferico' ? 'Canjear periférico' : 'Usar en próxima compra') ?></button><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                        </div>
                    </section>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php if (!$modoInvitado): ?><section class="seller-cta"><div class="seller-icon">◈</div><div><div class="eyebrow">¿TIENES ALGO QUE NOS ENCANTE?</div><h2>Tu comunidad también puede ser <span>tu tienda.</span></h2><p>Regístrate como vendedor y comparte tus productos con otros gamers.</p></div><?php if (in_array($usuario['rol'], ['vendedor', 'admin'], true)): ?><a class="secondary-button" href="vendedor.php">Ir a mi panel <span>↗</span></a><?php else: ?><a class="secondary-button" href="registro.php?rol=vendedor" id="sellerLink">Quiero vender <span>↗</span></a><?php endif; ?></section><?php endif; ?>
</main>
<footer><a class="brand footer-brand" href="#inicio"><span class="brand-mark">P</span><span>pixel<span class="brand-accent">loot</span><small>LEVEL UP YOUR GEAR</small></span></a><span>Un prototipo académico · 2026</span><span>Hecho para subir de nivel ✦</span></footer>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<div class="overlay" id="overlay"></div><aside class="cart-drawer" id="cartDrawer" aria-label="Carrito de compras"><div class="drawer-header"><div><div class="eyebrow">TU SELECCIÓN</div><h2>Carrito <span id="drawerCount">(0)</span></h2></div><button class="close-button" id="closeCart" aria-label="Cerrar carrito">×</button></div><div class="cart-items" id="cartItems"></div><div class="cart-footer"><div class="cart-coupon-notice" id="cartCouponNotice" hidden>✓ Cupón aplicado: <strong id="cartCouponName"></strong> (<code id="cartCouponCode"></code>) · <span id="cartCouponBenefit"></span></div><div class="points-preview"><span>✦</span><div><b>¡También ganas puntos!</b><small>Se acreditan cuando recibas tu pedido.</small></div></div><div class="total-row"><span>Subtotal</span><strong id="cartSubtotal">$0</strong></div><div class="total-row cart-discount-row" id="cartDiscountRow" hidden><span>Descuentos</span><strong id="cartDiscount">−$0</strong></div><div class="total-row cart-final-total"><span>Total productos</span><strong id="cartTotal">$0</strong></div><button class="primary-button checkout-button" id="checkoutButton">Continuar compra <span>→</span></button><small class="demo-note" id="cartShippingNote">El envío se calcula al finalizar. Pago de demostración, sin cobros reales.</small></div></aside>
<div class="modal" id="demoModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle"><button class="close-button modal-close" id="closeModal" aria-label="Cerrar">×</button><div class="modal-icon">✦</div><div class="eyebrow">PROTOTIPO INTERACTIVO</div><h2 id="modalTitle">Esta función viene en el siguiente Sprint</h2><p>Esta pantalla es una guía visual. El equipo puede conectar aquí el flujo real de registro, pagos simulados y recompensas.</p><button class="primary-button" id="modalOk">Entendido <span>✓</span></button></div>
<div class="product-modal" id="productModal" role="dialog" aria-modal="true" aria-labelledby="detailName"><button class="close-button product-modal-close" id="closeProduct" aria-label="Cerrar detalle">×</button><div class="detail-visual" id="detailVisual"><img id="detailImage" alt="" hidden><span id="detailIcon"></span><span class="product-tag" id="detailTag"></span></div><div class="detail-content"><div class="eyebrow" id="detailCategory"></div><h2 id="detailName"></h2><div class="product-rating">★ <span id="detailRating"></span> <span id="detailRatingCount">(0 opiniones verificadas)</span></div><p class="detail-description" id="detailDescription"></p><section class="verified-reviews" aria-label="Opiniones de compradores"><h3>Opiniones de compradores</h3><div id="detailReviews" aria-live="polite"></div></section><div class="detail-availability"><span class="live-dot"></span><span id="detailAvailability"></span></div><div class="detail-price" id="detailPrice"></div><?php if (!$modoInvitado): ?><button class="primary-button detail-add" id="detailAdd">Agregar al carrito <span>＋</span></button><?php endif; ?></div></div>
<script>window.PRODUCTS = <?= json_encode($products, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>; window.PIXEL_LOOT_COUPON = <?= json_encode($cartCoupon, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script><script src="<?= recurso('assets/app.js') ?>"></script><script src="<?= recurso('assets/favorites.js') ?>"></script><script src="<?= recurso('assets/auth.js') ?>"></script><script src="<?= recurso('assets/nav.js') ?>"></script><script src="<?= recurso('assets/notificaciones.js') ?>"></script><script src="<?= recurso('assets/copiar.js') ?>"></script><?php if ($rouletteRewards): ?><script src="<?= recurso('assets/ruleta.js') ?>"></script><?php endif; ?>
</body></html>
