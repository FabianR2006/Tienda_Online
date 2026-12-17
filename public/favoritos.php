<?php
require_once __DIR__ . '/../includes/acceso.php';
$usuario = exigirRol(...ROLES_COMPRADORES);
header('Content-Type: application/json; charset=utf-8');
$pdo = conectar();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = $pdo->prepare('SELECT producto_id FROM favoritos_usuario WHERE usuario_id = :u ORDER BY creado_en DESC');
    $q->execute([':u' => $usuario['id']]);
    echo json_encode(['ok' => true, 'ids' => array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN))]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !validarCsrf()) {
    http_response_code($_SERVER['REQUEST_METHOD'] === 'POST' ? 403 : 405);
    echo json_encode(['ok' => false, 'error' => 'Solicitud no válida.']);
    exit;
}
$data = ['ids' => json_decode((string) ($_POST['ids'] ?? ''), true)];
$ids = $data['ids'] ?? null;
if (!is_array($ids) || count($ids) > 500) {
    http_response_code(400); echo json_encode(['ok' => false]); exit;
}
$ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM favoritos_usuario WHERE usuario_id = :u')->execute([':u' => $usuario['id']]);
    if ($ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $valid = $pdo->prepare("SELECT id FROM productos WHERE id IN ($marks)"); $valid->execute($ids);
        $insert = $pdo->prepare('INSERT IGNORE INTO favoritos_usuario (usuario_id, producto_id) VALUES (?, ?)');
        foreach ($valid->fetchAll(PDO::FETCH_COLUMN) as $id) $insert->execute([$usuario['id'], (int)$id]);
    }
    $pdo->commit(); echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500); echo json_encode(['ok' => false]);
}
