<?php
require_once '../config.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$user_id = intval($input['user_id'] ?? 0);
$semana = $input['semana'] ?? '';
$monto = floatval($input['monto'] ?? 0);

if (!$user_id || !$semana || $monto <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos incompletos']);
    exit;
}

try {
    // Verificar si ya está pagado esta semana
    $stmt = $pdo->prepare("SELECT id FROM pagos_nomina WHERE empleado_id = ? AND semana = ?");
    $stmt->execute([$user_id, $semana]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'error' => 'Ya registrado como pagado para esta semana']);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO pagos_nomina (empleado_id, semana, monto, fecha_pago, concepto) VALUES (?, ?, ?, NOW(), 'Pago de nómina')");
    $stmt->execute([$user_id, $semana, $monto]);
    echo json_encode(['success' => true, 'message' => 'Pago registrado']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>