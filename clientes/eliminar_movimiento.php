<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

$cliente_id = $_GET['cliente_id'] ?? 0;
$movimiento_id = $_GET['movimiento_id'] ?? 0;

if (!$cliente_id || !$movimiento_id) {
    http_response_code(400);
    echo json_encode(['error' => 'IDs requeridos']);
    exit;
}

try {
    // Verificar que el movimiento existe y pertenece al cliente
    $stmt = $pdo->prepare("SELECT id, tipo_operacion, costo_total FROM historial_clientes WHERE id = ? AND cliente_id = ?");
    $stmt->execute([$movimiento_id, $cliente_id]);
    $mov = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$mov) {
        throw new Exception("Movimiento no encontrado o no pertenece al cliente");
    }

    $pdo->beginTransaction();

    // Eliminar el movimiento
    $stmt = $pdo->prepare("DELETE FROM historial_clientes WHERE id = ?");
    $stmt->execute([$movimiento_id]);

    // Recalcular saldos desde el inicio
    $stmt = $pdo->prepare("SELECT id, tipo_operacion, costo_total FROM historial_clientes WHERE cliente_id = ? ORDER BY fecha ASC, id ASC");
    $stmt->execute([$cliente_id]);
    $movimientos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $saldo_acumulado = 0;
    foreach ($movimientos as $m) {
        if ($m['tipo_operacion'] == 'VIAJE') {
            $saldo_acumulado += $m['costo_total'];
        } elseif ($m['tipo_operacion'] == 'ABONO') {
            $saldo_acumulado -= $m['costo_total'];
        }
        $estado = $saldo_acumulado > 0 ? 'CON DEUDA' : ($saldo_acumulado < 0 ? 'SALDO A FAVOR' : 'SALDADO');
        $stmt2 = $pdo->prepare("UPDATE historial_clientes SET saldo_calculado = ?, estado = ? WHERE id = ?");
        $stmt2->execute([$saldo_acumulado, $estado, $m['id']]);
    }

    // Actualizar saldo del cliente
    $stmt = $pdo->prepare("UPDATE clientes SET total_pagar = ? WHERE id = ?");
    $stmt->execute([$saldo_acumulado, $cliente_id]);

    $pdo->commit();

    // Devolver el nuevo historial
    $stmt = $pdo->prepare("SELECT 
        id,
        DATE_FORMAT(fecha, '%d/%m/%Y') as fecha,
        concepto,
        kilos,
        costo_por_kilo,
        costo_total_str,
        saldo_calculado,
        estado,
        detalles
        FROM historial_clientes 
        WHERE cliente_id = ? 
        ORDER BY fecha ASC");
    $stmt->execute([$cliente_id]);
    $nuevo_historial = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'message' => 'Movimiento eliminado correctamente',
        'nuevo_saldo' => $saldo_acumulado,
        'historial' => $nuevo_historial
    ]);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>