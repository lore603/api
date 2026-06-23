<?php
require_once '../config.php';
header('Content-Type: application/json');
session_start();

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'No autenticado']);
    exit;
}

$current_user_role = $_SESSION['role'] ?? '';
$current_user_sucursal = $_SESSION['sucursal'] ?? '';

if (!in_array($current_user_role, ['1', '2', '7'])) {
    http_response_code(403);
    echo json_encode(['error' => 'No tienes permiso']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$semana = $input['semana'] ?? '';
if (!$semana || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana)) {
    http_response_code(400);
    echo json_encode(['error' => 'Semana inválida']);
    exit;
}

try {
    // Obtener trabajadores según rol
    if (in_array($current_user_role, ['1', '7'])) {
        $stmt = $pdo->prepare("SELECT id, name, sucursal FROM users WHERE role = 3 AND activo = 1 ORDER BY name");
        $stmt->execute();
    } else {
        $stmt = $pdo->prepare("SELECT id, name, sucursal FROM users WHERE role = 3 AND activo = 1 AND sucursal = ? ORDER BY name");
        $stmt->execute([$current_user_sucursal]);
    }
    $trabajadores = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($trabajadores)) {
        echo json_encode(['success' => true, 'message' => 'No hay trabajadores activos, semana inicializada sin datos']);
        exit;
    }

    // Insertar registro en asistencias para cada trabajador (si no existe ya)
    $inserted = 0;
    foreach ($trabajadores as $trab) {
        $stmtCheck = $pdo->prepare("SELECT id FROM asistencias WHERE user_id = ? AND semana = ?");
        $stmtCheck->execute([$trab['id'], $semana]);
        if (!$stmtCheck->fetch()) {
            $stmtIns = $pdo->prepare("INSERT INTO asistencias (user_id, semana, faltas, aumento, notas, pago_por_dia, sucursal) VALUES (?, ?, '', 0, '', 350, ?)");
            $stmtIns->execute([$trab['id'], $semana, $trab['sucursal']]);
            $inserted++;
        }
    }

    echo json_encode(['success' => true, 'message' => "Semana inicializada con $inserted trabajadores"]);
} catch (PDOException $e) {
    error_log("Error en iniciar_semana.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error en la base de datos']);
}
?>