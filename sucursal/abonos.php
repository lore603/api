<?php
header("Access-Control-Allow-Origin: http://localhost:4200");
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . '/../config.php';

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || empty($input['deudor_id']) || empty($input['monto']) || $input['monto'] <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos inválidos']);
    exit;
}

$deudorId = intval($input['deudor_id']);
$monto = floatval($input['monto']);
$fecha = $input['fecha'] ?? date('Y-m-d');
$detalles = $input['detalles'] ?? '';

try {
    // Asegurar que la tabla abonos existe
    $pdo->exec("CREATE TABLE IF NOT EXISTS abonos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        deudor_id INT NOT NULL,
        monto DECIMAL(12,2) NOT NULL,
        fecha DATE NOT NULL,
        detalles TEXT
    )");
    
    $stmt = $pdo->prepare("INSERT INTO abonos (deudor_id, monto, fecha, detalles) VALUES (?, ?, ?, ?)");
    $stmt->execute([$deudorId, $monto, $fecha, $detalles]);
    
    $update = $pdo->prepare("UPDATE deudores SET saldo_actual = saldo_actual - ? WHERE id = ?");
    $update->execute([$monto, $deudorId]);
    
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>