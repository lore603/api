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

try {
    // Obtener todos los usuarios con role = 6 (clientes VIP)
    $sql = "SELECT id, name as nombre, email as gmail, telefono, total_pagar, 
                   created_at, activo
            FROM users 
            WHERE role = 6
            ORDER BY name ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Asegurar tipos numéricos y campos adicionales que espera el frontend
    foreach ($clientes as &$c) {
        $c['id'] = (int)$c['id'];
        $c['total_pagar'] = (float)($c['total_pagar'] ?? 0);
        $c['concepto'] = 'VIP';
        $c['detalles'] = '';
        $c['forma_pago'] = 'Efectivo';
        // Si no existe 'gmail' o 'telefono' se deja vacío
        $c['gmail'] = $c['gmail'] ?? '';
        $c['telefono'] = $c['telefono'] ?? '';
    }

    echo json_encode($clientes);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>