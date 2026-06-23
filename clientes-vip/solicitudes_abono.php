<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: http://localhost:4200');
require_once __DIR__ . '/../config.php';  

$cliente_id = $_GET['cliente_id'] ?? 0;
if (!$cliente_id) {
    echo json_encode([]);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM solicitudes_abono WHERE cliente_id = ?");
    $stmt->execute([$cliente_id]);
    $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($resultados);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}