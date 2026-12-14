-- Ejecutar UNA SOLA VEZ después de 03_entregas_por_vendedor.sql en bases existentes.
-- Las bases nuevas ya incluyen estos campos e índice en schema.sql.
ALTER TABLE movimientos_puntos
  ADD COLUMN detalle_pedido_id INT UNSIGNED NULL AFTER pedido_id,
  ADD UNIQUE KEY uq_movimientos_compra_detalle (detalle_pedido_id, tipo_movimiento),
  ADD CONSTRAINT fk_movimientos_puntos_detalle
    FOREIGN KEY (detalle_pedido_id) REFERENCES detalle_pedido(id) ON DELETE SET NULL;
