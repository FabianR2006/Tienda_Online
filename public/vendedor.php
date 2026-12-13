<?php
// Panel de vendedor: solo para cuentas con rol "vendedor".
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/checkout.php';
require_once __DIR__ . '/../includes/imagenes.php';

$usuario = exigirRol('vendedor');

const ESTADOS_PRODUCTO = ['borrador' => 'Borrador', 'activo' => 'Activo', 'agotado' => 'Agotado', 'inactivo' => 'Inactivo'];

$todosProductos = [];
$productos = [];
$errorDatos = false;
$categorias = [];
$errorCategorias = false;
$buscarRaw = $_GET['buscar'] ?? '';
$buscarProducto = is_string($buscarRaw) ? trim($buscarRaw) : '';
$buscarProducto = mb_substr($buscarProducto, 0, 100, 'UTF-8');
$estadoRaw = $_GET['estado'] ?? '';
$estadoFiltro = is_string($estadoRaw) ? $estadoRaw : '';
if (!array_key_exists($estadoFiltro, ESTADOS_PRODUCTO)) {
    $estadoFiltro = '';
}
try {
    // Solo se listan los productos de ESTE vendedor.
    $consulta = conectar()->prepare(
        'SELECT p.id, p.nombre, p.precio, p.precio_original, p.porcentaje_descuento,
                p.cantidad_disponible, p.estado, p.tipo_producto,
                p.ruta_imagen, c.nombre AS categoria
         FROM productos p
         INNER JOIN categorias c ON c.id = p.categoria_id
         WHERE p.vendedor_id = :id ORDER BY p.creado_en DESC'
    );
    $consulta->execute([':id' => $usuario['id']]);
    $todosProductos = $consulta->fetchAll();
    $productos = array_values(array_filter($todosProductos, static function (array $producto) use ($buscarProducto, $estadoFiltro): bool {
        if ($estadoFiltro !== '' && $producto['estado'] !== $estadoFiltro) {
            return false;
        }
        if ($buscarProducto !== '' && mb_stripos($producto['nombre'] . ' ' . $producto['categoria'], $buscarProducto, 0, 'UTF-8') === false) {
            return false;
        }
        return true;
    }));
} catch (PDOException $ex) {
    error_log('PixelLoot vendedor: ' . $ex->getMessage());
    $errorDatos = true;
}

try {
    $categorias = conectar()->query('SELECT id, nombre FROM categorias ORDER BY nombre')->fetchAll();
} catch (PDOException $ex) {
    error_log('PixelLoot vendedor categorías: ' . $ex->getMessage());
    $errorCategorias = true;
}

// Pedidos pagados que incluyen productos de ESTE vendedor y aún no se entregan.
// Al marcarlos como entregados (o canjeados, si son solo licencias) se acreditan los puntos al cliente.
$pedidosPendientes = [];
$errorPedidos = false;
try {
    $consulta = conectar()->prepare(
        "SELECT p.id, p.estado_pedido, p.total, p.creado_en,
                MAX(d.tipo_producto_copia = 'periferico') AS hay_fisicos
         FROM pedidos p
         INNER JOIN detalle_pedido d ON d.pedido_id = p.id
         WHERE d.vendedor_id = :id
           AND p.estado_pago = 'aprobado'
           AND p.estado_pedido IN ('pagado', 'preparando', 'enviado')
         GROUP BY p.id, p.estado_pedido, p.total, p.creado_en
         ORDER BY p.creado_en ASC"
    );
    $consulta->execute([':id' => $usuario['id']]);
    $pedidosPendientes = $consulta->fetchAll();
} catch (PDOException $ex) {
    error_log('PixelLoot vendedor pedidos: ' . $ex->getMessage());
    $errorPedidos = true;
}

abrirPaginaAuth('Panel de vendedor', true);
?>
    <div class="eyebrow">ZONA DE VENDEDORES</div>
    <h1>Panel de <span>vendedor</span></h1>
    <p class="auth-lead">Hola, <b><?= e($usuario['nombres']) ?></b>. Aquí verás los productos que publiques en la tienda.</p>
    <?php mostrarFlash(tomarFlash()); ?>

    <section class="seller-summary" aria-label="Resumen de actividad">
        <article class="seller-summary-card">
            <span class="seller-summary-icon" aria-hidden="true">▦</span>
            <div><span class="seller-summary-label">Mis productos</span><strong><?= $errorDatos ? '—' : count($todosProductos) ?></strong></div>
        </article>
        <article class="seller-summary-card">
            <span class="seller-summary-icon" aria-hidden="true">↗</span>
            <div><span class="seller-summary-label">Publicados</span><strong><?= $errorDatos ? '—' : count(array_filter($todosProductos, static fn (array $p): bool => $p['estado'] === 'activo')) ?></strong></div>
        </article>
        <article class="seller-summary-card">
            <span class="seller-summary-icon" aria-hidden="true">◌</span>
            <div><span class="seller-summary-label">Agotados</span><strong><?= $errorDatos ? '—' : count(array_filter($todosProductos, static fn (array $p): bool => $p['estado'] === 'agotado')) ?></strong></div>
        </article>
        <article class="seller-summary-card">
            <span class="seller-summary-icon" aria-hidden="true">◷</span>
            <div><span class="seller-summary-label">Pedidos pendientes</span><strong><?= $errorPedidos ? '—' : count($pedidosPendientes) ?></strong></div>
        </article>
    </section>

    <section class="account-section seller-publish-section" id="publicar-producto">
        <div class="seller-section-heading">
            <div><h2>Publicar producto</h2><p class="field-hint">Completa la información para preparar una publicación.</p></div>
            <span class="seller-draft-badge">Formulario inicial</span>
        </div>
        <?php if ($errorCategorias): ?>
            <div class="auth-alert" role="alert">No pudimos cargar las categorías. Inténtalo de nuevo más tarde.</div>
        <?php elseif (!$categorias): ?>
            <div class="empty-state">Aún no hay categorías disponibles para clasificar productos.</div>
        <?php else: ?>
            <form class="seller-product-form" method="post" action="producto_guardar.php" enctype="multipart/form-data" aria-describedby="seller-form-note">
                <?= campoCsrf() ?>
                <div class="field-row">
                    <div class="field">
                        <label for="producto_nombre">Nombre del producto</label>
                        <input id="producto_nombre" name="nombre" type="text" maxlength="180" placeholder="Ej. Teclado mecánico RGB" required>
                    </div>
                    <div class="field">
                        <label for="producto_categoria">Categoría</label>
                        <select id="producto_categoria" name="categoria_id" required>
                            <option value="">Selecciona una categoría</option>
                            <?php foreach ($categorias as $categoria): ?>
                                <option value="<?= (int) $categoria['id'] ?>"><?= e($categoria['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label for="producto_descripcion">Descripción</label>
                    <textarea id="producto_descripcion" name="descripcion" rows="4" placeholder="Describe las características principales del producto." required></textarea>
                </div>
                <div class="field-row">
                    <div class="field">
                        <label for="producto_tipo">Tipo de producto</label>
                        <select id="producto_tipo" name="tipo_producto" required>
                            <option value="periferico">Periférico</option>
                            <option value="licencia_digital">Licencia digital</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="producto_precio">Precio base (COP)</label>
                        <input id="producto_precio" name="precio" type="number" min="1" step="1" placeholder="0" required>
                    </div>
                </div>
                <div class="field-row">
                    <div class="field">
                        <label for="producto_existencias">Existencias</label>
                        <input id="producto_existencias" name="cantidad_disponible" type="number" min="0" step="1" placeholder="0" required>
                    </div>
                    <div class="field">
                        <label for="producto_descuento">Descuento (%)</label>
                        <input id="producto_descuento" name="porcentaje_descuento" type="number" min="0" max="50" step="0.01" value="0" required>
                        <p class="field-hint">Máximo 50 %. El precio final se calcula al guardar.</p>
                    </div>
                </div>
                <div class="field-row">
                    <div class="field">
                        <label for="producto_imagen">Subir imagen <span class="optional">(opcional)</span></label>
                        <input id="producto_imagen" name="imagen" type="file" accept="image/jpeg,image/png,image/webp">
                        <p class="field-hint">JPG, PNG o WEBP · máximo 5 MB.</p>
                    </div>
                </div>
                <div class="field">
                    <label for="producto_url_imagen">O pegar URL de imagen <span class="optional">(opcional)</span></label>
                    <input id="producto_url_imagen" name="url_imagen" type="url" maxlength="500" placeholder="https://...">
                </div>
                <p class="field-hint" id="seller-form-note">El producto aparecerá en tu catálogo después de guardarse.</p>
                <button type="submit" class="primary-button auth-submit">Publicar producto <span>→</span></button>
            </form>
        <?php endif; ?>
    </section>

    <section class="account-section">
        <div class="seller-section-heading" id="mis-productos">
            <div><h2>Mis productos</h2><p class="field-hint">Consulta y filtra las publicaciones de tu tienda.</p></div>
        </div>
        <?php if ($errorDatos): ?>
            <div class="auth-alert" role="alert">No pudimos cargar tus productos en este momento.</div>
        <?php else: ?>
            <form class="seller-product-filters" method="get" action="vendedor.php#mis-productos">
                <label class="field seller-search-field" for="buscar_producto">Buscar
                    <input id="buscar_producto" name="buscar" type="search" maxlength="100" value="<?= e($buscarProducto) ?>" placeholder="Nombre o categoría">
                </label>
                <label class="field seller-state-field" for="filtro_estado">Estado
                    <select id="filtro_estado" name="estado">
                        <option value="">Todos</option>
                        <?php foreach (ESTADOS_PRODUCTO as $codigoEstado => $nombreEstado): ?>
                            <option value="<?= e($codigoEstado) ?>"<?= $estadoFiltro === $codigoEstado ? ' selected' : '' ?>><?= e($nombreEstado) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="secondary-button">Filtrar</button>
                <?php if ($buscarProducto !== '' || $estadoFiltro !== ''): ?><a class="seller-clear-filter" href="vendedor.php#mis-productos">Limpiar</a><?php endif; ?>
            </form>
        <?php if (!$productos && !$todosProductos): ?>
            <div class="empty-state">Aún no tienes productos registrados. Usa el formulario de arriba para preparar tu primera publicación.</div>
        <?php elseif (!$productos): ?>
            <div class="empty-state">No hay productos que coincidan con esos filtros. Prueba otra búsqueda o limpia los filtros.</div>
        <?php else: ?>
            <div class="account-table-wrap">
                <table class="account-table">
                    <thead><tr><th>Producto</th><th>Categoría</th><th>Tipo</th><th>Precio</th><th>Existencias</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($productos as $p): ?>
                        <tr>
                            <td><span class="seller-product-name"><?php $imagenProducto = rutaImagenProductoSegura($p['ruta_imagen'] ?? null); ?><?php if ($imagenProducto): ?><img src="<?= e($imagenProducto) ?>" alt="" loading="lazy"><?php endif; ?><span><?= e($p['nombre']) ?></span></span></td>
                            <td><?= e($p['categoria']) ?></td>
                            <td><?= $p['tipo_producto'] === 'licencia_digital' ? 'Licencia digital' : 'Periférico' ?></td>
                            <td>
                                <?php if ((float) $p['porcentaje_descuento'] > 0): ?>
                                    <span class="seller-price"><del>$<?= e(number_format((float) $p['precio_original'], 0, ',', '.')) ?></del><strong>$<?= e(number_format((float) $p['precio'], 0, ',', '.')) ?></strong><small>-<?= e(number_format((float) $p['porcentaje_descuento'], 2, ',', '.')) ?> %</small></span>
                                <?php else: ?>
                                    $<?= e(number_format((float) $p['precio'], 0, ',', '.')) ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form class="seller-stock-form" method="post" action="producto_inventario.php">
                                    <?= campoCsrf() ?>
                                    <input type="hidden" name="producto_id" value="<?= (int) $p['id'] ?>">
                                    <input id="existencias-<?= (int) $p['id'] ?>" name="cantidad_disponible" type="number" min="0" step="1" value="<?= (int) $p['cantidad_disponible'] ?>" aria-label="Existencias de <?= e($p['nombre']) ?>" required>
                                    <button type="submit" class="table-action">Actualizar</button>
                                </form>
                            </td>
                            <td><span class="seller-product-status seller-product-status--<?= e($p['estado']) ?>"><?= e(ESTADOS_PRODUCTO[$p['estado']] ?? $p['estado']) ?></span></td>
                            <td>
                                <div class="seller-row-actions">
                                    <a class="seller-product-edit" href="producto_editar.php?id=<?= (int) $p['id'] ?>">Editar</a>
                                    <form method="post" action="producto_estado.php">
                                        <?= campoCsrf() ?>
                                        <input type="hidden" name="producto_id" value="<?= (int) $p['id'] ?>">
                                        <?php $activar = in_array($p['estado'], ['inactivo', 'borrador'], true); ?>
                                        <input type="hidden" name="accion" value="<?= $activar ? 'activar' : 'pausar' ?>">
                                        <button type="submit" class="table-action<?= $activar ? ' table-action--activate' : '' ?>"><?= $activar ? 'Activar' : 'Pausar' ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="account-section">
        <h2>Pedidos por entregar</h2>
        <?php if ($errorPedidos): ?>
            <div class="auth-alert" role="alert">No pudimos cargar tus pedidos en este momento.</div>
        <?php elseif (!$pedidosPendientes): ?>
            <div class="empty-state">No tienes pedidos pendientes de entrega.</div>
        <?php else: ?>
            <div class="account-table-wrap">
                <table class="account-table">
                    <thead><tr><th>Pedido</th><th>Fecha</th><th>Estado</th><th>Total</th><th>Acción</th></tr></thead>
                    <tbody>
                    <?php foreach ($pedidosPendientes as $p): ?>
                        <tr>
                            <td>#<?= (int) $p['id'] ?></td>
                            <td><?= e(date('d/m/Y', strtotime($p['creado_en']))) ?></td>
                            <td><?= e(ESTADOS_PEDIDO[$p['estado_pedido']] ?? $p['estado_pedido']) ?></td>
                            <td>$<?= e(number_format((float) $p['total'], 0, ',', '.')) ?></td>
                            <td>
                                <form method="post" action="entrega.php">
                                    <?= campoCsrf() ?>
                                    <input type="hidden" name="pedido_id" value="<?= (int) $p['id'] ?>">
                                    <button type="submit" class="table-action"><?= (int) $p['hay_fisicos'] === 1 ? 'Marcar como entregado' : 'Marcar como canjeado' ?></button>
                                </form>
                            </td>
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
