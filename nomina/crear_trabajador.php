<?php
// crear_trabajador.php
require_once '../config.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || empty($input['nombre']) || empty($input['pagoPorDia'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos incompletos']);
    exit;
}

$nombre = trim($input['nombre']);
$pagoPorDia = floatval($input['pagoPorDia']);

try {
    // Verificar si ya existe
    $stmt = $pdo->prepare("SELECT id FROM empleados WHERE nombre = ?");
    $stmt->execute([$nombre]);
    if ($stmt->fetch()) {
        http_response_code(409);
        echo json_encode(['error' => 'El trabajador ya existe']);
        exit;
    }

    // Insertar con rol 2 (trabajador)
    $stmt = $pdo->prepare("INSERT INTO empleados (nombre, pago_por_dia, rol) VALUES (?, ?, 2)");
    $stmt->execute([$nombre, $pagoPorDia]);
    $id = $pdo->lastInsertId();

    echo json_encode(['success' => true, 'id' => $id, 'nombre' => $nombre, 'pagoPorDia' => $pagoPorDia]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al crear trabajador: ' . $e->getMessage()]);
}
?>