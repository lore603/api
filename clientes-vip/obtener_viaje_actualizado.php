<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
require_once '../config.php';

$viaje_id = isset($_GET['viaje_id']) ? (int)$_GET['viaje_id'] : 0;

if (!$viaje_id) {
    echo json_encode(['error' => 'ID no proporcionado']);
    exit;
}

try {
    $sql = "SELECT 
                v.id,
                v.numero_viaje,
                v.kilos,
                v.costo_compra,
                v.precio_venta,
                v.total_costo,
                v.total_venta,
                v.ganancia,
                v.saldo_pendiente,
                v.estado,
                COALESCE(SUM(g.monto), 0) as total_gastos,
                COALESCE(SUM(p.monto), 0) as total_abonado
            FROM viajes_vip v
            LEFT JOIN gastos_extra g ON v.id = g.viaje_id
            LEFT JOIN pagos_viaje p ON v.id = p.viaje_id
            WHERE v.id = :viaje_id
            GROUP BY v.id";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':viaje_id' => $viaje_id]);
    $viaje = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($viaje) {
        $viaje['kilos'] = (float)$viaje['kilos'];
        $viaje['costo_compra'] = (float)$viaje['costo_compra'];
        $viaje['precio_venta'] = (float)$viaje['precio_venta'];
        $viaje['total_costo'] = (float)$viaje['total_costo'];
        $viaje['total_venta'] = (float)$viaje['total_venta'];
        $viaje['ganancia'] = (float)$viaje['ganancia'];
        $viaje['saldo_pendiente'] = (float)$viaje['saldo_pendiente'];
        $viaje['total_gastos'] = (float)$viaje['total_gastos'];
        $viaje['total_abonado'] = (float)$viaje['total_abonado'];
        
        echo json_encode($viaje);
    } else {
        echo json_encode(['error' => 'Viaje no encontrado']);
    }
    
} catch (PDOException $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>