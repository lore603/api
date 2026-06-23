<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$input = json_decode(file_get_contents('php://input'), true);
$id = $input['id'];
$nuevoEstadoAV = $input['estado']; // 'aprobado' o 'rechazado'
$comentario = $input['admin_comentario'] ?? '';

try {
    $stmt = $pdo->prepare("UPDATE prestamos SET estado_AV = ?, admin_comentario = ? WHERE id = ?");
    $stmt->execute([$nuevoEstadoAV, $comentario, $id]);
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>