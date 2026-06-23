<?php
require_once '../config.php';
$data = json_decode(file_get_contents('php://input'), true);
$abono_id = intval($data['abono_id'] ?? 0);
if (!$abono_id) exit(json_encode(['success' => false, 'error' => 'ID requerido']));

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT * FROM solicitudes_abono WHERE id = ?");
    $stmt->execute([$abono_id]);
    $abono = $stmt->fetch();
    if (!$abono) throw new Exception('Abono no existe');
    if ($abono['estado'] === 'aprobado') throw new Exception('Ya aprobado');
    
    // Obtener último saldo
    $stmtSaldo = $pdo->prepare("SELECT saldo_calculado FROM historial_clientesn WHERE cliente_id = ? ORDER BY fecha DESC, id DESC LIMIT 1");
    $stmtSaldo->execute([$abono['cliente_id']]);
    $ultimo = $stmtSaldo->fetch();
    $saldoAnterior = $ultimo ? floatval($ultimo['saldo_calculado']) : 0;
    $nuevoSaldo = $saldoAnterior - floatval($abono['monto']);
    
    // Insertar en historial como abono (resta)
    $detalles = "Abono: {$abono['monto']} - " . ($abono['detalles'] ?? '');
    $stmt2 = $pdo->prepare("INSERT INTO historial_clientesn (cliente_id, fecha, concepto, detalles, forma_pago, tipo_operacion, costo_total, costo_total_str, saldo_calculado, estado) VALUES (?, NOW(), 'ABONO', ?, ?, 'abono', ?, ?, ?, 'aprobado')");
    $stmt2->execute([
        $abono['cliente_id'],
        $detalles,
        $abono['forma_pago'],
        -$abono['monto'],
        number_format($abono['monto'], 2),
        $nuevoSaldo
    ]);
    
    // Actualizar estado del abono
    $stmt3 = $pdo->prepare("UPDATE solicitudes_abono SET estado = 'aprobado', fecha_respuesta = NOW() WHERE id = ?");
    $stmt3->execute([$abono_id]);
    
    $pdo->commit();
    echo json_encode(['success' => true]);
} catch(Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>