<?php
// Registra un producto nuevo y lo asocia exclusivamente al vendedor autenticado.
require_once __DIR__ . '/../includes/acceso.php';
require_once __DIR__ . '/../includes/validaciones.php';
require_once __DIR__ . '/../includes/imagenes.php';

$volver = 'Location: vendedor.php';
$usuario = exigirRol('vendedor', 'admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: vendedor.php');
    exit;
}

if (!validarCsrf()) {
    flash('aviso', 'El formulario expiró. Recarga el panel e inténtalo de nuevo.');
    header($volver);
    exit;
}

$nombre = trim(campoPost('nombre'));
$categoriaId = filter_var(campoPost('categoria_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$descripcion = trim(campoPost('descripcion'));
$tipo = campoPost('tipo_producto');
$categoriaLicencia = campoPost('categoria_licencia');
$precioTexto = trim(campoPost('precio'));
$descuentoTexto = trim(campoPost('porcentaje_descuento'));
$existencias = filter_var(campoPost('cantidad_disponible'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 4294967295]]);
$urlImagen = trim(campoPost('url_imagen'));
$archivoImagen = isset($_FILES['imagen']) && is_array($_FILES['imagen']) ? $_FILES['imagen'] : null;
$errores = [];

if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 180) {
    $errores[] = 'El nombre es obligatorio y debe tener máximo 180 caracteres.';
}
if ($categoriaId === false) {
    $errores[] = 'Selecciona una categoría válida.';
}
if ($descripcion === '' || mb_strlen($descripcion, 'UTF-8') > 10000) {
    $errores[] = 'La descripción es obligatoria y debe tener máximo 10.000 caracteres.';
}
if (!in_array($tipo, ['periferico', 'licencia_digital'], true)) {
    $errores[] = 'Selecciona un tipo de producto válido.';
}
if ($tipo === 'licencia_digital' && !in_array($categoriaLicencia, ['juegos', 'aplicaciones', 'ia', 'ofimatica'], true)) {
    $errores[] = 'Selecciona una categoría válida para la licencia.';
}
if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $precioTexto) || (float) $precioTexto <= 0) {
    $errores[] = 'Escribe un precio mayor que cero, con máximo dos decimales.';
}
if (!preg_match('/^\d{1,2}(?:\.\d{1,2})?$/D', $descuentoTexto) || (float) $descuentoTexto < 0 || (float) $descuentoTexto > 50) {
    $errores[] = 'El descuento debe estar entre 0 % y 50 %.';
}
if ($existencias === false) {
    $errores[] = 'Las existencias deben ser un número entero igual o mayor que cero.';
}
if ($urlImagen !== '' && (mb_strlen($urlImagen, 'UTF-8') > 500 || filter_var($urlImagen, FILTER_VALIDATE_URL) === false || !in_array(strtolower((string) parse_url($urlImagen, PHP_URL_SCHEME)), ['http', 'https'], true))) {
    $errores[] = 'La imagen debe tener una URL válida que empiece por http:// o https://.';
}
if ($urlImagen !== '' && $archivoImagen !== null && (int) ($archivoImagen['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $errores[] = 'Sube una imagen o pega una URL, no ambas opciones a la vez.';
}
$errorSubida = validarSubidaImagenProducto($archivoImagen);
if ($errorSubida !== null) {
    $errores[] = $errorSubida;
}

if ($errores) {
    flash('aviso', implode(' ', $errores));
    header($volver);
    exit;
}

$imagenGuardada = null;
try {
    $pdo = conectar();
    $categoria = $pdo->prepare('SELECT id FROM categorias WHERE id = :id LIMIT 1');
    $categoria->execute([':id' => $categoriaId]);
    if (!$categoria->fetchColumn()) {
        flash('aviso', 'La categoría seleccionada ya no está disponible.');
        header($volver);
        exit;
    }

    $nombreSlug = mb_strtolower($nombre, 'UTF-8');
    $transliterado = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nombreSlug) : false;
    if ($transliterado !== false) {
        $nombreSlug = strtolower($transliterado);
    }
    $slugBase = trim((string) preg_replace('/[^a-z0-9]+/', '-', $nombreSlug), '-');
    $slug = substr($slugBase !== '' ? $slugBase : 'producto', 0, 180) . '-' . bin2hex(random_bytes(4));
    $estado = (int) $existencias > 0 ? 'activo' : 'agotado';
    $precioOriginal = (float) $precioTexto;
    $descuento = (float) $descuentoTexto;
    $precio = number_format(round($precioOriginal * (1 - $descuento / 100), 2), 2, '.', '');
    $imagen = $archivoImagen !== null && (int) ($archivoImagen['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
        ? ($imagenGuardada = guardarSubidaImagenProducto($archivoImagen))
        : ($urlImagen !== '' ? $urlImagen : null);

    $insertar = $pdo->prepare(
        'INSERT INTO productos (vendedor_id, categoria_id, nombre, slug, descripcion, tipo_producto, categoria_licencia,
                                precio, precio_original, porcentaje_descuento, cantidad_disponible, ruta_imagen, estado)
         VALUES (:vendedor, :categoria, :nombre, :slug, :descripcion, :tipo, :categoria_licencia,
                 :precio, :precio_original, :descuento, :existencias, :imagen, :estado)'
    );
    $insertar->execute([
        ':vendedor' => $usuario['id'],
        ':categoria' => $categoriaId,
        ':nombre' => $nombre,
        ':slug' => $slug,
        ':descripcion' => $descripcion,
        ':tipo' => $tipo,
        ':categoria_licencia' => $tipo === 'licencia_digital' ? $categoriaLicencia : null,
        ':precio' => $precio,
        ':precio_original' => number_format($precioOriginal, 2, '.', ''),
        ':descuento' => number_format($descuento, 2, '.', ''),
        ':existencias' => $existencias,
        ':imagen' => $imagen !== '' ? $imagen : null,
        ':estado' => $estado,
    ]);

    flash('ok', 'El producto se registró y quedó asociado a tu tienda.');
} catch (PDOException $ex) {
    eliminarSubidaImagenProducto($imagenGuardada);
    error_log('PixelLoot guardar producto: ' . $ex->getMessage());
    flash('aviso', 'No pudimos guardar el producto. Revisa la información e inténtalo de nuevo.');
} catch (Throwable $ex) {
    eliminarSubidaImagenProducto($imagenGuardada);
    error_log('PixelLoot guardar producto: ' . $ex->getMessage());
    flash('aviso', $ex->getMessage());
}

header($volver);
exit;
