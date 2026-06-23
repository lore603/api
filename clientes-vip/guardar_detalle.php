<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: http://localhost:4200');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../config.php';

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
    exit();
}

// Determinar los IDs de viaje (individual o múltiple)
$viajes_ids = [];
if (isset($input['viaje_id']) && $input['viaje_id'] > 0) {
    $viajes_ids = [(int)$input['viaje_id']];
} elseif (isset($input['viajes_ids']) && is_array($input['viajes_ids'])) {
    $viajes_ids = array_map('intval', $input['viajes_ids']);
    $viajes_ids = array_filter($viajes_ids);
}

if (empty($viajes_ids)) {
    echo json_encode(['success' => false, 'error' => 'ID de viaje(s) inválido']);
    exit();
}

try {
    $pdo->beginTransaction();

    $detalles = $input['detalles'] ?? [];
    $transporte = $input['transporte'] ?? [];
    $chofer = trim($transporte['chofer'] ?? '');
    $placa  = trim($transporte['placa'] ?? '');
    $telefono = trim($transporte['telefono'] ?? '');

    foreach ($viajes_ids as $viaje_id) {
        // Limpiar datos previos del viaje
        $pdo->prepare("DELETE FROM detalle_pinas_viaje WHERE viaje_id = ?")->execute([$viaje_id]);
        $pdo->prepare("DELETE FROM transporte_viaje WHERE viaje_id = ?")->execute([$viaje_id]);

        // Insertar detalle de piñas
        if (!empty($detalles)) {
            $stmt = $pdo->prepare("INSERT INTO detalle_pinas_viaje 
                (viaje_id, concepto, cantidad, alto, ancho, filas, promedios_array) 
                VALUES (?, ?, ?, ?, ?, ?, ?)");
            foreach ($detalles as $fila) {
                $concepto = trim($fila['concepto'] ?? '');
                $cantidad = isset($fila['cantidad']) ? floatval($fila['cantidad']) : 0;
                $alto = isset($fila['alto']) ? floatval($fila['alto']) : null;
                $ancho = isset($fila['ancho']) ? floatval($fila['ancho']) : null;
                $filas = isset($fila['filas']) ? intval($fila['filas']) : null;
                
                $promedios_array = null;
                if (isset($fila['promedios_array'])) {
                    if (is_array($fila['promedios_array'])) {
                        $promedios_array = json_encode($fila['promedios_array']);
                    } elseif (is_string($fila['promedios_array'])) {
                        json_decode($fila['promedios_array']);
                        if (json_last_error() === JSON_ERROR_NONE) {
                            $promedios_array = $fila['promedios_array'];
                        }
                    }
                }
                
                if ($concepto !== '' || $cantidad > 0) {
                    $stmt->execute([$viaje_id, $concepto, $cantidad, $alto, $ancho, $filas, $promedios_array]);
                }
            }
        }

        // Insertar transporte
        if ($chofer !== '' || $placa !== '' || $telefono !== '') {
            $stmt = $pdo->prepare("INSERT INTO transporte_viaje (viaje_id, chofer, placa, telefono) VALUES (?, ?, ?, ?)");
            $stmt->execute([$viaje_id, $chofer, $placa, $telefono]);
        }
    }

    $pdo->commit();

    $ids_str = implode(',', $viajes_ids);
    echo json_encode(['success' => true, 'message' => 'Detalles guardados correctamente', 'ids' => $ids_str]);

} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => 'Error al guardar: ' . $e->getMessage()]);
}
?>