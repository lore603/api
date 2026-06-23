<?php
require_once '../config.php';
header('Content-Type: application/json');
session_start();

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'No autenticado']);
    exit;
}

$current_user_role = $_SESSION['role'] ?? '';
$current_user_sucursal = $_SESSION['sucursal'] ?? '';

if (!in_array($current_user_role, ['1', '2', '7'])) {
    http_response_code(403);
    echo json_encode(['error' => 'No tienes permiso']);
    exit;
}

try {
    if (in_array($current_user_role, ['1', '7'])) {
        $stmt = $pdo->prepare("SELECT id, name as nombre, sucursal FROM users WHERE role = 3 AND activo = 0 ORDER BY name");
    } else {
        $stmt = $pdo->prepare("SELECT id, name as nombre, sucursal FROM users WHERE role = 3 AND activo = 0 AND sucursal = ? ORDER BY name");
        $stmt->execute([$current_user_sucursal]);
    }
    $stmt->execute();
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error en BD']);
}
?>