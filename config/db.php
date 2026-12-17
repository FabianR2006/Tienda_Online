<?php
// Conexión a MySQL/MariaDB (XAMPP) con PDO.
// Los valores por defecto son los de XAMPP: usuario root y sin contraseña.
// Si tu equipo usa otros datos, crea config/db.local.php (no se sube al repositorio)
// y define allí las constantes que cambien, por ejemplo: define('DB_PASS', 'mi_clave');
if (is_file(__DIR__ . '/db.local.php')) {
    require __DIR__ . '/db.local.php';
}
defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', '3306');
defined('DB_NAME') || define('DB_NAME', 'pixel_loot');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');
defined('DB_AUTO_MIGRATIONS') || define('DB_AUTO_MIGRATIONS', true);

function conectar(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $conexion = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        if (DB_AUTO_MIGRATIONS) {
            require_once __DIR__ . '/../includes/migraciones.php';
            pixellootActualizarEsquema($conexion);
        }
        $pdo = $conexion;
    }
    return $pdo;
}
