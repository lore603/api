<?php
require_once '../config.php';
header('Content-Type: application/json');

try {
    $stmt = $pdo->prepare("SELECT id, name as nombre FROM users WHERE role = 3 AND activo = 1 ORDER BY name");
    $stmt->execute();
    $trabajadores = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($trabajadores);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>