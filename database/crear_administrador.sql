-- PROMOCIONAR UNA CUENTA EXISTENTE A ADMINISTRADOR.
-- 1. Crea primero una cuenta normal desde la página de registro y confirma su correo.
-- 2. Abre phpMyAdmin, selecciona pixel_loot y reemplaza el correo de ejemplo abajo.
-- 3. Ejecuta este archivo una sola vez con una cuenta de confianza.
-- No habilita el registro público de administradores ni cambia la contraseña.

UPDATE usuarios
SET rol = 'admin'
WHERE correo = 'fabianadmin@gmail.com'
  AND activo = 1;

SELECT id, nombres, apellidos, correo, rol, activo
FROM usuarios
WHERE correo = 'fabianadmin@gmail.com';
