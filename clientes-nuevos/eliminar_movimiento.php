<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once '../config.php';

$input = file_get_contents('php://input');
$data = json_decode($input, true);
$cliente_id = intval($data['cliente_id'] ?? 0);
$movimiento_id = intval($data['movimiento_id'] ?? 0);

if (!$cliente_id || !$movimiento_id) {
    echo json_encode(['success' => false, 'error' => 'Faltan parámetros: cliente_id o movimiento_id']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Verificar existencia del movimiento
    $stmtCheck = $pdo->prepare("SELECT id, costo_total FROM historial_clientesn WHERE id = ? AND cliente_id = ?");
    $stmtCheck->execute([$movimiento_id, $cliente_id]);
    if ($stmtCheck->rowCount() == 0) {
        throw new Exception('Movimiento no encontrado o no pertenece al cliente');
    }

    // Eliminar movimiento
    $stmtDel = $pdo->prepare("DELETE FROM historial_clientesn WHERE id = ?");
    $stmtDel->execute([$movimiento_id]);

    // Recalcular saldos posteriores
    $stmtSaldos = $pdo->prepare("SELECT id, costo_total FROM historial_clientesn WHERE cliente_id = ? ORDER BY fecha, id");
    $stmtSaldos->execute([$cliente_id]);
    $nuevoSaldo = 0;
    while ($row = $stmtSaldos->fetch(PDO::FETCH_ASSOC)) {
        $nuevoSaldo += floatval($row['costo_total']);
        $stmtUpd = $pdo->prepare("UPDATE historial_clientesn SET saldo_calculado = ? WHERE id = ?");
        $stmtUpd->execute([$nuevoSaldo, $row['id']]);
    }

    // Actualizar users.total_pagar
    $stmtUser = $pdo->prepare("UPDATE users SET total_pagar = ? WHERE id = ?");
    $stmtUser->execute([$nuevoSaldo, $cliente_id]);

    $pdo->commit();
    echo json_encode(['success' => true, 'nuevo_saldo' => $nuevoSaldo]);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>