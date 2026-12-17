<?php
require_once __DIR__ . '/../config/db.php';
header('Content-Type: application/json; charset=utf-8');
$id = filter_var($_GET['producto'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!$id) { http_response_code(400); echo json_encode(['opiniones'=>[]]); exit; }
try {
    $q = conectar()->prepare("SELECT o.calificacion, o.comentario, DATE_FORMAT(o.creado_en,'%d/%m/%Y') AS fecha, u.nombres FROM opiniones_producto o JOIN usuarios u ON u.id=o.usuario_id WHERE o.producto_id=:id ORDER BY o.creado_en DESC LIMIT 20");
    $q->execute([':id'=>$id]); echo json_encode(['opiniones'=>$q->fetchAll()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
} catch (Throwable $e) { http_response_code(503); echo json_encode(['opiniones'=>[]]); }
