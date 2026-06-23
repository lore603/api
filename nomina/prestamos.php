<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') exit(0);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'No se recibió JSON válido']);
    exit;
}

$userId = intval($input['user_id'] ?? 0);
$montoTotal = floatval($input['monto_total'] ?? 0);
$semanas = intval($input['semanas'] ?? 0);
$motivo = trim($input['motivo'] ?? '');
$semanaInicio = trim($input['semana_inicio'] ?? '');

// Validaciones básicas
if (!$userId) {
    echo json_encode(['error' => 'Falta user_id']);
    exit;
}
if ($montoTotal <= 0) {
    echo json_encode(['error' => 'El monto total debe ser mayor a 0']);
    exit;
}
if ($semanas <= 0) {
    echo json_encode(['error' => 'Las semanas deben ser mayor a 0']);
    exit;
}

try {
    // Verificar trabajador (role=3)
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 3");
    $stmt->execute([$userId]);
    if (!$stmt->fetch()) {
        echo json_encode(['error' => 'Trabajador no encontrado o no tiene rol 3']);
        exit;
    }

    // Calcular fecha inicio (si no viene, usar lunes actual)
    if (empty($semanaInicio) || !strtotime($semanaInicio)) {
        $semanaInicio = date('Y-m-d', strtotime('monday this week'));
    }

    $montoPorSemana = $montoTotal / $semanas;

    // Insertar préstamo
    $stmt = $pdo->prepare("INSERT INTO prestamos (user_id, monto_total, semanas_pago, motivo, estado) VALUES (?, ?, ?, ?, 'aprobado')");
    $stmt->execute([$userId, $montoTotal, $semanas, $motivo]);
    $prestamoId = $pdo->lastInsertId();

    // Insertar pagos semanales
    for ($i = 0; $i < $semanas; $i++) {
        $semanaId = date('Y-m-d', strtotime("+$i weeks", strtotime($semanaInicio)));
        $stmtPago = $pdo->prepare("INSERT INTO pagos_prestamos (prestamo_id, semana_id, monto, pagado) VALUES (?, ?, ?, 0)");
        $stmtPago->execute([$prestamoId, $semanaId, $montoPorSemana]);
    }

    echo json_encode(['success' => true, 'message' => 'Préstamo registrado', 'prestamoId' => $prestamoId]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error interno: ' . $e->getMessage()]);
}
?>