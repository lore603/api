<?php
header('Access-Control-Allow-Origin: http://localhost:4200');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../config.php';  // ✅ Ruta corregida

$viaje_id = isset($_GET['viaje_id']) ? (int)$_GET['viaje_id'] : 0;

if (!$viaje_id) {
    echo json_encode([]);
    exit;
}

try {
    // Verificar si la tabla existe
    $check = $pdo->query("SHOW TABLES LIKE 'gastos_extra'");
    if ($check->rowCount() == 0) {
        echo json_encode(['error' => 'La tabla gastos_extra no existe. Ejecuta CREATE TABLE']);
        exit;
    }
    
    $sql = "SELECT id, concepto, monto, fecha FROM gastos_extra WHERE viaje_id = :viaje_id ORDER BY fecha DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':viaje_id' => $viaje_id]);
    $gastos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($gastos as &$g) {
        $g['monto'] = (float)$g['monto'];
    }
    
    echo json_encode($gastos);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>