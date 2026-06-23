<?php
// empleados.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once 'config.php';

$data = json_decode(file_get_contents('php://input'), true);
if (!$data || empty($data['nombre']) || empty($data['email']) || empty($data['password'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Faltan datos: nombre, email y password']);
    exit;
}

$nombre = trim($data['nombre']);
$email = trim($data['email']);
$password = password_hash($data['password'], PASSWORD_DEFAULT);
$pagoPorDia = isset($data['pagoPorDia']) ? (float)$data['pagoPorDia'] : 350;
$rol = 'rolen2';

try {
    $pdo->beginTransaction();

    // Insertar empleado
    $stmt = $pdo->prepare("INSERT INTO empleados (nombre, pago_por_dia) VALUES (:nombre, :pago)");
    $stmt->execute([':nombre' => $nombre, ':pago' => $pagoPorDia]);
    $empleadoId = $pdo->lastInsertId();

    // Insertar usuario
    $nombreUsuario = $nombre; // puedes cambiarlo si quieres
    $stmt = $pdo->prepare("INSERT INTO usuarios (nombre_usuario, email, password, rol, empleado_id) VALUES (:username, :email, :pass, :rol, :empId)");
    $stmt->execute([
        ':username' => $nombreUsuario,
        ':email' => $email,
        ':pass' => $password,
        ':rol' => $rol,
        ':empId' => $empleadoId
    ]);

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Empleado y usuario creados', 'empleado_id' => $empleadoId]);
} catch (PDOException $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Error al crear: ' . $e->getMessage()]);
}
?>