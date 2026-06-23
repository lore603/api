<?php
require_once '../config.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$semana = $input['semana'] ?? '';
if (!$semana) {
    http_response_code(400);
    echo json_encode(['error' => 'Semana requerida']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT id FROM users WHERE role = 3");
    $stmt->execute();
    $trabajadores = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $insertados = 0;
    foreach ($trabajadores as $t) {
        $stmt = $pdo->prepare("INSERT IGNORE INTO asistencias (user_id, semana, faltas, pago_por_dia) VALUES (?, ?, '', 350)");
        $stmt->execute([$t['id'], $semana]);
        $insertados += $stmt->rowCount();
    }
    echo json_encode(['success' => true, 'insertados' => $insertados]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>