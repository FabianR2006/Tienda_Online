<?php

// Cierra la sesión. Solo acepta POST con token CSRF, para que otra página no pueda cerrarla sola.
require_once __DIR__ . '/../includes/auth.php';

evitarCache();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validarCsrf()) {
    cerrarSesion();
}
header('Location: index.php');
exit;
