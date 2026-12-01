-- PixelLoot: datos de presentación del catálogo (ejecutar DESPUÉS de schema.sql).
-- Agrega a `productos` las columnas que la tarjeta del catálogo necesita (icono, tono,
-- etiqueta y calificación) y reemplaza las descripciones de demostración por las del prototipo.
-- Pensado para MariaDB (XAMPP): usa ADD COLUMN IF NOT EXISTS, por lo que se puede ejecutar más de una vez.

SET NAMES utf8mb4;
USE pixel_loot;

ALTER TABLE productos
  ADD COLUMN IF NOT EXISTS icono VARCHAR(16) NULL COMMENT 'Emoji o símbolo que se muestra en la tarjeta' AFTER ruta_imagen,
  ADD COLUMN IF NOT EXISTS tono ENUM('violet', 'blue', 'pink', 'orange', 'green', 'cyan') NULL COMMENT 'Color de fondo de la tarjeta' AFTER icono,
  ADD COLUMN IF NOT EXISTS etiqueta VARCHAR(30) NULL COMMENT 'Texto de la insignia de la tarjeta' AFTER tono,
  ADD COLUMN IF NOT EXISTS calificacion DECIMAL(2,1) NULL COMMENT 'Calificación de demostración' AFTER etiqueta;

UPDATE productos SET icono = '🎧', tono = 'violet', etiqueta = 'Más vendido', calificacion = 4.9,
  descripcion = 'Auriculares cómodos con sonido envolvente para tus partidas, llamadas y música. Incluyen micrófono integrado y controles de volumen.'
  WHERE slug = 'auriculares-nova-x';

UPDATE productos SET icono = '⌨️', tono = 'blue', etiqueta = 'Oferta', calificacion = 4.8,
  descripcion = 'Teclado mecánico compacto para jugar y trabajar. Sus teclas ofrecen respuesta rápida y una sensación precisa en cada pulsación.'
  WHERE slug = 'teclado-mecanico-k68';

UPDATE productos SET icono = '🖱️', tono = 'pink', etiqueta = 'Popular', calificacion = 4.7,
  descripcion = 'Mouse ligero con sensor preciso y botones de respuesta rápida. Una opción versátil para distintos estilos de juego.'
  WHERE slug = 'mouse-gamer-pulse';

UPDATE productos SET icono = '✦', tono = 'orange', etiqueta = 'Digital', calificacion = 4.9,
  descripcion = 'Licencia digital de demostración para aplicaciones creativas. En el producto académico, el código enviado será ficticio.'
  WHERE slug = 'licencia-creativa-pro';

UPDATE productos SET icono = '🎮', tono = 'green', etiqueta = 'Nuevo', calificacion = 4.6,
  descripcion = 'Control inalámbrico de demostración con diseño ergonómico para jugar desde tu computador o consola compatible.'
  WHERE slug = 'control-inalambrico-arc';

UPDATE productos SET icono = '▦', tono = 'cyan', etiqueta = 'Digital', calificacion = 4.8,
  descripcion = 'Licencia digital de demostración para herramientas de productividad. La tienda académica enviará un código de prueba ficticio.'
  WHERE slug = 'licencia-office-plus';
