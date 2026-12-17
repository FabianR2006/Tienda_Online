-- Oculta los productos ficticios insertados por versiones anteriores del esquema.
-- Conserva productos, pedidos y licencias asociados para no romper el historial.
-- Ejecutar una sola vez en pixel_loot desde phpMyAdmin.

USE pixel_loot;

UPDATE productos
SET estado = 'eliminado'
WHERE vendedor_id IS NULL
  AND slug IN (
    'auriculares-nova-x',
    'teclado-mecanico-k68',
    'mouse-gamer-pulse',
    'licencia-creativa-pro',
    'control-inalambrico-arc',
    'licencia-office-plus'
  );
