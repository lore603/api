<?php
require_once '../config.php';
header('Content-Type: application/json');

try {
    $stmt = $pdo->query("SELECT * FROM contratos ORDER BY created_at DESC");
    $contratos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($contratos as &$c) {
        $stmt2 = $pdo->prepare("SELECT id, fecha_pago as fecha, monto, estado FROM pagos_contratos WHERE contrato_id = ?");
        $stmt2->execute([$c['id']]);
        $c['pagos'] = $stmt2->fetchAll(PDO::FETCH_ASSOC);
    }
    
    echo json_encode($contratos);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>