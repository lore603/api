<?php
// Desactivar cualquier salida HTML de errores
error_reporting(0);
ini_set('display_errors', 0);

header('Access-Control-Allow-Origin: http://localhost:4200');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../config.php';

$cliente_id = isset($_GET['cliente_id']) ? (int)$_GET['cliente_id'] : 0;
$tipo = isset($_GET['tipo']) ? (int)$_GET['tipo'] : 0;

// Respuesta por defecto (array vacío)
$viajes = [];

if ($cliente_id <= 0) {
    echo json_encode(['error' => 'ID de cliente no válido']);
    exit;
}

try {
    // Determinar ordenamiento
    $orden = "ORDER BY id DESC";
    $stmtCheck = $pdo->query("SHOW COLUMNS FROM viajes_vip LIKE 'fecha_viaje'");
    if ($stmtCheck->rowCount() > 0) {
        $orden = "ORDER BY fecha_viaje DESC, id DESC";
    } else {
        // Usar numero_viaje (formato "dd/mm/aaaa HH:MM")
        $orden = "ORDER BY STR_TO_DATE(LEFT(numero_viaje, 10), '%d/%m/%Y') DESC, 
                         STR_TO_DATE(SUBSTRING(numero_viaje, 12, 5), '%H:%i') DESC, 
                         id DESC";
    }

    $sql = "SELECT * FROM viajes_vip WHERE cliente_id = :cliente AND tipo = :tipo $orden";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':cliente' => $cliente_id, ':tipo' => $tipo]);
    $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Forzar conversión a números
    foreach ($resultados as $fila) {
        $fila['kilos'] = (float)$fila['kilos'];
        $fila['costo_compra'] = (float)$fila['costo_compra'];
        $fila['precio_venta'] = (float)$fila['precio_venta'];
        $fila['total_costo'] = (float)$fila['total_costo'];
        $fila['total_venta'] = (float)$fila['total_venta'];
        $fila['ganancia'] = (float)$fila['ganancia'];
        $fila['saldo_pendiente'] = (float)$fila['saldo_pendiente'];
        $viajes[] = $fila;
    }
} catch (Exception $e) {
    // No imprimir errores en pantalla, solo devolver array vacío con mensaje opcional
    $viajes = ['error' => $e->getMessage()];
}

// Siempre devuelve JSON (array o string de error)
echo json_encode($viajes);
?>