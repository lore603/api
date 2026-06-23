<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once 'config/database.php';

// Iniciar sesión para obtener datos del usuario logueado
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

$database = new Database();
$db = $database->getConnection();

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

function sendResponse($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function sendError($message, $code = 400) {
    sendResponse(['error' => $message], $code);
}

try {
    switch ($action) {
        // Obtener todas las solicitudes pendientes (filtradas por sucursal si no es admin)
        case 'get_pending_requests':
            if ($method !== 'GET') sendError('Método no permitido', 405);
            
            $sql = "
                SELECT sa.*, u.name as worker_name, u.sucursal 
                FROM solicitudes_asistencia sa
                JOIN users u ON sa.user_id = u.id
                WHERE sa.estado = 'pendiente'
            ";
            $params = [];
            
            // Si no es administrador, filtrar por su sucursal
            if ($current_user_role !== '1') {
                $sql .= " AND u.sucursal = ?";
                $params[] = $current_user_sucursal;
            }
            
            $sql .= " ORDER BY sa.created_at ASC";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
            sendResponse($requests);
            break;

        // Obtener solicitudes ya resueltas (filtradas por sucursal)
        case 'get_resolved_requests':
            if ($method !== 'GET') sendError('Método no permitido', 405);
            
            $sql = "
                SELECT sa.*, u.name as worker_name, u.sucursal 
                FROM solicitudes_asistencia sa
                JOIN users u ON sa.user_id = u.id
                WHERE sa.estado IN ('aprobado', 'rechazado')
            ";
            $params = [];
            
            if ($current_user_role !== '1') {
                $sql .= " AND u.sucursal = ?";
                $params[] = $current_user_sucursal;
            }
            
            $sql .= " ORDER BY sa.updated_at DESC LIMIT 50";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
            sendResponse($requests);
            break;

        // Aprobar solicitud (con verificación de sucursal)
        case 'approve_request':
            if ($method !== 'POST') sendError('Método no permitido', 405);
            $id = $_GET['id'] ?? 0;
            if (!$id) sendError('ID requerido');
            
            $db->beginTransaction();
            try {
                // Obtener la solicitud junto con la sucursal del trabajador
                $stmt = $db->prepare("
                    SELECT sa.*, u.sucursal 
                    FROM solicitudes_asistencia sa
                    JOIN users u ON sa.user_id = u.id
                    WHERE sa.id = ? AND sa.estado = 'pendiente'
                ");
                $stmt->execute([$id]);
                $req = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$req) throw new Exception('Solicitud no encontrada o ya procesada');
                
                // Verificar que el usuario actual tenga permiso sobre esta sucursal
                if ($current_user_role !== '1' && $req['sucursal'] !== $current_user_sucursal) {
                    throw new Exception('No tienes permiso para aprobar solicitudes de esta sucursal');
                }
                
                $user_id = $req['user_id'];
                $semana = $req['semana'];
                $dia = $req['dia'];
                $tipo = $req['tipo'];
                $motivo = $req['motivo'];
                
                // Verificar si ya existe registro en asistencias para esa semana
                $stmt2 = $db->prepare("SELECT * FROM asistencias WHERE user_id = ? AND semana = ?");
                $stmt2->execute([$user_id, $semana]);
                $asistencia = $stmt2->fetch(PDO::FETCH_ASSOC);
                
                if (!$asistencia) {
                    // Crear registro vacío
                    $stmt3 = $db->prepare("
                        INSERT INTO asistencias (user_id, semana, faltas, notas, pago_por_dia)
                        VALUES (?, ?, '', ?, 350)
                    ");
                    $stmt3->execute([$user_id, $semana, $motivo]);
                    $faltas_actual = '';
                    $notas_actual = $motivo;
                } else {
                    $faltas_actual = $asistencia['faltas'] ?? '';
                    $notas_actual = $asistencia['notas'] ?? '';
                }
                
                // Convertir faltas a array (formato: "L,M,X,J" o vacío)
                $dias_array = $faltas_actual ? array_map('trim', explode(',', $faltas_actual)) : [];
                
                // Aplicar cambio según tipo
                if ($tipo === 'presente') {
                    // Quitar el día de faltas si estaba
                    $dias_array = array_filter($dias_array, fn($d) => $d !== $dia);
                } elseif ($tipo === 'falta') {
                    // Agregar el día si no está
                    if (!in_array($dia, $dias_array)) {
                        $dias_array[] = $dia;
                    }
                } elseif ($tipo === 'justificado') {
                    // Justificado: no modificar faltas, solo agregar a notas
                    $notas_actual .= ($notas_actual ? "\n" : "") . "Justificado día $dia: $motivo";
                }
                
                // Actualizar asistencias
                if ($tipo !== 'justificado') {
                    $nuevas_faltas = implode(',', $dias_array);
                    $stmt4 = $db->prepare("
                        UPDATE asistencias 
                        SET faltas = ?, notas = ? 
                        WHERE user_id = ? AND semana = ?
                    ");
                    $stmt4->execute([$nuevas_faltas, $notas_actual, $user_id, $semana]);
                } else {
                    $stmt4 = $db->prepare("
                        UPDATE asistencias 
                        SET notas = ? 
                        WHERE user_id = ? AND semana = ?
                    ");
                    $stmt4->execute([$notas_actual, $user_id, $semana]);
                }
                
                // Marcar solicitud como aprobada
                $stmt5 = $db->prepare("
                    UPDATE solicitudes_asistencia 
                    SET estado = 'aprobado', updated_at = NOW() 
                    WHERE id = ?
                ");
                $stmt5->execute([$id]);
                
                $db->commit();
                sendResponse(['success' => true, 'message' => 'Solicitud aprobada']);
            } catch (Exception $e) {
                $db->rollBack();
                sendError($e->getMessage(), 500);
            }
            break;

        // Rechazar solicitud (con verificación de sucursal)
        case 'reject_request':
            if ($method !== 'POST') sendError('Método no permitido', 405);
            $id = $_GET['id'] ?? 0;
            if (!$id) sendError('ID requerido');
            
            // Verificar que la solicitud pertenezca a la sucursal del usuario (si no es admin)
            $stmt = $db->prepare("
                SELECT u.sucursal 
                FROM solicitudes_asistencia sa
                JOIN users u ON sa.user_id = u.id
                WHERE sa.id = ? AND sa.estado = 'pendiente'
            ");
            $stmt->execute([$id]);
            $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$solicitud) sendError('Solicitud no encontrada o ya procesada', 404);
            
            if ($current_user_role !== '1' && $solicitud['sucursal'] !== $current_user_sucursal) {
                sendError('No tienes permiso para rechazar solicitudes de esta sucursal', 403);
            }
            
            $stmt2 = $db->prepare("
                UPDATE solicitudes_asistencia 
                SET estado = 'rechazado', updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt2->execute([$id]);
            sendResponse(['success' => true, 'message' => 'Solicitud rechazada']);
            break;

        // Obtener datos de asistencia de una semana específica (con verificación de sucursal)
        case 'get_week_asistencia':
            if ($method !== 'GET') sendError('Método no permitido', 405);
            $semana = $_GET['semana'] ?? date('Y-m-d', strtotime('monday this week'));
            $user_id = $_GET['user_id'] ?? 0;
            if (!$user_id) sendError('user_id requerido');
            
            // Verificar que el trabajador pertenezca a la sucursal del usuario (si no es admin)
            $stmt = $db->prepare("SELECT sucursal FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $userData = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$userData) sendError('Trabajador no encontrado', 404);
            
            if ($current_user_role !== '1' && $userData['sucursal'] !== $current_user_sucursal) {
                sendError('No tienes permiso para ver asistencias de esta sucursal', 403);
            }
            
            $stmt2 = $db->prepare("SELECT * FROM asistencias WHERE user_id = ? AND semana = ?");
            $stmt2->execute([$user_id, $semana]);
            $data = $stmt2->fetch(PDO::FETCH_ASSOC);
            sendResponse($data ?: ['semana' => $semana, 'faltas' => '', 'notas' => '']);
            break;

        default:
            sendError('Acción no válida', 400);
    }
} catch (Exception $e) {
    sendError($e->getMessage(), 500);
}
?>