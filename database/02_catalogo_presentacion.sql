-- PixelLoot: datos de presentación del catálogo (ejecutar DESPUÉS de schema.sql).
-- Agrega a `productos` las columnas visuales opcionales que usa la tarjeta del catálogo.
-- Pensado para MariaDB (XAMPP): usa ADD COLUMN IF NOT EXISTS, por lo que se puede ejecutar más de una vez.

SET NAMES utf8mb4;
USE pixel_loot;

ALTER TABLE productos
  ADD COLUMN IF NOT EXISTS icono VARCHAR(16) NULL COMMENT 'Emoji o símbolo que se muestra en la tarjeta' AFTER ruta_imagen,
  ADD COLUMN IF NOT EXISTS tono ENUM('violet', 'blue', 'pink', 'orange', 'green', 'cyan') NULL COMMENT 'Color de fondo de la tarjeta' AFTER icono,
  ADD COLUMN IF NOT EXISTS etiqueta VARCHAR(30) NULL COMMENT 'Texto de la insignia de la tarjeta' AFTER tono,
  ADD COLUMN IF NOT EXISTS calificacion DECIMAL(2,1) NULL COMMENT 'Calificación de demostración' AFTER etiqueta;

