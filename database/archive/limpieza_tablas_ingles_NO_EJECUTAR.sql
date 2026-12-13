-- ARCHIVO HISTÓRICO. NO EJECUTAR: elimina tablas heredadas con nombres en inglés del esquema pixel_loot.
-- Las tablas con esos nombres se compararon con sus equivalentes en español:
-- categorías, productos y recompensas contenían los mismos datos; las demás estaban vacías.
-- Ejecutar después de importar schema.sql y 02_catalogo_presentacion.sql.

USE pixel_loot;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS
  addresses,
  digital_license_codes,
  order_items,
  orders,
  points_ledger,
  product_promotions,
  products,
  promotions,
  reward_claims,
  rewards,
  roulette_spins,
  simulated_payments,
  categories,
  users;

SET FOREIGN_KEY_CHECKS = 1;
