<?php
header('Access-Control-Allow-Origin: http://localhost:4200');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../config.php';

$viaje_id = isset($_GET['viaje_id']) ? (int)$_GET['viaje_id'] : 0;

if (!$viaje_id) {
    echo json_encode([]);
    exit;
}

try {
    $sql = "SELECT id, viaje_id, monto, fecha_pago, forma_pago, observaciones, created_at 
            FROM pagos_viaje 
            WHERE viaje_id = :viaje_id 
            ORDER BY fecha_pago DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':viaje_id' => $viaje_id]);
    $abonos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($abonos as &$a) {
        $a['monto'] = (float)$a['monto'];
    }
    
    echo json_encode($abonos);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>