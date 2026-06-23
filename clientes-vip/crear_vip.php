<?php
// ========== CABECERAS CORS CORRECTAS ==========
header('Access-Control-Allow-Origin: http://localhost:4200');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Content-Type: application/json; charset=utf-8');

// Manejo de preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../config.php';

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'No se recibieron datos']);
    exit;
}

$nombre = trim($input['nombre'] ?? '');
$gmail = trim($input['gmail'] ?? '');
$telefono = trim($input['telefono'] ?? '');
$detalles = trim($input['detalles'] ?? '');

if (empty($nombre)) {
    http_response_code(400);
    echo json_encode(['error' => 'El nombre es requerido']);
    exit;
}

// Contraseña por defecto (puedes cambiarla)
$password_hash = password_hash('vip123', PASSWORD_DEFAULT);

try {
    // Verificar si el email ya existe
    $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $check->execute([$gmail]);
    if ($check->fetch()) {
        echo json_encode(['error' => 'Ya existe un usuario con ese email']);
        exit;
    }

    // Insertar en la tabla users
    $stmt = $pdo->prepare("
        INSERT INTO users (name, email, password, role, activo, telefono, total_pagar, created_at, sucursal)
        VALUES (?, ?, ?, 'vip', 1, ?, 0, NOW(), ?)
    ");
    $stmt->execute([$nombre, $gmail, $password_hash, $telefono, $detalles]);

    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al guardar: ' . $e->getMessage()]);
}
?>