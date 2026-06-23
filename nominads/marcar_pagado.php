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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$pago_id = filter_var($input['pago_id'] ?? 0, FILTER_VALIDATE_INT);
$pagado = isset($input['pagado']) ? filter_var($input['pagado'], FILTER_VALIDATE_INT) : null;

if (!$pago_id || $pagado === null || !in_array($pagado, [0, 1])) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos incompletos o inválidos (pago_id y pagado[0/1] requeridos)']);
    exit;
}

try {
    // Verificar que el pago pertenezca a un trabajador de la sucursal correspondiente
    $stmt_check = $pdo->prepare("
        SELECT pp.id, u.sucursal 
        FROM pagos_prestamos pp
        JOIN prestamos p ON pp.prestamo_id = p.id
        JOIN users u ON p.user_id = u.id
        WHERE pp.id = ?
    ");
    $stmt_check->execute([$pago_id]);
    $pagoData = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if (!$pagoData) {
        http_response_code(404);
        echo json_encode(['error' => 'Pago no encontrado']);
        exit;
    }

    // Validar permiso de sucursal para usuarios no administradores
    if ($current_user_role !== '1' && $pagoData['sucursal'] !== $current_user_sucursal) {
        http_response_code(403);
        echo json_encode(['error' => 'No puedes modificar pagos de trabajadores de otra sucursal']);
        exit;
    }

    // Actualizar estado del pago
    $stmt = $pdo->prepare("UPDATE pagos_prestamos SET pagado = ? WHERE id = ?");
    $stmt->execute([$pagado, $pago_id]);

    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'message' => 'Estado de pago actualizado correctamente']);
    } else {
        // Si no hubo cambios (mismo estado) pero el registro existe, igual es éxito
        echo json_encode(['success' => true, 'message' => 'El pago ya estaba en ese estado']);
    }
} catch (PDOException $e) {
    error_log("Error en pagar_prestamo.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error en la base de datos']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>