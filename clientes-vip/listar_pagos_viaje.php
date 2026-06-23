<?php
header('Access-Control-Allow-Origin: http://localhost:4200');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../config.php';

$cliente_id = isset($_GET['cliente_id']) ? (int)$_GET['cliente_id'] : 0;

if (!$cliente_id) {
    echo json_encode(['error' => 'Falta cliente_id']);
    exit;
}

try {
    // Obtener todos los pagos consolidados (viaje_id IS NULL y pedidos_ids no vacío)
    $sql = "SELECT id, monto AS monto_total, fecha_pago, forma_pago, observaciones, sucursal, pedidos_ids, comprobante_ruta, created_at
            FROM pagos_viaje
            WHERE viaje_id IS NULL AND pedidos_ids IS NOT NULL
            ORDER BY fecha_pago DESC, created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $todos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $pagos_cliente = [];
    foreach ($todos as $pago) {
        $ids = json_decode($pago['pedidos_ids'], true);
        if (empty($ids) || !is_array($ids)) continue;
        
        // Verificar que al menos uno de los pedidos pertenezca al cliente
        // (asumimos que todos los pedidos son del mismo cliente porque así se crearon)
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $checkSql = "SELECT COUNT(*) FROM viajes_vip WHERE id IN ($placeholders) AND cliente_id = ? AND tipo = 2";
        $checkStmt = $pdo->prepare($checkSql);
        $params = array_merge($ids, [$cliente_id]);
        $checkStmt->execute($params);
        $count = (int)$checkStmt->fetchColumn();
        
        if ($count === count($ids)) {
            $pago['monto_total'] = (float)$pago['monto_total'];
            $pago['pedidos_ids'] = implode(', ', $ids); // para mostrar en la vista
            $pagos_cliente[] = $pago;
        }
    }
    
    echo json_encode($pagos_cliente);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>