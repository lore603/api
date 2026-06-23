<?php
require_once '../config.php';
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

// Obtener user_id de la petición (si existe)
$userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

try {
    // Construir consulta base
    $sql = "
        SELECT p.*, u.name as nombre, u.sucursal 
        FROM prestamos p
        JOIN users u ON p.user_id = u.id
        WHERE u.role = 3
    ";
    $params = [];

    // Filtrar por sucursal si no es administrador
    if ($current_user_role !== '1') {
        $sql .= " AND u.sucursal = ?";
        $params[] = $current_user_sucursal;
    }

    // Si se especifica un user_id, filtrar además por ese usuario
    if ($userId > 0) {
        // Verificar que el usuario tenga permisos para ver ese trabajador (si no es admin)
        if ($current_user_role !== '1') {
            $stmt_check = $pdo->prepare("SELECT sucursal FROM users WHERE id = ? AND role = 3");
            $stmt_check->execute([$userId]);
            $userData = $stmt_check->fetch(PDO::FETCH_ASSOC);
            if (!$userData || $userData['sucursal'] !== $current_user_sucursal) {
                http_response_code(403);
                echo json_encode(['error' => 'No tienes permiso para ver préstamos de este trabajador']);
                exit;
            }
        }
        $sql .= " AND p.user_id = ?";
        $params[] = $userId;
    }

    $sql .= " ORDER BY p.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $prestamos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $resultado = [];

    foreach ($prestamos as $p) {
        // Obtener pagos (usando la misma estructura que otros archivos)
        $stmt2 = $pdo->prepare("SELECT id, semana_id, monto, pagado FROM pagos_prestamos WHERE prestamo_id = ? ORDER BY semana_id");
        $stmt2->execute([$p['id']]);
        $pagos = $stmt2->fetchAll(PDO::FETCH_ASSOC);

        // Calcular estado de pago
        if (empty($pagos)) {
            $estadoPago = 'no pagado';
        } else {
            $totalPagados = 0;
            foreach ($pagos as $pago) {
                if ($pago['pagado']) $totalPagados++;
            }
            if ($totalPagados == count($pagos)) {
                $estadoPago = 'pagado';
            } elseif ($totalPagados > 0) {
                $estadoPago = 'pendiente';
            } else {
                $estadoPago = 'no pagado';
            }
        }

        // Asegurar el nombre de campo semanas (usar 'semanas' en lugar de 'semanas_pago')
        $semanas = isset($p['semanas']) ? intval($p['semanas']) : (isset($p['semanas_pago']) ? intval($p['semanas_pago']) : 0);

        $resultado[] = [
            'id' => $p['id'],
            'user_id' => $p['user_id'],
            'nombre' => $p['nombre'],
            'sucursal' => $p['sucursal'] ?? 'principal',
            'monto_total' => floatval($p['monto_total']),
            'semanas' => $semanas,   // unificado
            'semanas_pago' => $semanas, // por compatibilidad
            'motivo' => $p['motivo'] ?? '',
            'estado_AV' => $p['estado_AV'],
            'estado' => $estadoPago,
            'admin_comentario' => $p['admin_comentario'] ?? '',
            'created_at' => $p['created_at'],
            'pagos' => array_map(function($pg) {
                return [
                    'id' => $pg['id'],
                    'semana_id' => $pg['semana_id'],
                    'monto' => floatval($pg['monto']),
                    'pagado' => (bool)$pg['pagado']
                ];
            }, $pagos)
        ];
    }
    echo json_encode($resultado);
} catch (PDOException $e) {
    error_log("Error en prestamos.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error en la base de datos']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>