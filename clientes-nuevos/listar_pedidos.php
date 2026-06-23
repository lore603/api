<?php
require_once '../config.php';

$user_id = intval($_GET['user_id'] ?? 0);
if (!$user_id) {
    echo json_encode(['success' => false, 'error' => 'user_id requerido']);
    exit;
}

try {
    // Primero obtenemos el role del usuario (una sola consulta)
    $stmtRole = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmtRole->execute([$user_id]);
    $user = $stmtRole->fetch();
    $esRegular = ($user && $user['role'] == 4);
    
    // Luego los pedidos (sin JOIN, más rápido)
    $stmt = $pdo->prepare("SELECT * FROM pedidos_clientes WHERE user_id = :user_id ORDER BY created_at DESC");
    $stmt->execute([':user_id' => $user_id]);
    $pedidos = $stmt->fetchAll();
    
    // Agregar la bandera 'convertido'
    foreach ($pedidos as &$p) {
        $p['convertido'] = $esRegular;
    }
    
    echo json_encode(['success' => true, 'pedidos' => $pedidos]);
} catch(PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>