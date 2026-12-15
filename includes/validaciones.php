<?php

// Validaciones compartidas por las páginas de cuenta.
const PATRON_NOMBRE = '/^[\p{L}\p{M}][\p{L}\p{M}\' .-]{1,79}$/u';
const IDIOMAS = ['es' => 'Español', 'en' => 'English', 'pt' => 'Português'];

// Lee un campo de $_POST como texto (si llega otra cosa, devuelve '').
function campoPost(string $nombre): string
{
    $valor = $_POST[$nombre] ?? '';
    return is_string($valor) ? $valor : '';
}

function nombreValido(string $valor): bool
{
    return (bool) preg_match(PATRON_NOMBRE, $valor);
}

function correoValido(string $valor): bool
{
    return $valor !== '' && mb_strlen($valor) <= 190 && filter_var($valor, FILTER_VALIDATE_EMAIL) !== false;
}

// Devuelve el mensaje de error de una contraseña nueva, o null si es válida.
function errorClaveNueva(string $clave): ?string
{
    if (strlen($clave) < 8) {
        return 'La contraseña debe tener al menos 8 caracteres.';
    }
    if (strlen($clave) > 72) {
        return 'La contraseña no puede superar los 72 caracteres.';
    }
    if (!preg_match('/\p{L}/u', $clave) || !preg_match('/\d/', $clave)) {
        return 'Usa letras y números en tu contraseña.';
    }
    return null;
}
