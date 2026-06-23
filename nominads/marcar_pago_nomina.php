<?php
require_once '../config.php';
header('Content-Type: application/json');

// Verificar autenticación
session_start();
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'No autenticado']);
    exit;
}

$current_user_role = $_SESSION['role'] ?? '';
$current_user_sucursal = $_SESSION['sucursal'] ?? '';

$current_user_role = $_SESSION['role'] ?? '';
if (!in_array($current_user_role, ['1', '2', '7'])) {
    http_response_code(403);
    echo json_encode(['error' => 'No tienes permiso']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$user_id = filter_var($input['user_id'] ?? 0, FILTER_VALIDATE_INT);
$semana = trim($input['semana'] ?? '');
$monto = filter_var($input['monto'] ?? 0, FILTER_VALIDATE_FLOAT);

if (!$user_id || !$semana || $monto <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos incompletos o inválidos (user_id, semana, monto requeridos)']);
    exit;
}

try {
    // Verificar que el trabajador existe, es rol 3, y obtener su sucursal
    $stmt_check = $pdo->prepare("SELECT id, sucursal FROM users WHERE id = ? AND role = 3");
    $stmt_check->execute([$user_id]);
    $worker = $stmt_check->fetch(PDO::FETCH_ASSOC);
    if (!$worker) {
        http_response_code(404);
        echo json_encode(['error' => 'Trabajador no encontrado']);
        exit;
    }

    // Validar sucursal para usuarios no administradores
    if ($current_user_role !== '1' && $worker['sucursal'] !== $current_user_sucursal) {
        http_response_code(403);
        echo json_encode(['error' => 'No puedes registrar pagos de trabajadores de otra sucursal']);
        exit;
    }

    // Verificar si ya existe un pago registrado para ese trabajador y semana
    $stmt_dup = $pdo->prepare("SELECT id FROM pagos_nomina WHERE empleado_id = ? AND semana = ?");
    $stmt_dup->execute([$user_id, $semana]);
    if ($stmt_dup->fetch()) {
        http_response_code(409); // Conflicto
        echo json_encode(['error' => 'Ya existe un pago registrado para este trabajador en esta semana']);
        exit;
    }

    // Registrar el pago
    $stmt = $pdo->prepare("
        INSERT INTO pagos_nomina (empleado_id, semana, monto, fecha_pago, concepto)
        VALUES (?, ?, ?, NOW(), 'Pago de nómina')
    ");
    $stmt->execute([$user_id, $semana, $monto]);

    echo json_encode(['success' => true, 'message' => 'Pago registrado correctamente']);
} catch (PDOException $e) {
    error_log("Error en registrar_pago_nomina.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error en la base de datos']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>