<?php
header('Content-Type: application/json');
require_once '../config.php';

$cliente_id = isset($_GET['cliente_id']) ? (int)$_GET['cliente_id'] : 0;

if (!$cliente_id) {
    echo json_encode([]);
    exit;
}

try {
    $sql = "SELECT id, fecha_viaje, saldo_pendiente 
            FROM viajes_vip 
            WHERE cliente_id = :cliente_id AND saldo_pendiente > 0 
            ORDER BY created_at ASC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':cliente_id' => $cliente_id]);
    
    $viajes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($viajes as &$viaje) {
        $viaje['saldo_pendiente'] = (float)$viaje['saldo_pendiente'];
    }
    
    echo json_encode($viajes);
    
} catch (PDOException $e) {
    echo json_encode([]);
}
?>