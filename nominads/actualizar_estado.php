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

if (!in_array($current_user_role, ['1', '7'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Solo administradores globales pueden activar/desactivar trabajadores']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$userId = filter_var($input['user_id'] ?? 0, FILTER_VALIDATE_INT);
$activo = filter_var($input['activo'] ?? 0, FILTER_VALIDATE_INT);

if (!$userId) {
    echo json_encode(['error' => 'user_id requerido']);
    exit;
}

try {
    $stmtCheck = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmtCheck->execute([$userId]);
    if ($stmtCheck->fetchColumn() != 3) {
        echo json_encode(['error' => 'Solo se puede cambiar estado de trabajadores']);
        exit;
    }

    $stmt = $pdo->prepare("UPDATE users SET activo = ? WHERE id = ?");
    $stmt->execute([$activo, $userId]);
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error en BD']);
}
?>