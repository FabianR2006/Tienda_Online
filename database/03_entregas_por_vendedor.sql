-- Ejecutar UNA SOLA VEZ en bases creadas antes de agregar entregas por vendedor.
-- Las bases nuevas ya incluyen estas columnas en schema.sql.
ALTER TABLE detalle_pedido
  ADD COLUMN estado_entrega ENUM('pendiente', 'entregado', 'canjeado') NOT NULL DEFAULT 'pendiente' AFTER total_linea,
  ADD COLUMN procesado_en DATETIME NULL AFTER estado_entrega,
  ADD KEY idx_detalle_entrega_vendedor (pedido_id, vendedor_id, estado_entrega);
