<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') exit(0);

require_once '../config.php';

$input = json_decode(file_get_contents('php://input'), true);
$id = $input['id'] ?? 0;
$name = trim($input['name'] ?? '');
$email = trim($input['email'] ?? '');
$telefono = trim($input['telefono'] ?? '');
$password = $input['password'] ?? '';

if (!$id || !$name || !$email) {
    echo json_encode(['success' => false, 'error' => 'Nombre y email son obligatorios']);
    exit;
}

try {
    if (!empty($password)) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, telefono = ?, password = ? WHERE id = ?");
        $stmt->execute([$name, $email, $telefono, $hashed, $id]);
    } else {
        $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, telefono = ? WHERE id = ?");
        $stmt->execute([$name, $email, $telefono, $id]);
    }
    echo json_encode(['success' => true, 'message' => 'Perfil actualizado']);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error en BD: ' . $e->getMessage()]);
}
?>