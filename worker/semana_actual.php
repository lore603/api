<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$userId = $_GET['user_id'] ?? 0;
if (!$userId) {
    http_response_code(400);
    echo json_encode(['error' => 'Usuario no especificado']);
    exit;
}

// Calcular inicio de semana actual (lunes)
$today = new DateTime();
$monday = clone $today;
$monday->modify('monday this week');
$semana = $monday->format('Y-m-d');

// Obtener faltas de esa semana desde la tabla asistencias
$stmt = $pdo->prepare("SELECT faltas FROM asistencias WHERE user_id = ? AND semana = ?");
$stmt->execute([$userId, $semana]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
$faltas = $row ? $row['faltas'] : '';

echo json_encode([
    'semana' => $semana,
    'faltas' => $faltas
]);
?>