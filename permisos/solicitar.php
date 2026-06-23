<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') exit(0);

require_once '../config.php'; // Asegúrate que la ruta a config.php es correcta

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['error' => 'No se recibieron datos']);
    exit;
}

$userId = $data['user_id'] ?? 0;
$tipo = $data['tipo'] ?? '';
$fechaInicio = $data['fecha_inicio'] ?? '';
$fechaFin = $data['fecha_fin'] ?? '';
$motivo = $data['motivo'] ?? '';

if (!$userId || !$tipo || !$fechaInicio || !$fechaFin || !$motivo) {
    echo json_encode(['error' => 'Faltan campos obligatorios']);
    exit;
}

$stmt = $pdo->prepare("INSERT INTO permisos (user_id, tipo, fecha_inicio, fecha_fin, motivo, estado) VALUES (?, ?, ?, ?, ?, 'pendiente')");
if ($stmt->execute([$userId, $tipo, $fechaInicio, $fechaFin, $motivo])) {
    echo json_encode(['success' => true, 'message' => 'Solicitud enviada correctamente']);
} else {
    echo json_encode(['error' => 'Error al guardar la solicitud']);
}
?>