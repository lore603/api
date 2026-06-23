<?php
require_once '../config.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    http_response_code(400);
    echo json_encode(['error' => 'No data received']);
    exit;
}

$nombre = trim($data['nombre'] ?? '');
$gmail = trim($data['gmail'] ?? '');
$telefono = trim($data['telefono'] ?? '');
$total_pagar = floatval($data['total_pagar'] ?? 0);
$forma_pago = trim($data['forma_pago'] ?? 'Efectivo');
$concepto = trim($data['concepto'] ?? '');
$detalles = trim($data['detalles'] ?? '');
$kilos = floatval($data['kilos'] ?? 0);
$costo_por_kilo = floatval($data['costo_por_kilo'] ?? 0);

if (empty($nombre)) {
    http_response_code(400);
    echo json_encode(['error' => 'El nombre es obligatorio']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Insertar proveedor
    $stmt = $pdo->prepare("INSERT INTO proveedores (nombre, gmail, telefono, total_pagar, forma_pago, concepto, detalles) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$nombre, $gmail, $telefono, $total_pagar, $forma_pago, $concepto, $detalles]);
    $proveedor_id = $pdo->lastInsertId();

    // Insertar primer movimiento si se proporcionaron kilos y precio
    if ($kilos > 0 && $costo_por_kilo > 0) {
        $costo_total = $kilos * $costo_por_kilo;
        $costo_total_str = '$' . number_format($costo_total, 2);
        $saldo_calculado = $costo_total;
        $estado = $costo_total > 0 ? 'CON DEUDA' : 'SALDO A FAVOR';

        $stmt = $pdo->prepare("INSERT INTO historial_proveedores 
            (proveedor_id, fecha, concepto, detalles, forma_pago, tipo_operacion, kilos, costo_por_kilo, costo_total, costo_total_str, saldo_calculado, estado) 
            VALUES (?, NOW(), ?, ?, ?, 'COMPRA', ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $proveedor_id,
            $concepto,
            $detalles,
            $forma_pago,
            $kilos,
            $costo_por_kilo,
            $costo_total,
            $costo_total_str,
            $saldo_calculado,
            $estado
        ]);
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Proveedor registrado correctamente']);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Error al registrar: ' . $e->getMessage()]);
}
?>