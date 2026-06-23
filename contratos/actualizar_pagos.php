<?php
require_once '../config.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || !isset($input['contrato_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos inválidos']);
    exit;
}

$contratoId = intval($input['contrato_id']);
$pagos = $input['pagos'] ?? [];

try {
    $pdo->beginTransaction();

    // Eliminar pagos existentes
    $stmt = $pdo->prepare("DELETE FROM pagos_contratos WHERE contrato_id = ?");
    $stmt->execute([$contratoId]);

    $total = 0;
    foreach ($pagos as $pago) {
        $fecha = $pago['fecha'] ?? '';
        $monto = floatval($pago['monto'] ?? 0);
        $estado = $pago['estado'] ?? 'pendiente';
        if ($fecha && $monto > 0) {
            $stmt2 = $pdo->prepare("INSERT INTO pagos_contratos (contrato_id, fecha_pago, monto, estado) VALUES (?, ?, ?, ?)");
            $stmt2->execute([$contratoId, $fecha, $monto, $estado]);
            $total += $monto;
        }
    }

    $stmt3 = $pdo->prepare("UPDATE contratos SET total = ? WHERE id = ?");
    $stmt3->execute([$total, $contratoId]);

    $pdo->commit();
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>