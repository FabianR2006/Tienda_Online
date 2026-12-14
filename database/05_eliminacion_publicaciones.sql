-- Ejecutar UNA SOLA VEZ en bases existentes para habilitar la eliminación lógica.
-- Las bases nuevas ya incluyen el estado 'eliminado' en database/schema.sql.
ALTER TABLE productos
  MODIFY COLUMN estado ENUM('borrador', 'activo', 'agotado', 'inactivo', 'eliminado') NOT NULL DEFAULT 'activo';
