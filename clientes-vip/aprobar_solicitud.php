<?php
header('Content-Type: application/json');
require_once '../config.php';
$data = json_decode(file_get_contents('php://input'), true);
$solicitud_id = (int)$data['solicitud_id'];

$conn->begin_transaction();
try {
    $sol = $conn->query("SELECT cliente_id, monto, forma_pago FROM solicitudes_abono WHERE id = $solicitud_id AND estado = 'pendiente'")->fetch_assoc();
    if (!$sol) throw new Exception('Solicitud no válida');

    $cliente_id = $sol['cliente_id'];
    $monto = $sol['monto'];
    $forma_pago = $sol['forma_pago'];
    $fecha = date('Y-m-d');

    // Registrar pago genérico (sin viaje asociado)
    $conn->query("INSERT INTO pagos_viaje (viaje_id, monto, fecha_pago, forma_pago, observaciones) VALUES (NULL, $monto, '$fecha', '$forma_pago', 'Abono desde solicitud #$solicitud_id')");
    $conn->query("UPDATE users SET total_pagar = total_pagar - $monto WHERE id = $cliente_id");
    $nuevo_total = $conn->query("SELECT total_pagar FROM users WHERE id = $cliente_id")->fetch_assoc()['total_pagar'];
    $conn->query("UPDATE solicitudes_abono SET estado = 'aprobado', fecha_respuesta = NOW() WHERE id = $solicitud_id");
    
    $conn->commit();
    echo json_encode(['success' => true, 'nuevo_total_pagar' => (float)$nuevo_total]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}