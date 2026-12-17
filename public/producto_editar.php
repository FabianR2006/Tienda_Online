<?php
// Edita únicamente productos que pertenecen al vendedor autenticado.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/imagenes.php';

$usuario = exigirRol('vendedor', 'admin');
$idRaw = $_SERVER['REQUEST_METHOD'] === 'POST' ? campoPost('producto_id') : ($_GET['id'] ?? '');
$productoId = filter_var($idRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($productoId === false) {
    http_response_code(404);
    flash('aviso', 'No encontramos ese producto en tu tienda.');
    header('Location: vendedor.php');
    exit;
}

$pdo = conectar();
$consulta = $pdo->prepare(
    "SELECT p.id, p.categoria_id, p.nombre, p.descripcion, p.tipo_producto, p.categoria_licencia, p.precio,
            p.precio_original, p.porcentaje_descuento, p.ruta_imagen, p.estado
     FROM productos p WHERE p.id = :producto AND p.vendedor_id = :vendedor AND p.estado <> 'eliminado' LIMIT 1"
);
$consulta->execute([':producto' => $productoId, ':vendedor' => $usuario['id']]);
$producto = $consulta->fetch();
if (!$producto) {
    http_response_code(404);
    abrirPaginaAuth('Producto no encontrado');
    ?>
    <div class="eyebrow">MI TIENDA</div>
    <h1>Producto no <span>encontrado</span></h1>
    <p class="auth-lead">No encontramos ese producto entre las publicaciones de tu cuenta.</p>
    <div class="auth-actions"><a class="primary-button" href="vendedor.php#mis-productos">Volver a mis productos</a></div>
    <?php
    cerrarPaginaAuth();
    exit;
}

$categorias = $pdo->query('SELECT id, nombre FROM categorias ORDER BY nombre')->fetchAll();
$datos = [
    'nombre' => $producto['nombre'],
    'categoria_id' => (string) $producto['categoria_id'],
    'descripcion' => $producto['descripcion'],
    'tipo_producto' => $producto['tipo_producto'],
    'categoria_licencia' => $producto['categoria_licencia'] ?? 'aplicaciones',
    'precio_original' => number_format((float) $producto['precio_original'], 2, '.', ''),
    'porcentaje_descuento' => number_format((float) $producto['porcentaje_descuento'], 2, '.', ''),
    'url_imagen' => isset($producto['ruta_imagen']) && filter_var($producto['ruta_imagen'], FILTER_VALIDATE_URL) ? $producto['ruta_imagen'] : '',
];
$imagenActual = rutaImagenProductoSegura($producto['ruta_imagen'] ?? null);
$errores = [];
$errGeneral = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($datos as $campo => $_valor) {
        $datos[$campo] = trim(campoPost($campo));
    }
    $archivoImagen = isset($_FILES['imagen']) && is_array($_FILES['imagen']) ? $_FILES['imagen'] : null;
    $categoriaId = filter_var($datos['categoria_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $precioTexto = $datos['precio_original'];
    $descuentoTexto = $datos['porcentaje_descuento'];

    if (!validarCsrf()) {
        $errGeneral = 'El formulario expiró. Revisa los datos e inténtalo de nuevo.';
    }
    if ($datos['nombre'] === '' || mb_strlen($datos['nombre'], 'UTF-8') > 180) {
        $errores['nombre'] = 'El nombre es obligatorio y debe tener máximo 180 caracteres.';
    }
    if ($categoriaId === false) {
        $errores['categoria_id'] = 'Selecciona una categoría válida.';
    }
    if ($datos['descripcion'] === '' || mb_strlen($datos['descripcion'], 'UTF-8') > 10000) {
        $errores['descripcion'] = 'La descripción es obligatoria y debe tener máximo 10.000 caracteres.';
    }
    if (!in_array($datos['tipo_producto'], ['periferico', 'licencia_digital'], true)) {
        $errores['tipo_producto'] = 'Selecciona un tipo de producto válido.';
    }
    if ($datos['tipo_producto'] === 'licencia_digital' && !in_array($datos['categoria_licencia'], ['juegos', 'aplicaciones', 'ia', 'ofimatica'], true)) {
        $errores['categoria_licencia'] = 'Selecciona el tipo de licencia.';
    }
    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $precioTexto) || (float) $precioTexto <= 0) {
        $errores['precio_original'] = 'Escribe un precio mayor que cero, con máximo dos decimales.';
    }
    if (!preg_match('/^\d{1,2}(?:\.\d{1,2})?$/D', $descuentoTexto) || (float) $descuentoTexto < 0 || (float) $descuentoTexto > 50) {
        $errores['porcentaje_descuento'] = 'El descuento debe estar entre 0 % y 50 %.';
    }
    $imagen = $datos['url_imagen'];
    if ($imagen !== '' && (mb_strlen($imagen, 'UTF-8') > 500 || filter_var($imagen, FILTER_VALIDATE_URL) === false || !in_array(strtolower((string) parse_url($imagen, PHP_URL_SCHEME)), ['http', 'https'], true))) {
        $errores['url_imagen'] = 'La imagen debe tener una URL válida que empiece por http:// o https://.';
    }
    if ($imagen !== '' && $archivoImagen !== null && (int) ($archivoImagen['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $errores['url_imagen'] = 'Sube una imagen o pega una URL, no ambas opciones a la vez.';
    }
    $errorSubida = validarSubidaImagenProducto($archivoImagen);
    if ($errorSubida !== null) {
        $errores['imagen'] = $errorSubida;
    }

    if (!$errGeneral && !$errores) {
        $imagenGuardada = null;
        try {
            $pdo->beginTransaction();
            $bloquear = $pdo->prepare("SELECT id FROM productos WHERE id = :producto AND vendedor_id = :vendedor AND estado <> 'eliminado' FOR UPDATE");
            $bloquear->execute([':producto' => $productoId, ':vendedor' => $usuario['id']]);
            if ($bloquear->fetchColumn() === false) {
                throw new RuntimeException('El producto ya no está disponible en tu tienda.');
            }

            $categoria = $pdo->prepare('SELECT id FROM categorias WHERE id = :id LIMIT 1');
            $categoria->execute([':id' => $categoriaId]);
            if (!$categoria->fetchColumn()) {
                $errores['categoria_id'] = 'La categoría seleccionada ya no está disponible.';
                $pdo->rollBack();
            } else {
                $base = (float) $precioTexto;
                $descuento = (float) $descuentoTexto;
                $precioVenta = round($base * (1 - ($descuento / 100)), 2);
                $nombreSlug = mb_strtolower($datos['nombre'], 'UTF-8');
                $transliterado = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nombreSlug) : false;
                if ($transliterado !== false) {
                    $nombreSlug = strtolower($transliterado);
                }
                $slugBase = trim((string) preg_replace('/[^a-z0-9]+/', '-', $nombreSlug), '-');
                $slug = substr($slugBase !== '' ? $slugBase : 'producto', 0, 180) . '-' . bin2hex(random_bytes(4));
                $rutaImagen = $imagen !== ''
                    ? $imagen
                    : ($archivoImagen !== null && (int) ($archivoImagen['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
                        ? ($imagenGuardada = guardarSubidaImagenProducto($archivoImagen))
                        : $imagenActual);
                $actualizar = $pdo->prepare(
                    'UPDATE productos
                     SET categoria_id = :categoria, nombre = :nombre, slug = :slug, descripcion = :descripcion,
                         tipo_producto = :tipo, categoria_licencia = :categoria_licencia, precio = :precio, precio_original = :original,
                         porcentaje_descuento = :descuento, ruta_imagen = :imagen
                     WHERE id = :producto AND vendedor_id = :vendedor'
                );
                $actualizar->execute([
                    ':categoria' => $categoriaId,
                    ':nombre' => $datos['nombre'],
                    ':slug' => $slug,
                    ':descripcion' => $datos['descripcion'],
                    ':tipo' => $datos['tipo_producto'],
                    ':categoria_licencia' => $datos['tipo_producto'] === 'licencia_digital' ? $datos['categoria_licencia'] : null,
                    ':precio' => number_format($precioVenta, 2, '.', ''),
                    ':original' => number_format($base, 2, '.', ''),
                    ':descuento' => number_format($descuento, 2, '.', ''),
                    ':imagen' => $rutaImagen,
                    ':producto' => $productoId,
                    ':vendedor' => $usuario['id'],
                ]);
                $pdo->commit();
                flash('ok', 'El producto se actualizó correctamente.');
                header('Location: vendedor.php#mis-productos');
                exit;
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            eliminarSubidaImagenProducto($imagenGuardada);
            error_log('PixelLoot editar producto: ' . $ex->getMessage());
            $errGeneral = 'No pudimos guardar los cambios. Revisa la información e inténtalo de nuevo.';
        }
    }
}

abrirPaginaAuth('Editar producto', true, ['assets/license-category.js']);
?>
    <div class="eyebrow">MI TIENDA</div>
    <h1>Editar <span>producto</span></h1>
    <p class="auth-lead">Actualiza la información de <b><?= e($producto['nombre']) ?></b>.</p>
    <?php if ($errGeneral): ?><div class="auth-alert" role="alert"><?= e($errGeneral) ?></div><?php endif; ?>
    <form class="seller-product-form" method="post" action="producto_editar.php?id=<?= (int) $productoId ?>" enctype="multipart/form-data" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="producto_id" value="<?= (int) $productoId ?>">
        <div class="field-row">
            <div class="field">
                <label for="nombre">Nombre del producto</label>
                <input id="nombre" name="nombre" type="text" maxlength="180" required value="<?= e($datos['nombre']) ?>"<?= atributosError($errores, 'nombre') ?>>
                <?= errorCampo($errores, 'nombre') ?>
            </div>
            <div class="field">
                <label for="categoria_id">Categoría</label>
                <select id="categoria_id" name="categoria_id" required<?= atributosError($errores, 'categoria_id') ?>>
                    <option value="">Selecciona una categoría</option>
                    <?php foreach ($categorias as $categoria): ?>
                        <option value="<?= (int) $categoria['id'] ?>"<?= $datos['categoria_id'] === (string) $categoria['id'] ? ' selected' : '' ?>><?= e($categoria['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= errorCampo($errores, 'categoria_id') ?>
            </div>
        </div>
        <div class="field license-category-field" data-license-category-wrap hidden>
            <label for="categoria_licencia">Tipo de licencia</label>
            <select id="categoria_licencia" name="categoria_licencia" data-license-category-select>
                <option value="juegos"<?= $datos['categoria_licencia'] === 'juegos' ? ' selected' : '' ?>>Licencias de juegos</option>
                <option value="aplicaciones"<?= $datos['categoria_licencia'] === 'aplicaciones' ? ' selected' : '' ?>>Licencias de aplicaciones</option>
                <option value="ia"<?= $datos['categoria_licencia'] === 'ia' ? ' selected' : '' ?>>Licencias de inteligencia artificial</option>
                <option value="ofimatica"<?= $datos['categoria_licencia'] === 'ofimatica' ? ' selected' : '' ?>>Licencias de ofimática</option>
            </select>
            <?= errorCampo($errores, 'categoria_licencia') ?>
        </div>
        <div class="field">
            <label for="descripcion">Descripción</label>
            <textarea id="descripcion" name="descripcion" rows="4" required<?= atributosError($errores, 'descripcion') ?>><?= e($datos['descripcion']) ?></textarea>
            <?= errorCampo($errores, 'descripcion') ?>
        </div>
        <div class="field-row">
            <div class="field">
                <label for="tipo_producto">Tipo</label>
                <select id="tipo_producto" name="tipo_producto" required<?= atributosError($errores, 'tipo_producto') ?>>
                    <option value="periferico"<?= $datos['tipo_producto'] === 'periferico' ? ' selected' : '' ?>>Periférico</option>
                    <option value="licencia_digital"<?= $datos['tipo_producto'] === 'licencia_digital' ? ' selected' : '' ?>>Licencia digital</option>
                </select>
                <?= errorCampo($errores, 'tipo_producto') ?>
            </div>
            <div class="field">
                <label for="precio_original">Precio base (COP)</label>
                <input id="precio_original" name="precio_original" type="number" min="1" step="1" required value="<?= e($datos['precio_original']) ?>"<?= atributosError($errores, 'precio_original') ?>>
                <?= errorCampo($errores, 'precio_original') ?>
            </div>
        </div>
        <div class="field">
            <label for="porcentaje_descuento">Descuento (%)</label>
            <input id="porcentaje_descuento" name="porcentaje_descuento" type="number" min="0" max="50" step="0.01" required value="<?= e($datos['porcentaje_descuento']) ?>"<?= atributosError($errores, 'porcentaje_descuento') ?>>
            <?= errorCampo($errores, 'porcentaje_descuento') ?>
            <p class="field-hint">Máximo 50 %. El precio final se recalcula al guardar.</p>
        </div>
        <?php if ($imagenActual): ?><div class="field"><label>Imagen actual</label><img class="seller-current-image" src="<?= e($imagenActual) ?>" alt="Imagen actual de <?= e($producto['nombre']) ?>"></div><?php endif; ?>
        <div class="field">
            <label for="imagen">Subir imagen <span class="optional">(opcional)</span></label>
            <input id="imagen" name="imagen" type="file" accept="image/jpeg,image/png,image/webp"<?= atributosError($errores, 'imagen') ?>>
            <?= errorCampo($errores, 'imagen') ?>
            <p class="field-hint">JPG, PNG o WEBP · máximo 5 MB. Si no subes otra, se conserva la imagen actual.</p>
        </div>
        <div class="field">
            <label for="url_imagen">O pegar URL de imagen <span class="optional">(opcional)</span></label>
            <input id="url_imagen" name="url_imagen" type="url" maxlength="500" value="<?= e($datos['url_imagen']) ?>" placeholder="https://..."<?= atributosError($errores, 'url_imagen') ?>>
            <?= errorCampo($errores, 'url_imagen') ?>
        </div>
        <p class="field-hint">Las existencias y el estado se administrarán en tareas posteriores.</p>
        <div class="auth-actions auth-actions--top">
            <button type="submit" class="primary-button">Guardar cambios <span>→</span></button>
            <a class="secondary-button" href="vendedor.php#mis-productos">Cancelar</a>
        </div>
    </form>
<?php
cerrarPaginaAuth();
