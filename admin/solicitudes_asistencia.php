<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

try {
    $stmt = $pdo->prepare("
        SELECT s.*, u.name as user_name, u.sucursal as principal
        FROM solicitudes_asistencia s
        JOIN users u ON s.user_id = u.id
        ORDER BY s.created_at DESC
    ");
    $stmt->execute();
    $solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($solicitudes);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>