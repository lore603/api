<?php
require_once '../config.php';
header('Content-Type: application/json');

$id = $_GET['id'] ?? 0;
if (!$id) {
    http_response_code(400);
    echo json_encode(['error' => 'ID de cliente requerido']);
    exit;
}

try {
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
        ORDER BY fecha DESC, id DESC");
    $stmt->execute([$id]);
    $historial = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['historial' => $historial]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>