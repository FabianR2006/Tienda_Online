<?php
// Consultas del catálogo. Convierte las filas de la base de datos al formato
// que ya usan assets/app.js y favorites.js (id, name, category, price, ...),
// así el frontend no necesita cambios.
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/imagenes.php';

// El filtro de la tienda usa "Licencias"; en la base la categoría se llama "Licencias digitales".
const ALIAS_CATEGORIAS = ['Licencias digitales' => 'Licencias'];
const NOMBRES_TIPO = ['periferico' => 'Periférico', 'licencia_digital' => 'Licencia digital'];
const TONOS_TARJETA = ['violet', 'blue', 'pink', 'orange', 'green', 'cyan'];
// Un producto activo con esta cantidad o menos (y más de 0) se considera con "pocas existencias".
const UMBRAL_POCAS_EXISTENCIAS = 5;

// true si quedan pocas unidades: más de 0 pero no más del umbral.
function pocasExistencias(int $cantidad): bool
{
    return $cantidad > 0 && $cantidad <= UMBRAL_POCAS_EXISTENCIAS;
}

function obtenerProductos(PDO $pdo): array
{
    $sql = "SELECT p.*, c.nombre AS categoria_nombre,
                   (SELECT ROUND(AVG(o.calificacion),1) FROM opiniones_producto o WHERE o.producto_id=p.id) AS rating_real,
                   (SELECT COUNT(*) FROM opiniones_producto o WHERE o.producto_id=p.id) AS rating_count
            FROM productos p
            INNER JOIN categorias c ON c.id = p.categoria_id
            WHERE p.estado IN ('activo', 'agotado')
              AND (p.vendedor_id IS NULL OR EXISTS (
                  SELECT 1 FROM usuarios u
                  WHERE u.id = p.vendedor_id AND u.activo = 1 AND u.rol IN ('vendedor', 'admin')
              ))
            ORDER BY p.id";

    $productos = [];
    foreach ($pdo->query($sql) as $posicion => $fila) {
        $esDigital = $fila['tipo_producto'] === 'licencia_digital';
        $cantidad  = (int) $fila['cantidad_disponible'];
        $agotado   = $fila['estado'] === 'agotado' || $cantidad === 0;
        $pocas     = !$agotado && pocasExistencias($cantidad);
        $precio    = (int) round((float) $fila['precio']);
        $original  = (int) round((float) $fila['precio_original']);
        $descuento = round((float) $fila['porcentaje_descuento'], 2);

        if ($agotado) {
            $disponibilidad = 'Agotado';
        } elseif ($pocas) {
            $unidades = $esDigital ? 'licencias' : 'unidades';
            $disponibilidad = $cantidad === 1
                ? '¡Última ' . ($esDigital ? 'licencia' : 'unidad') . ' disponible!'
                : '¡Quedan solo ' . $cantidad . ' ' . $unidades . '!';
        } elseif ($esDigital) {
            $disponibilidad = 'Entrega digital inmediata en tu cuenta';
        } else {
            $disponibilidad = 'Disponible';
        }

        // icono, tono, etiqueta y calificacion vienen de database/02_catalogo_presentacion.sql.
        // Si un producto nuevo no los tiene, se usan valores por defecto.
        $productos[] = [
            'id'           => (int) $fila['id'],
            'name'         => $fila['nombre'],
            'category'     => ALIAS_CATEGORIAS[$fila['categoria_nombre']] ?? $fila['categoria_nombre'],
            'licenseCategory' => $fila['categoria_licencia'] ?? null,
            'type'         => NOMBRES_TIPO[$fila['tipo_producto']] ?? 'Periférico',
            'price'        => $precio,
            'old'          => $original > $precio ? $original : 0,
            'discount'     => $descuento,
            'rating'       => $fila['rating_real'] !== null ? number_format((float) $fila['rating_real'], 1, '.', '') : '—',
            'ratingCount'  => (int) $fila['rating_count'],
            'icon'         => $fila['icono'] ?? '📦',
            'tone'         => $fila['tono'] ?? TONOS_TARJETA[$posicion % count(TONOS_TARJETA)],
            'tag'          => $fila['etiqueta'] ?? ($descuento > 0 ? 'Oferta' : ($esDigital ? 'Digital' : 'Nuevo')),
            'description'  => $fila['descripcion'],
            'availability' => $disponibilidad,
            'stock'        => $cantidad,
            'lowStock'     => $pocas,
            'image'        => rutaImagenProductoSegura($fila['ruta_imagen'] ?? null),
        ];
    }
    return $productos;
}
