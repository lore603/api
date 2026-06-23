<?php
require_once '../config.php';
$cliente_id = intval($_GET['cliente_id'] ?? 0);
$pedido_id = intval($_GET['pedido_id'] ?? 0);

try {
    if ($cliente_id) {
        $stmt = $pdo->prepare("SELECT * FROM solicitudes_abono WHERE cliente_id = ? ORDER BY fecha_solicitud DESC");
        $stmt->execute([$cliente_id]);
    } elseif ($pedido_id) {
        $stmt = $pdo->prepare("SELECT * FROM solicitudes_abono WHERE pedido_id = ? ORDER BY fecha_solicitud DESC");
        $stmt->execute([$pedido_id]);
    } else {
        throw new Exception('Falta cliente_id o pedido_id');
    }
    $abonos = $stmt->fetchAll();
    echo json_encode(['success' => true, 'abonos' => $abonos]);
} catch(Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>