<?php
// Panel administrativo: consulta vendedores, revisa sus publicaciones y conserva historial de moderación.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/catalogo.php';

$administrador = exigirRol('admin');
$pdo = conectar();
$buscarVendedor = trim((string) ($_GET['buscar_vendedor'] ?? ''));
$buscarProducto = trim((string) ($_GET['buscar_producto'] ?? ''));
$buscarVendedor = mb_substr($buscarVendedor, 0, 100, 'UTF-8');
$buscarProducto = mb_substr($buscarProducto, 0, 100, 'UTF-8');
$estadoFiltro = (string) ($_GET['estado'] ?? '');
$estados = [
    '' => 'Todos los estados', 'activo' => 'Activo', 'agotado' => 'Agotado',
    'inactivo' => 'Pausado', 'borrador' => 'Borrador', 'eliminado' => 'Retirado',
];
if (!array_key_exists($estadoFiltro, $estados)) $estadoFiltro = '';
$vendedorId = filter_var($_GET['vendedor'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$vendedorId = $vendedorId === false ? 0 : (int) $vendedorId;
$vendedores = [];
$productos = [];
$historialModeracion = [];
$vendedorSeleccionado = null;
$errorPanel = false;
$estadoProducto = [
    'activo' => 'Activo', 'agotado' => 'Agotado', 'inactivo' => 'Pausado',
    'borrador' => 'Borrador', 'eliminado' => 'Retirado',
];
$categoriaLicencia = [
    'juegos' => 'Juegos', 'aplicaciones' => 'Aplicaciones',
    'ia' => 'Inteligencia artificial', 'ofimatica' => 'Ofimática', 'otras' => 'Otras',
];

try {
    $consultaVendedores = "SELECT u.id, u.nombres, u.apellidos, u.correo, u.activo, u.creado_en,
             COUNT(p.id) AS total_publicaciones,
             SUM(CASE WHEN p.estado <> 'eliminado' THEN 1 ELSE 0 END) AS publicaciones_visibles,
             SUM(CASE WHEN p.estado = 'activo' THEN 1 ELSE 0 END) AS publicaciones_activas
        FROM usuarios u LEFT JOIN productos p ON p.vendedor_id = u.id
       WHERE u.rol = 'vendedor'";
    $parametrosVendedores = [];
    if ($buscarVendedor !== '') {
        $consultaVendedores .= ' AND (u.nombres LIKE ? OR u.apellidos LIKE ? OR u.correo LIKE ?)';
        $terminoVendedor = '%' . $buscarVendedor . '%';
        array_push($parametrosVendedores, $terminoVendedor, $terminoVendedor, $terminoVendedor);
    }
    $consultaVendedores .= ' GROUP BY u.id ORDER BY u.creado_en DESC';
    $stmtVendedores = $pdo->prepare($consultaVendedores);
    $stmtVendedores->execute($parametrosVendedores);
    $vendedores = $stmtVendedores->fetchAll();

    if ($vendedorId > 0) {
        $stmtVendedor = $pdo->prepare("SELECT id, nombres, apellidos, correo, activo, creado_en FROM usuarios WHERE id = ? AND rol = 'vendedor' LIMIT 1");
        $stmtVendedor->execute([$vendedorId]);
        $vendedorSeleccionado = $stmtVendedor->fetch() ?: null;
        if (!$vendedorSeleccionado) $vendedorId = 0;
    }

    $condicionesProducto = ['p.vendedor_id IS NOT NULL'];
    $parametrosProducto = [];
    if ($vendedorId > 0) {
        $condicionesProducto[] = 'p.vendedor_id = ?';
        $parametrosProducto[] = $vendedorId;
    }
    if ($estadoFiltro !== '') {
        $condicionesProducto[] = 'p.estado = ?';
        $parametrosProducto[] = $estadoFiltro;
    }
    if ($buscarProducto !== '') {
        $condicionesProducto[] = '(p.nombre LIKE ? OR u.nombres LIKE ? OR u.apellidos LIKE ? OR u.correo LIKE ?)';
        $terminoProducto = '%' . $buscarProducto . '%';
        array_push($parametrosProducto, $terminoProducto, $terminoProducto, $terminoProducto, $terminoProducto);
    }
    $consultaProductos = "SELECT p.id, p.nombre, p.tipo_producto, p.categoria_licencia, p.precio,
             p.cantidad_disponible, p.estado, p.creado_en, u.id AS vendedor_id,
             u.nombres AS vendedor_nombres, u.apellidos AS vendedor_apellidos, u.correo AS vendedor_correo,
             (SELECT m.accion FROM moderaciones_productos m WHERE m.producto_id = p.id ORDER BY m.id DESC LIMIT 1) AS ultima_moderacion
        FROM productos p INNER JOIN usuarios u ON u.id = p.vendedor_id
       WHERE " . implode(' AND ', $condicionesProducto) . ' ORDER BY p.actualizado_en DESC LIMIT 200';
    $stmtProductos = $pdo->prepare($consultaProductos);
    $stmtProductos->execute($parametrosProducto);
    $productos = $stmtProductos->fetchAll();

    $historialModeracion = $pdo->query("SELECT m.producto_id, m.accion, m.estado_anterior, m.motivo, m.creado_en,
             p.nombre AS producto_nombre, a.nombres AS admin_nombres, a.apellidos AS admin_apellidos,
             v.nombres AS vendedor_nombres, v.apellidos AS vendedor_apellidos
        FROM moderaciones_productos m
        INNER JOIN productos p ON p.id = m.producto_id
        INNER JOIN usuarios a ON a.id = m.administrador_id
        LEFT JOIN usuarios v ON v.id = p.vendedor_id
       ORDER BY m.creado_en DESC LIMIT 12")->fetchAll();
} catch (PDOException $ex) {
    error_log('PixelLoot panel admin: ' . $ex->getMessage());
    $errorPanel = true;
}

$resumen = $pdo->query("SELECT
    (SELECT COUNT(*) FROM usuarios WHERE rol = 'vendedor') AS vendedores,
    (SELECT COUNT(*) FROM productos WHERE vendedor_id IS NOT NULL AND estado <> 'eliminado') AS publicaciones,
    (SELECT COUNT(*) FROM productos WHERE vendedor_id IS NOT NULL AND estado = 'activo') AS activas,
    (SELECT COUNT(*) FROM moderaciones_productos WHERE accion = 'retiro') AS retiros")->fetch();
$aviso = tomarFlash();

abrirPaginaAuth('Panel de administrador', true);
?>
<div class="eyebrow">CONTROL DE PIXELLOOT</div>
<h1>Panel de <span>administrador</span></h1>
<p class="auth-lead">Hola, <b><?= e($administrador['nombres']) ?></b>. Revisa las cuentas de vendedores y sus publicaciones.</p>
<?php mostrarFlash($aviso); ?>

<?php if ($errorPanel): ?>
    <div class="auth-alert" role="alert">No se pudo cargar toda la información administrativa. Revisa la conexión y las migraciones de la base de datos.</div>
<?php else: ?>
    <section class="seller-summary admin-summary" aria-label="Resumen de administración">
        <article class="seller-summary-card"><span class="seller-summary-icon" aria-hidden="true">♙</span><div><span class="seller-summary-label">Vendedores</span><strong><?= (int) $resumen['vendedores'] ?></strong></div></article>
        <article class="seller-summary-card"><span class="seller-summary-icon" aria-hidden="true">▦</span><div><span class="seller-summary-label">Publicaciones visibles</span><strong><?= (int) $resumen['publicaciones'] ?></strong></div></article>
        <article class="seller-summary-card"><span class="seller-summary-icon" aria-hidden="true">↗</span><div><span class="seller-summary-label">Publicadas</span><strong><?= (int) $resumen['activas'] ?></strong></div></article>
        <article class="seller-summary-card"><span class="seller-summary-icon" aria-hidden="true">✓</span><div><span class="seller-summary-label">Retiros registrados</span><strong><?= (int) $resumen['retiros'] ?></strong></div></article>
    </section>

    <section class="account-section" id="vendedores">
        <div class="seller-section-heading"><div><h2>Vendedores</h2><p class="field-hint">Abre un perfil para revisar las publicaciones asociadas a esa cuenta.</p></div></div>
        <form class="seller-product-filters" method="get" action="admin.php#vendedores">
            <label class="field seller-search-field" for="buscar_vendedor">Buscar vendedor<input id="buscar_vendedor" name="buscar_vendedor" type="search" maxlength="100" value="<?= e($buscarVendedor) ?>" placeholder="Nombre o correo"></label>
            <button type="submit" class="secondary-button">Buscar</button>
            <?php if ($buscarVendedor !== ''): ?><a class="seller-clear-filter" href="admin.php#vendedores">Limpiar</a><?php endif; ?>
        </form>
        <?php if (!$vendedores): ?>
            <div class="empty-state">No encontramos vendedores con esa búsqueda.</div>
        <?php else: ?>
            <div class="account-table-wrap"><table class="account-table">
                <thead><tr><th>Vendedor</th><th>Correo</th><th>Cuenta</th><th>Publicaciones</th><th>Acción</th></tr></thead>
                <tbody><?php foreach ($vendedores as $vendedor): ?>
                    <tr>
                        <td><?= e($vendedor['nombres'] . ' ' . $vendedor['apellidos']) ?></td>
                        <td><?= e($vendedor['correo']) ?></td>
                        <td><span class="seller-product-status seller-product-status--<?= (int) $vendedor['activo'] === 1 ? 'activo' : 'inactivo' ?>"><?= (int) $vendedor['activo'] === 1 ? 'Activa' : 'Suspendida' ?></span></td>
                        <td><?= (int) $vendedor['publicaciones_visibles'] ?> visibles de <?= (int) $vendedor['total_publicaciones'] ?> registradas</td>
                        <td class="admin-vendor-actions">
                            <a class="seller-product-edit" href="admin.php?vendedor=<?= (int) $vendedor['id'] ?>#perfil-vendedor">Ver perfil y productos</a>
                            <form method="post" action="admin_vendedor_estado.php" data-confirm="<?= (int) $vendedor['activo'] === 1 ? '¿Suspender este vendedor? Sus publicaciones dejarán de mostrarse y no podrán comprarse.' : '¿Reactivar este vendedor? Sus publicaciones activas volverán al catálogo.' ?>">
                                <?= campoCsrf() ?><input type="hidden" name="vendedor_id" value="<?= (int) $vendedor['id'] ?>">
                                <input type="hidden" name="accion" value="<?= (int) $vendedor['activo'] === 1 ? 'suspender' : 'reactivar' ?>">
                                <button type="submit" class="table-action<?= (int) $vendedor['activo'] === 1 ? ' table-action--delete' : '' ?>"><?= (int) $vendedor['activo'] === 1 ? 'Suspender vendedor' : 'Reactivar vendedor' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <?php if ($vendedorSeleccionado): ?>
        <section class="account-section admin-seller-profile" id="perfil-vendedor">
            <div class="seller-section-heading"><div><h2>Perfil del vendedor</h2><p class="field-hint">Información de la cuenta seleccionada para la revisión.</p></div><a class="seller-clear-filter" href="admin.php#vendedores">Cerrar perfil</a></div>
            <dl class="datos-pedido admin-seller-details">
                <div><dt>Nombre</dt><dd><?= e($vendedorSeleccionado['nombres'] . ' ' . $vendedorSeleccionado['apellidos']) ?></dd></div>
                <div><dt>Correo</dt><dd><?= e($vendedorSeleccionado['correo']) ?></dd></div>
                <div><dt>Cuenta</dt><dd><?= (int) $vendedorSeleccionado['activo'] === 1 ? 'Activa' : 'Desactivada' ?></dd></div>
                <div><dt>Registrado</dt><dd><?= e(date('d/m/Y', strtotime($vendedorSeleccionado['creado_en']))) ?></dd></div>
            </dl>
        </section>
    <?php endif; ?>

    <section class="account-section" id="productos">
        <div class="seller-section-heading"><div><h2><?= $vendedorSeleccionado ? 'Productos de ' . e($vendedorSeleccionado['nombres']) : 'Publicaciones de vendedores' ?></h2><p class="field-hint">Retirar una publicación la oculta del catálogo y conserva pedidos, licencias e historial.</p></div></div>
        <form class="seller-product-filters admin-product-filters" method="get" action="admin.php#productos">
            <?php if ($vendedorSeleccionado): ?><input type="hidden" name="vendedor" value="<?= (int) $vendedorSeleccionado['id'] ?>"><?php endif; ?>
            <?php if ($buscarVendedor !== ''): ?><input type="hidden" name="buscar_vendedor" value="<?= e($buscarVendedor) ?>"><?php endif; ?>
            <label class="field seller-search-field" for="buscar_producto">Buscar producto o vendedor<input id="buscar_producto" name="buscar_producto" type="search" maxlength="100" value="<?= e($buscarProducto) ?>" placeholder="Nombre de producto, vendedor o correo"></label>
            <label class="field seller-state-field" for="estado_producto">Estado<select id="estado_producto" name="estado"><?php foreach ($estados as $codigo => $nombre): ?><option value="<?= e($codigo) ?>"<?= $estadoFiltro === $codigo ? ' selected' : '' ?>><?= e($nombre) ?></option><?php endforeach; ?></select></label>
            <button type="submit" class="secondary-button">Filtrar</button>
        </form>
        <?php if (!$productos): ?>
            <div class="empty-state">No hay publicaciones que coincidan con los filtros.</div>
        <?php else: ?>
            <div class="account-table-wrap"><table class="account-table admin-products-table">
                <thead><tr><th>Producto</th><th>Vendedor</th><th>Tipo</th><th>Precio</th><th>Existencias</th><th>Estado</th><th>Moderación</th></tr></thead>
                <tbody><?php foreach ($productos as $producto): ?>
                    <?php $tipoLicencia = $categoriaLicencia[$producto['categoria_licencia'] ?? ''] ?? 'Licencia digital'; ?>
                    <tr>
                        <td><?= e($producto['nombre']) ?></td>
                        <td><a href="admin.php?vendedor=<?= (int) $producto['vendedor_id'] ?>#perfil-vendedor"><?= e($producto['vendedor_nombres'] . ' ' . $producto['vendedor_apellidos']) ?></a><small class="admin-product-email"><?= e($producto['vendedor_correo']) ?></small></td>
                        <td><?= $producto['tipo_producto'] === 'licencia_digital' ? e($tipoLicencia) : 'Periférico' ?></td>
                        <td>$<?= e(number_format((float) $producto['precio'], 0, ',', '.')) ?></td>
                        <td><?= (int) $producto['cantidad_disponible'] ?></td>
                        <td><span class="seller-product-status seller-product-status--<?= e($producto['estado']) ?>"><?= e($estadoProducto[$producto['estado']] ?? $producto['estado']) ?></span></td>
                        <td>
                            <?php if ($producto['estado'] !== 'eliminado'): ?>
                                <form class="admin-moderate-form" method="post" action="admin_producto_retirar.php" data-confirm="¿Retirar esta publicación del catálogo? La acción quedará registrada.">
                                    <?= campoCsrf() ?><input type="hidden" name="producto_id" value="<?= (int) $producto['id'] ?>">
                                    <input type="hidden" name="vendedor" value="<?= (int) $producto['vendedor_id'] ?>"><input type="hidden" name="buscar_producto" value="<?= e($buscarProducto) ?>"><input type="hidden" name="estado" value="<?= e($estadoFiltro) ?>">
                                    <label class="admin-reason-label">Motivo<input name="motivo" type="text" minlength="5" maxlength="500" required placeholder="Explica el incumplimiento"></label>
                                    <button type="submit" class="table-action table-action--delete">Retirar producto</button>
                                </form>
                            <?php elseif ($producto['ultima_moderacion'] === 'retiro'): ?>
                                <form class="admin-moderate-form" method="post" action="admin_producto_restaurar.php" data-confirm="¿Restaurar esta publicación? Se recuperará según su estado anterior e inventario.">
                                    <?= campoCsrf() ?><input type="hidden" name="producto_id" value="<?= (int) $producto['id'] ?>">
                                    <input type="hidden" name="vendedor" value="<?= (int) $producto['vendedor_id'] ?>"><input type="hidden" name="buscar_producto" value="<?= e($buscarProducto) ?>"><input type="hidden" name="estado" value="<?= e($estadoFiltro) ?>">
                                    <label class="admin-reason-label">Motivo de restauración<input name="motivo" type="text" minlength="5" maxlength="500" required placeholder="Anota por qué se restaura"></label>
                                    <button type="submit" class="table-action">Restaurar publicación</button>
                                </form>
                            <?php else: ?><span class="field-hint">Retirado por el vendedor</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div>
            <?php if (count($productos) === 200): ?><p class="field-hint">Se muestran hasta 200 resultados. Usa los filtros para acotar la búsqueda.</p><?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="account-section" id="moderaciones">
        <div class="seller-section-heading"><div><h2>Historial de moderación</h2><p class="field-hint">Últimos retiros, restauraciones y sus motivos.</p></div></div>
        <?php if (!$historialModeracion): ?><div class="empty-state">Aún no hay acciones de moderación registradas.</div>
        <?php else: ?><div class="account-table-wrap"><table class="account-table"><thead><tr><th>Fecha</th><th>Acción</th><th>Producto</th><th>Vendedor</th><th>Administrador</th><th>Motivo</th></tr></thead><tbody>
            <?php foreach ($historialModeracion as $registro): ?><tr><td><?= e(date('d/m/Y H:i', strtotime($registro['creado_en']))) ?></td><td><?= $registro['accion'] === 'restauracion' ? 'Restauración' : 'Retiro' ?></td><td><?= e($registro['producto_nombre']) ?> (#<?= (int) $registro['producto_id'] ?>)</td><td><?= e(trim(($registro['vendedor_nombres'] ?? '') . ' ' . ($registro['vendedor_apellidos'] ?? '')) ?: 'Cuenta sin vendedor') ?></td><td><?= e($registro['admin_nombres'] . ' ' . $registro['admin_apellidos']) ?></td><td class="wrap"><?= e($registro['motivo']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
<?php endif; ?>

<section class="account-section admin-shortcuts">
    <h2>Tu cuenta también puede comprar y vender</h2>
    <div class="auth-actions"><a class="secondary-button" href="index.php#catalogo">Ir al catálogo</a><a class="secondary-button" href="checkout.php">Carrito y compra</a><a class="secondary-button" href="vendedor.php">Mi panel de vendedor</a></div>
</section>
<div class="auth-actions"><a class="secondary-button" href="perfil.php">Mi perfil</a><?php formularioCerrarSesion(); ?></div>
<?php cerrarPaginaAuth(); ?>
