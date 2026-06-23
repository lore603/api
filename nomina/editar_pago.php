<?php
require_once '../config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $pago_id = intval($input['pago_id'] ?? 0);
    $nueva_semana_id = trim($input['nueva_semana_id'] ?? '');

    if (!$pago_id || !$nueva_semana_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Datos incompletos']);
        exit;
    }

    // Validar formato de fecha YYYY-MM-DD
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nueva_semana_id)) {
        http_response_code(400);
        echo json_encode(['error' => 'Formato de fecha inválido']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE pagos_prestamos SET semana_id = ? WHERE id = ?");
        $stmt->execute([$nueva_semana_id, $pago_id]);

        if ($stmt->rowCount() > 0) {
            echo json_encode(['success' => true, 'message' => 'Fecha actualizada']);
        } else {
            // Puede que el registro no exista o la fecha sea la misma
            echo json_encode(['success' => true, 'message' => 'No se requirieron cambios']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Error en la base de datos: ' . $e->getMessage()]);
    }
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
}