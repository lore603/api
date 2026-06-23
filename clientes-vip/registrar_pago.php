<?php
header('Access-Control-Allow-Origin: http://localhost:4200');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../config.php';

try {
    // Determinar si es FormData (para archivo) o JSON
    $isFormData = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') !== false;
    
    if ($isFormData) {
        // ===================== PAGO CONSOLIDADO DE PEDIDOS =====================
        $cliente_id = (int)($_POST['cliente_id'] ?? 0);
        $monto_total = (float)($_POST['monto_total'] ?? 0);
        $forma_pago = trim($_POST['forma_pago'] ?? 'Efectivo');
        $observaciones = trim($_POST['observaciones'] ?? '');
        $pedidos_ids = json_decode($_POST['pedidos_ids'] ?? '[]', true);
        $sucursal = trim($_POST['sucursal'] ?? '');
        
        if (!$cliente_id || $monto_total <= 0 || empty($pedidos_ids)) {
            throw new Exception('Datos incompletos para pago consolidado');
        }
        
        // Validar que los pedidos existan, pertenezcan al cliente y sumen el monto
        $placeholders = implode(',', array_fill(0, count($pedidos_ids), '?'));
        $sql = "SELECT id, saldo_pendiente FROM viajes_vip WHERE id IN ($placeholders) AND cliente_id = ? AND tipo = 2";
        $stmt = $pdo->prepare($sql);
        $params = array_merge($pedidos_ids, [$cliente_id]);
        $stmt->execute($params);
        $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (count($pedidos) !== count($pedidos_ids)) {
            throw new Exception('Uno o más pedidos no existen o no pertenecen al cliente');
        }
        
        $total_saldos = array_sum(array_column($pedidos, 'saldo_pendiente'));
        if (abs($total_saldos - $monto_total) > 0.01) {
            throw new Exception('El monto total no coincide con la suma de los saldos pendientes');
        }
        
        // Guardar comprobante
        if (!isset($_FILES['comprobante']) || $_FILES['comprobante']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Debe adjuntar el comprobante de pago');
        }
        $upload_dir = '../uploads/comprobantes_pedidos/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        $file = $_FILES['comprobante'];
        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = 'pago_' . time() . '_' . uniqid() . '.' . $ext;
        $filepath = $upload_dir . $filename;
        if (!move_uploaded_file($file['tmp_name'], $filepath)) {
            throw new Exception('No se pudo guardar el comprobante');
        }
        $comprobante_ruta = 'uploads/comprobantes_pedidos/' . $filename;
        
        $pdo->beginTransaction();
        
        // Insertar pago consolidado (viaje_id = NULL)
        $sqlInsert = "INSERT INTO pagos_viaje (viaje_id, monto, fecha_pago, forma_pago, observaciones, sucursal, pedidos_ids, comprobante_ruta)
                      VALUES (NULL, :monto, NOW(), :forma_pago, :observaciones, :sucursal, :pedidos_ids, :comprobante_ruta)";
        $stmt = $pdo->prepare($sqlInsert);
        $stmt->execute([
            ':monto' => $monto_total,
            ':forma_pago' => $forma_pago,
            ':observaciones' => $observaciones,
            ':sucursal' => $sucursal,
            ':pedidos_ids' => json_encode($pedidos_ids),
            ':comprobante_ruta' => $comprobante_ruta
        ]);
        $pago_id = $pdo->lastInsertId();
        
        // Actualizar cada pedido: saldo = 0, estado = 'pagado'
        foreach ($pedidos_ids as $id) {
            $stmtUpd = $pdo->prepare("UPDATE viajes_vip SET saldo_pendiente = 0, estado = 'pagado' WHERE id = ?");
            $stmtUpd->execute([$id]);
        }
        
        // Recalcular total_pagar del cliente
        $sqlTotal = "SELECT COALESCE(SUM(saldo_pendiente), 0) FROM viajes_vip WHERE cliente_id = ?";
        $stmtTotal = $pdo->prepare($sqlTotal);
        $stmtTotal->execute([$cliente_id]);
        $nuevo_total = (float)$stmtTotal->fetchColumn();
        
        $sqlUpdUser = "UPDATE users SET total_pagar = ? WHERE id = ?";
        $stmtUpdUser = $pdo->prepare($sqlUpdUser);
        $stmtUpdUser->execute([$nuevo_total, $cliente_id]);
        
        $pdo->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Pago consolidado registrado correctamente',
            'pago_id' => $pago_id,
            'nuevo_total_pagar' => $nuevo_total
        ]);
        
    } else {
        // ===================== ABONO INDIVIDUAL (VIAJE O PEDIDO) =====================
        $data = json_decode(file_get_contents('php://input'), true);
        $viaje_id = (int)($data['viaje_id'] ?? 0);
        $monto = (float)($data['monto'] ?? 0);
        $forma_pago = trim($data['forma_pago'] ?? 'Efectivo');
        $observaciones = trim($data['observaciones'] ?? '');
        $sucursal = trim($data['sucursal'] ?? '');
        
        if ($viaje_id <= 0 || $monto <= 0) {
            throw new Exception('Datos inválidos para abono individual');
        }
        
        $pdo->beginTransaction();
        
        // Obtener datos del movimiento (puede ser viaje o pedido)
        $sql = "SELECT cliente_id, saldo_pendiente, total_venta FROM viajes_vip WHERE id = :viaje_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':viaje_id' => $viaje_id]);
        $viaje = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$viaje) throw new Exception('Movimiento no encontrado');
        if ($monto > $viaje['saldo_pendiente']) {
            throw new Exception('El abono no puede superar el saldo pendiente');
        }
        
        // Insertar abono en pagos_viaje
        $sqlInsert = "INSERT INTO pagos_viaje (viaje_id, monto, fecha_pago, forma_pago, observaciones, sucursal)
                      VALUES (:viaje_id, :monto, NOW(), :forma_pago, :observaciones, :sucursal)";
        $stmtIns = $pdo->prepare($sqlInsert);
        $stmtIns->execute([
            ':viaje_id' => $viaje_id,
            ':monto' => $monto,
            ':forma_pago' => $forma_pago,
            ':observaciones' => $observaciones,
            ':sucursal' => $sucursal
        ]);
        
        // Calcular nuevo saldo y estado
        $nuevo_saldo = $viaje['saldo_pendiente'] - $monto;
        if ($nuevo_saldo <= 0) {
            $nuevo_saldo = 0;
            $estado = 'pagado';
        } elseif ($nuevo_saldo < $viaje['total_venta']) {
            $estado = 'parcial';
        } else {
            $estado = 'pendiente';
        }
        
        // Actualizar saldo y estado del movimiento
        $sqlUpd = "UPDATE viajes_vip SET saldo_pendiente = :saldo, estado = :estado WHERE id = :viaje_id";
        $stmtUpd = $pdo->prepare($sqlUpd);
        $stmtUpd->execute([':saldo' => $nuevo_saldo, ':estado' => $estado, ':viaje_id' => $viaje_id]);
        
        // Recalcular total_pagar del cliente
        $cliente_id = $viaje['cliente_id'];
        $sqlTotal = "SELECT COALESCE(SUM(saldo_pendiente), 0) FROM viajes_vip WHERE cliente_id = ?";
        $stmtTotal = $pdo->prepare($sqlTotal);
        $stmtTotal->execute([$cliente_id]);
        $nuevo_total = (float)$stmtTotal->fetchColumn();
        
        $sqlUpdUser = "UPDATE users SET total_pagar = ? WHERE id = ?";
        $stmtUpdUser = $pdo->prepare($sqlUpdUser);
        $stmtUpdUser->execute([$nuevo_total, $cliente_id]);
        
        $pdo->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Abono registrado correctamente',
            'nuevo_saldo_pendiente' => $nuevo_saldo,
            'nuevo_estado' => $estado,
            'nuevo_total_pagar' => $nuevo_total
        ]);
    }
    
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>