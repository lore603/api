<?php
require_once '../config.php';

$limit = min(50, intval($_GET['limit'] ?? 20));
$offset = intval($_GET['offset'] ?? 0);
$search = trim($_GET['search'] ?? '');

try {
    $where = "u.role = 5 AND u.activo = 1";
    $params = [];
    if ($search !== '') {
        $where .= " AND (u.name LIKE :search OR u.email LIKE :search OR u.telefono LIKE :search)";
        $params[':search'] = "%$search%";
    }
    
    // Subconsulta COUNT es más rápida que LEFT JOIN + GROUP BY cuando hay muchos registros
    $sql = "SELECT u.id, u.name, u.email, u.telefono, u.created_at, u.total_pagar,
                   (SELECT COUNT(*) FROM pedidos_clientes WHERE user_id = u.id) as total_pedidos
            FROM users u
            WHERE $where
            ORDER BY u.created_at DESC
            LIMIT $limit OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->execute();
    $clientes = $stmt->fetchAll();
    
    // Contar total (para paginación)
    $countSql = "SELECT COUNT(*) FROM users u WHERE $where";
    $stmtCount = $pdo->prepare($countSql);
    foreach ($params as $k => $v) $stmtCount->bindValue($k, $v);
    $stmtCount->execute();
    $total = (int)$stmtCount->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'clientes' => $clientes,
        'total' => $total,
        'has_more' => ($offset + $limit) < $total
    ]);
} catch(PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>