<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: http://localhost:4200');

require_once __DIR__ . '/../config.php';

$viaje_id = isset($_GET['viaje_id']) ? intval($_GET['viaje_id']) : 0;
if (!$viaje_id) {
    echo json_encode(['success' => false, 'error' => 'ID de viaje requerido']);
    exit();
}

try {
    // Obtener detalle de piñas
    $stmt = $pdo->prepare("SELECT concepto, cantidad, alto, ancho, filas, promedios_array FROM detalle_pinas_viaje WHERE viaje_id = ?");
    $stmt->execute([$viaje_id]);
    $detalles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Decodificar promedios_array de JSON a array
    foreach ($detalles as &$d) {
        if ($d['promedios_array']) {
            $d['promedios_array'] = json_decode($d['promedios_array'], true);
        } else {
            $d['promedios_array'] = null;
        }
    }
    
    // Obtener transporte
    $stmt = $pdo->prepare("SELECT chofer, placa, telefono FROM transporte_viaje WHERE viaje_id = ?");
    $stmt->execute([$viaje_id]);
    $transporte = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'detalles' => $detalles,
        'transporte' => $transporte ?: null
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>