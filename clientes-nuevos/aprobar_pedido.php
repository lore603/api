<?php
require_once '../config.php';

$data = json_decode(file_get_contents('php://input'), true);
$pedido_id = intval($data['pedido_id'] ?? 0);
if (!$pedido_id) exit(json_encode(['success' => false, 'error' => 'ID requerido']));

try {
    $pdo->beginTransaction();
    
    $stmt = $pdo->prepare("SELECT * FROM pedidos_clientes WHERE id = ?");
    $stmt->execute([$pedido_id]);
    $pedido = $stmt->fetch();
    if (!$pedido) throw new Exception('Pedido no existe');
    if ($pedido['estado'] === 'aprobado') throw new Exception('Ya aprobado');
    
    $cliente_id = $pedido['user_id'];
    $monto_total = floatval($pedido['monto_total']);
    $pago_inicial = floatval($pedido['pago_inicial']);
    $cantidad = floatval($pedido['cantidad']);
    $precio_unitario = floatval($pedido['precio_unitario']);
    $comprobante_ruta = $pedido['comprobante_ruta'] ?? null;
    
    // Obtener último saldo
    $stmtSaldo = $pdo->prepare("SELECT saldo_calculado FROM historial_clientesn WHERE cliente_id = ? ORDER BY fecha DESC, id DESC LIMIT 1");
    $stmtSaldo->execute([$cliente_id]);
    $ultimo = $stmtSaldo->fetch();
    $saldoActual = $ultimo ? floatval($ultimo['saldo_calculado']) : 0;
    
    // 1. Registrar pedido (suma)
    $nuevoSaldo1 = $saldoActual + $monto_total;
    $stmt1 = $pdo->prepare("INSERT INTO historial_clientesn 
        (cliente_id, fecha, concepto, detalles, forma_pago, tipo_operacion, 
         kilos, costo_por_kilo, costo_total, costo_total_str, saldo_calculado, estado, comprobante)
        VALUES (?, NOW(), ?, ?, ?, 'pedido', 
                ?, ?, ?, ?, ?, 'aprobado', ?)");
    $stmt1->execute([
        $cliente_id,
        $pedido['producto_nombre'],
        $pedido['detalles'],
        $pedido['forma_pago'] ?? 'Efectivo',
        $cantidad,
        $precio_unitario,
        $monto_total,
        number_format($monto_total, 2),
        $nuevoSaldo1,
        $comprobante_ruta
    ]);
    
    // 2. Registrar pago inicial como abono (resta) con comprobante si existe
    if ($pago_inicial > 0) {
        $nuevoSaldo2 = $nuevoSaldo1 - $pago_inicial;
        $detallesAbono = "Pago inicial del pedido #{$pedido_id} - " . ($pedido['detalles'] ?? '');
        $stmt2 = $pdo->prepare("INSERT INTO historial_clientesn 
            (cliente_id, fecha, concepto, detalles, forma_pago, tipo_operacion, 
             kilos, costo_por_kilo, costo_total, costo_total_str, saldo_calculado, estado, comprobante)
            VALUES (?, NOW(), 'ABONO', ?, ?, 'abono', 
                    NULL, NULL, ?, ?, ?, 'aprobado', ?)");
        $stmt2->execute([
            $cliente_id,
            $detallesAbono,
            $pedido['forma_pago'] ?? 'Efectivo',
            -$pago_inicial,
            number_format($pago_inicial, 2),
            $nuevoSaldo2,
            $comprobante_ruta
        ]);
    }
    
    // Actualizar estado del pedido y total_pagar en users
    $stmt3 = $pdo->prepare("UPDATE pedidos_clientes SET estado = 'aprobado' WHERE id = ?");
    $stmt3->execute([$pedido_id]);
    
    $stmt4 = $pdo->prepare("UPDATE users SET total_pagar = ? WHERE id = ?");
    $stmt4->execute([$nuevoSaldo2 ?? $nuevoSaldo1, $cliente_id]);
    
    $pdo->commit();
    echo json_encode(['success' => true]);
} catch(Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>