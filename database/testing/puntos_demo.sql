-- Puntos de PRUEBA para probar la ruleta sin tener que completar compras y entregas.
-- Uso: cambia el correo, importa este archivo en phpMyAdmin (base pixel_loot) y recarga index.php.
-- Cada ejecución suma 300 puntos (tipo 'ajuste_demo'). Solo para desarrollo; no lo uses en producción.
INSERT INTO movimientos_puntos (usuario_id, pedido_id, tipo_movimiento, cambio_puntos, descripcion)
SELECT id, NULL, 'ajuste_demo', 300, 'Puntos de prueba para la ruleta'
FROM usuarios
WHERE correo = 'cliente@ejemplo.com' AND rol = 'cliente';
