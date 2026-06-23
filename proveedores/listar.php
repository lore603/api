<?php
require_once '../config.php';
header('Content-Type: application/json');

try {
    $stmt = $pdo->query("SELECT id, nombre, gmail, telefono, total_pagar, concepto, detalles, forma_pago FROM proveedores ORDER BY id DESC");
    $proveedores = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($proveedores);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al listar proveedores: ' . $e->getMessage()]);
}
?>