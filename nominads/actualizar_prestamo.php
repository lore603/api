<?php
require_once '../config.php';
require_once '../auth_check.php'; // Asegura que exista sesión y rol

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

// Verificar autenticación
session_start();
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'No autenticado']);
    exit;
}

$current_user_id = $_SESSION['user_id'];
$current_user_role = $_SESSION['role'] ?? '';
$current_user_sucursal = $_SESSION['sucursal'] ?? '';

$current_user_role = $_SESSION['role'] ?? '';
if (!in_array($current_user_role, ['1', '2', '7'])) {
    http_response_code(403);
    echo json_encode(['error' => 'No tienes permiso']);
    exit;
}
// Obtener datos de entrada
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos inválidos']);
    exit;
}

$id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT);
$nuevoEstadoAV = trim($input['estado'] ?? '');
$comentario = trim($input['admin_comentario'] ?? '');

// Validar ID
if (!$id || $id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID de préstamo inválido']);
    exit;
}

// Validar estado permitido
$estadosPermitidos = ['aprobado', 'rechazado'];
if (!in_array($nuevoEstadoAV, $estadosPermitidos)) {
    http_response_code(400);
    echo json_encode(['error' => 'Estado no válido. Debe ser "aprobado" o "rechazado"']);
    exit;
}

try {
    // Verificar que el préstamo existe y pertenece a un trabajador de la sucursal correspondiente
    $stmt_check = $pdo->prepare("
        SELECT p.id, u.sucursal 
        FROM prestamos p
        INNER JOIN users u ON p.user_id = u.id
        WHERE p.id = ?
    ");
    $stmt_check->execute([$id]);
    $prestamo = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if (!$prestamo) {
        http_response_code(404);
        echo json_encode(['error' => 'Préstamo no encontrado']);
        exit;
    }

    $sucursal_prestamo = $prestamo['sucursal'];

    // Si el usuario no es administrador (rol 1), debe pertenecer a la misma sucursal
    if ($current_user_role !== '1' && $current_user_sucursal !== $sucursal_prestamo) {
        http_response_code(403);
        echo json_encode(['error' => 'No puedes modificar préstamos de otra sucursal']);
        exit;
    }

    // Actualizar el préstamo
    $stmt = $pdo->prepare("UPDATE prestamos SET estado_AV = ?, admin_comentario = ? WHERE id = ?");
    $stmt->execute([$nuevoEstadoAV, $comentario, $id]);

    echo json_encode(['success' => true, 'message' => 'Préstamo actualizado correctamente']);
} catch (PDOException $e) {
    error_log("Error en actualizar_prestamo.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error en la base de datos: ' . $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>