<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') exit(0);

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // Listar todos los permisos (para admin)
    try {
        $stmt = $pdo->prepare("
            SELECT p.*, u.name as user_name 
            FROM permisos p
            JOIN users u ON p.user_id = u.id
            ORDER BY p.created_at DESC
        ");
        $stmt->execute();
        $permisos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($permisos);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
} 
elseif ($method === 'POST') {
    // Actualizar estado de un permiso
    $input = json_decode(file_get_contents('php://input'), true);
    $id = $input['id'] ?? 0;
    $estado = $input['estado'] ?? '';
    $comentario = $input['admin_comentario'] ?? '';

    if (!$id || !in_array($estado, ['aprobado', 'rechazado'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Datos inválidos']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE permisos SET estado = ?, admin_comentario = ? WHERE id = ?");
        $stmt->execute([$estado, $comentario, $id]);
        echo json_encode(['success' => true, 'message' => 'Permiso actualizado']);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
}
?>