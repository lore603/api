<?php
require_once '../config.php';

$cliente_id = intval($_POST['cliente_id'] ?? 0);
$monto = floatval($_POST['monto'] ?? 0);
$forma_pago = $_POST['forma_pago'] ?? 'Efectivo';
$detalles = $_POST['detalles'] ?? '';

if (!$cliente_id || $monto <= 0) {
    echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    // Validar que el cliente existe y es rol 5
    $stmtUser = $pdo->prepare("SELECT total_pagar FROM users WHERE id = ? AND role = 5");
    $stmtUser->execute([$cliente_id]);
    $user = $stmtUser->fetch();
    if (!$user) throw new Exception('Cliente no válido');
    
    $saldoActual = floatval($user['total_pagar']);
    $nuevoSaldo = $saldoActual - $monto;
    
    // Procesar comprobante si se subió
    $comprobante_ruta = null;
    if (isset($_FILES['comprobante']) && $_FILES['comprobante']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/comprobantes/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
        $extension = pathinfo($_FILES['comprobante']['name'], PATHINFO_EXTENSION);
        $nombreArchivo = 'abono_' . time() . '_' . uniqid() . '.' . $extension;
        $rutaCompleta = $uploadDir . $nombreArchivo;
        if (move_uploaded_file($_FILES['comprobante']['tmp_name'], $rutaCompleta)) {
            $comprobante_ruta = 'uploads/comprobantes/' . $nombreArchivo;
        } else {
            throw new Exception('Error al guardar el comprobante');
        }
    } elseif (in_array($forma_pago, ['Transferencia', 'Depósito'])) {
        throw new Exception('Para transferencia o depósito es obligatorio subir un comprobante');
    }
    
    // Insertar en historial_clientesn
    $descripcion = "Abono registrado: $$monto - $detalles";
    $stmtHist = $pdo->prepare("INSERT INTO historial_clientesn 
        (cliente_id, fecha, concepto, detalles, forma_pago, tipo_operacion, 
         costo_total, costo_total_str, saldo_calculado, estado, comprobante)
        VALUES (?, NOW(), 'ABONO', ?, ?, 'abono', 
                ?, ?, ?, 'aprobado', ?)");
    $stmtHist->execute([
        $cliente_id,
        $descripcion,
        $forma_pago,
        -$monto,
        number_format($monto, 2),
        $nuevoSaldo,
        $comprobante_ruta
    ]);
    
    // Actualizar users.total_pagar
    $stmtUpd = $pdo->prepare("UPDATE users SET total_pagar = ? WHERE id = ?");
    $stmtUpd->execute([$nuevoSaldo, $cliente_id]);
    
    $pdo->commit();
    echo json_encode(['success' => true, 'nuevo_saldo' => $nuevoSaldo]);
} catch(Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>