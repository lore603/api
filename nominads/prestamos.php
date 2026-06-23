<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') exit(0);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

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
if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'No se recibió JSON válido']);
    exit;
}

$userId = filter_var($input['user_id'] ?? 0, FILTER_VALIDATE_INT);
$montoTotal = filter_var($input['monto_total'] ?? 0, FILTER_VALIDATE_FLOAT);
$semanas = filter_var($input['semanas'] ?? 0, FILTER_VALIDATE_INT);
$motivo = trim($input['motivo'] ?? '');
$semanaInicio = trim($input['semana_inicio'] ?? '');

if (!$userId || $montoTotal <= 0 || $semanas <= 0) {
    echo json_encode(['error' => 'Datos inválidos: user_id, monto_total y semanas son requeridos y deben ser positivos']);
    exit;
}

try {
    // Verificar que el trabajador existe, es rol 3, y está activo
    $stmtCheck = $pdo->prepare("SELECT id, sucursal, activo FROM users WHERE id = ? AND role = 3");
    $stmtCheck->execute([$userId]);
    $worker = $stmtCheck->fetch(PDO::FETCH_ASSOC);
    if (!$worker) {
        echo json_encode(['error' => 'Trabajador no encontrado o no tiene rol de trabajador']);
        exit;
    }
    if ($worker['activo'] != 1) {
        echo json_encode(['error' => 'El trabajador está inactivo. No se pueden registrar préstamos.']);
        exit;
    }

    // Validar permisos de sucursal
    if (!in_array($current_user_role, ['1', '7']) && $worker['sucursal'] !== $current_user_sucursal) {
        http_response_code(403);
        echo json_encode(['error' => 'No puedes registrar préstamos para trabajadores de otra sucursal']);
        exit;
    }

    // Determinar semana de inicio (lunes)
    if (empty($semanaInicio) || !strtotime($semanaInicio)) {
        $semanaInicio = date('Y-m-d', strtotime('monday this week'));
    } else {
        $timestamp = strtotime($semanaInicio);
        if (date('N', $timestamp) != 1) {
            $semanaInicio = date('Y-m-d', strtotime('last monday', $timestamp));
        }
    }

    $montoPorSemana = $montoTotal / $semanas;

    // Insertar préstamo (columna semanas_pago)
    $stmt = $pdo->prepare("INSERT INTO prestamos (user_id, monto_total, semanas_pago, motivo, estado_AV, created_at) VALUES (?, ?, ?, ?, 'aprobado', NOW())");
    $stmt->execute([$userId, $montoTotal, $semanas, $motivo]);
    $prestamoId = $pdo->lastInsertId();

    // Insertar pagos semanales
    for ($i = 0; $i < $semanas; $i++) {
        $semanaId = date('Y-m-d', strtotime("+$i weeks", strtotime($semanaInicio)));
        $stmtPago = $pdo->prepare("INSERT INTO pagos_prestamos (prestamo_id, semana_id, monto, pagado) VALUES (?, ?, ?, 0)");
        $stmtPago->execute([$prestamoId, $semanaId, $montoPorSemana]);
    }

    echo json_encode(['success' => true, 'message' => 'Préstamo registrado correctamente', 'prestamoId' => $prestamoId]);
} catch (PDOException $e) {
    error_log("Error en prestamos.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error en la base de datos: ' . $e->getMessage()]);
}
?>