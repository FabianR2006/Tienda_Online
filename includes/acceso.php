<?php

// Control de acceso: exige sesión iniciada y, si se pide, un tipo de usuario (rol).
// El permiso se comprueba SIEMPRE en el servidor, volviendo a leer la cuenta en la base de datos.
require_once __DIR__ . '/auth_layout.php';

// Exige una sesión válida y devuelve los datos actuales de la cuenta.
function exigirSesion(): array
{
    evitarCache();
    $sesion = usuarioActual();

    if (!$sesion) {
        $pagina = basename($_SERVER['SCRIPT_NAME'] ?? '');
        header('Location: login.php?volver=' . urlencode(destinoSeguro($pagina)));
        exit;
    }

    try {
        $consulta = conectar()->prepare(
            'SELECT id, nombres, apellidos, correo, rol, activo FROM usuarios WHERE id = :id LIMIT 1'
        );
        $consulta->execute([':id' => $sesion['id']]);
        $fila = $consulta->fetch();
    } catch (PDOException $ex) {
        error_log('PixelLoot acceso: ' . $ex->getMessage());
        http_response_code(503);
        mostrarErrorServicio();
        exit;
    }

    // Si la cuenta se borró o se desactivó, se cierra la sesión.
    if (!$fila || (int) $fila['activo'] !== 1) {
        cerrarSesion();
        flash('aviso', 'Tu cuenta ya no está disponible.');
        header('Location: login.php');
        exit;
    }

    // Refresca la sesión por si cambió el rol o los datos.
    $_SESSION['usuario'] = [
        'id'        => (int) $fila['id'],
        'nombres'   => $fila['nombres'],
        'apellidos' => $fila['apellidos'],
        'correo'    => $fila['correo'],
        'rol'       => $fila['rol'],
    ];
    return $_SESSION['usuario'];
}

// Exige sesión y que el rol sea uno de los permitidos; si no, responde 403.
function exigirRol(string ...$roles): array
{
    $usuario = exigirSesion();
    if (!in_array($usuario['rol'], $roles, true)) {
        http_response_code(403);
        mostrarAccesoDenegado($usuario, $roles);
        exit;
    }
    return $usuario;
}
