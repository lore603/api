<?php
require_once '../config.php';

$cliente_id = intval($_GET['cliente_id'] ?? 0);
if (!$cliente_id) exit(json_encode(['success' => false, 'error' => 'cliente_id requerido']));

try {
    $stmt = $pdo->prepare("SELECT * FROM historial_clientesn WHERE cliente_id = ? ORDER BY fecha DESC, id DESC");
    $stmt->execute([$cliente_id]);
    $historial = $stmt->fetchAll();
    echo json_encode(['success' => true, 'historial' => $historial]);
} catch(PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>