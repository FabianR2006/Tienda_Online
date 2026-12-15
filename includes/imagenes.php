<?php

// Validación y almacenamiento local de imágenes de productos.
const TAMANO_MAX_IMAGEN_PRODUCTO = 5242880; // 5 MB

function validarSubidaImagenProducto(?array $archivo): ?string
{
    if ($archivo === null || !isset($archivo['error']) || (int) $archivo['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ((int) $archivo['error'] !== UPLOAD_ERR_OK) {
        return 'No se pudo recibir la imagen. Intenta seleccionarla de nuevo.';
    }

    $temporal = $archivo['tmp_name'] ?? '';
    if (!is_string($temporal) || !is_uploaded_file($temporal)) {
        return 'El archivo de imagen no es válido.';
    }
    $tamano = filesize($temporal);
    if ($tamano === false || $tamano < 1 || $tamano > TAMANO_MAX_IMAGEN_PRODUCTO) {
        return 'La imagen debe pesar como máximo 5 MB.';
    }

    $mimePermitidos = ['image/jpeg', 'image/png', 'image/webp'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($temporal);
    $datosImagen = @getimagesize($temporal);
    if (!in_array($mime, $mimePermitidos, true) || !$datosImagen || ($datosImagen['mime'] ?? '') !== $mime) {
        return 'Formato no permitido. Usa una imagen JPG, PNG o WEBP.';
    }
    $ancho = (int) ($datosImagen[0] ?? 0);
    $alto = (int) ($datosImagen[1] ?? 0);
    if ($ancho < 1 || $alto < 1 || $ancho > 6000 || $alto > 6000 || $ancho * $alto > 24000000) {
        return 'La imagen debe tener máximo 6.000 px por lado y 24 megapíxeles.';
    }
    return null;
}

function guardarSubidaImagenProducto(array $archivo): string
{
    $error = validarSubidaImagenProducto($archivo);
    if ($error !== null) {
        throw new RuntimeException($error);
    }
    $temporal = (string) $archivo['tmp_name'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($temporal);
    $extensiones = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensiones[$mime])) {
        throw new RuntimeException('Formato de imagen no permitido.');
    }

    $directorio = __DIR__ . '/../public/uploads/productos';
    if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
        throw new RuntimeException('No se pudo preparar la carpeta de imágenes.');
    }
    $nombre = bin2hex(random_bytes(16)) . '.' . $extensiones[$mime];
    if (!move_uploaded_file($temporal, $directorio . '/' . $nombre)) {
        throw new RuntimeException('No se pudo guardar la imagen en el servidor.');
    }
    return 'uploads/productos/' . $nombre;
}

function eliminarSubidaImagenProducto(?string $ruta): void
{
    if (!$ruta || !preg_match('#^uploads/productos/[a-f0-9]{32}\.(?:jpg|png|webp)$#D', $ruta)) {
        return;
    }
    $archivo = __DIR__ . '/../public/' . $ruta;
    if (is_file($archivo)) {
        @unlink($archivo);
    }
}

function rutaImagenProductoSegura(?string $ruta): ?string
{
    if ($ruta === null || $ruta === '' || mb_strlen($ruta, 'UTF-8') > 500) {
        return null;
    }
    if (preg_match('#^uploads/productos/[a-f0-9]{32}\.(?:jpg|png|webp)$#D', $ruta)) {
        return is_file(__DIR__ . '/../public/' . $ruta) ? $ruta : null;
    }
    if (filter_var($ruta, FILTER_VALIDATE_URL) !== false && in_array(strtolower((string) parse_url($ruta, PHP_URL_SCHEME)), ['http', 'https'], true)) {
        return $ruta;
    }
    return null;
}
