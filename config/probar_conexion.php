<?php

// Prueba rápida de la conexión. Abrir en http://localhost/<carpeta-del-proyecto>/config/probar_conexion.php
// Solo para desarrollo: bórralo antes de publicar, porque muestra el mensaje de error de MySQL.
require_once __DIR__ . '/db.php';
header('Content-Type: text/plain; charset=utf-8');

try {
    $pdo = conectar();
    $total = (int) $pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn();
    echo "Conexión correcta con la base " . DB_NAME . ".\n";
    echo "Productos en la tabla productos: " . $total . "\n";
} catch (PDOException $e) {
    http_response_code(500);
    echo "No se pudo conectar: " . $e->getMessage() . "\n";
}
