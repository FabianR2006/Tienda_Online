-- Actualiza las subcategorías de licencias digitales en MySQL/MariaDB.
ALTER TABLE productos
  ADD COLUMN IF NOT EXISTS categoria_licencia ENUM('juegos', 'aplicaciones', 'ia', 'ofimatica', 'otras') NULL AFTER tipo_producto;

ALTER TABLE productos
  MODIFY COLUMN categoria_licencia ENUM('juegos', 'aplicaciones', 'ia', 'ofimatica', 'otras') NULL;

UPDATE productos
SET categoria_licencia = CASE
  WHEN LOWER(nombre) LIKE '%office%' OR LOWER(nombre) LIKE '%microsoft 365%' OR LOWER(nombre) LIKE '%word%'
    OR LOWER(nombre) LIKE '%excel%' OR LOWER(nombre) LIKE '%powerpoint%' OR LOWER(nombre) LIKE '%libreoffice%'
    THEN 'ofimatica'
  WHEN LOWER(nombre) LIKE '%inteligencia artificial%' OR LOWER(nombre) LIKE '%chatgpt%' OR LOWER(nombre) LIKE '%openai%'
    OR LOWER(nombre) LIKE '%claude%' OR LOWER(nombre) LIKE '%gemini%' OR LOWER(nombre) LIKE '%copilot%'
    THEN 'ia'
  WHEN LOWER(nombre) LIKE '%juego%' OR LOWER(nombre) LIKE '%game%' OR LOWER(nombre) LIKE '%steam%'
    OR LOWER(nombre) LIKE '%xbox%' OR LOWER(nombre) LIKE '%playstation%' OR LOWER(nombre) LIKE '%nintendo%'
    THEN 'juegos'
  WHEN LOWER(nombre) LIKE '%creative%' OR LOWER(nombre) LIKE '%creativa%' OR LOWER(nombre) LIKE '%aplicac%'
    OR LOWER(nombre) LIKE '%software%' OR LOWER(nombre) LIKE '%photoshop%'
    THEN 'aplicaciones'
  ELSE COALESCE(categoria_licencia, 'otras')
END
WHERE tipo_producto = 'licencia_digital';
