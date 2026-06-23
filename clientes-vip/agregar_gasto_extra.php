<?php
header('Access-Control-Allow-Origin: http://localhost:4200');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once '../config.php';

$data = json_decode(file_get_contents('php://input'), true);
$viaje_id = (int)($data['viaje_id'] ?? 0);
$concepto = trim($data['concepto'] ?? '');
$monto = (float)($data['monto'] ?? 0);

if (!$viaje_id || !$concepto || $monto <= 0) {
    echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    // 1. Insertar gasto extra
    $sql = "INSERT INTO gastos_extra (viaje_id, concepto, monto, fecha) VALUES (:viaje_id, :concepto, :monto, NOW())";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':viaje_id' => $viaje_id, ':concepto' => $concepto, ':monto' => $monto]);
    
    // 2. Obtener datos actuales del viaje
    $sql2 = "SELECT cliente_id, total_costo, total_venta, saldo_pendiente FROM viajes_vip WHERE id = :viaje_id";
    $stmt2 = $pdo->prepare($sql2);
    $stmt2->execute([':viaje_id' => $viaje_id]);
    $viaje = $stmt2->fetch(PDO::FETCH_ASSOC);
    
    // 3. Recalcular costos y saldos
    $nuevo_total_costo = $viaje['total_costo'] + $monto;
    $nuevo_saldo_pendiente = $viaje['saldo_pendiente'] + $monto;
    $nueva_ganancia = $viaje['total_venta'] - $nuevo_total_costo;
    
    $sql3 = "UPDATE viajes_vip SET 
                total_costo = :total_costo, 
                saldo_pendiente = :saldo_pendiente, 
                ganancia = :ganancia 
             WHERE id = :viaje_id";
    $stmt3 = $pdo->prepare($sql3);
    $stmt3->execute([
        ':total_costo' => $nuevo_total_costo,
        ':saldo_pendiente' => $nuevo_saldo_pendiente,
        ':ganancia' => $nueva_ganancia,
        ':viaje_id' => $viaje_id
    ]);
    
    // 4. Actualizar total_pagar del cliente
    $sql4 = "UPDATE users SET total_pagar = total_pagar + :monto WHERE id = :cliente_id";
    $stmt4 = $pdo->prepare($sql4);
    $stmt4->execute([':monto' => $monto, ':cliente_id' => $viaje['cliente_id']]);
    
    // 5. Obtener nuevo total del cliente
    $sql5 = "SELECT total_pagar FROM users WHERE id = :cliente_id";
    $stmt5 = $pdo->prepare($sql5);
    $stmt5->execute([':cliente_id' => $viaje['cliente_id']]);
    $nuevo_total_cliente = (float)$stmt5->fetchColumn();
    
    // 6. Obtener lista actualizada de gastos extra
    $sql6 = "SELECT id, concepto, monto, fecha FROM gastos_extra WHERE viaje_id = :viaje_id ORDER BY fecha DESC";
    $stmt6 = $pdo->prepare($sql6);
    $stmt6->execute([':viaje_id' => $viaje_id]);
    $gastos = $stmt6->fetchAll(PDO::FETCH_ASSOC);
    foreach ($gastos as &$g) $g['monto'] = (float)$g['monto'];
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'gastos' => $gastos,
        'nuevo_total_costo' => (float)$nuevo_total_costo,
        'nuevo_saldo_pendiente' => (float)$nuevo_saldo_pendiente,
        'nueva_ganancia' => (float)$nueva_ganancia,
        'nuevo_total_cliente' => $nuevo_total_cliente
    ]);
    
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>