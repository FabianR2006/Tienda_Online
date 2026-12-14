-- Ejecutar UNA SOLA VEZ en pixel_loot para activar la campana de notificaciones de licencias.
ALTER TABLE codigos_licencia_digital
  ADD COLUMN notificacion_leida_en DATETIME NULL AFTER estado,
  ADD KEY idx_codigos_licencia_notificaciones (usuario_asignado_id, notificacion_leida_en);
