<?php
header("Access-Control-Allow-Origin: http://localhost:4200");
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . '/../config.php';

$fecha = isset($_GET['fecha']) ? $_GET['fecha'] : '';
if (empty($fecha)) {
    echo json_encode([]);
    exit;
}

try {
    // Consulta sin filtrar por sucursal (asumimos que los deudores ya pertenecen a la sucursal correcta)
    $sql = "
        SELECT 
            m.id,
            m.fecha,
            m.deudor_id,
            d.nombre AS deudor_nombre,
            m.monto,
            m.viaje_id,
            m.detalles,
            FALSE as pagado
        FROM movimientos m
        INNER JOIN deudores d ON m.deudor_id = d.id
        WHERE m.concepto LIKE 'FIADO%' AND DATE(m.fecha) = :fecha
        ORDER BY m.fecha ASC, m.id ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':fecha' => $fecha]);
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($result);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'DB Error: ' . $e->getMessage()]);
}
?>