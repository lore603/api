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
        // Obtener todas las solicitudes pendientes con datos del trabajador
        case 'get_pending_requests':
            if ($method !== 'GET') sendError('Método no permitido', 405);
            $stmt = $db->prepare("
                SELECT sa.*, u.name as worker_name 
                FROM solicitudes_asistencia sa
                JOIN users u ON sa.user_id = u.id
                WHERE sa.estado = 'pendiente'
                ORDER BY sa.created_at ASC
            ");
            $stmt->execute();
            $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
            sendResponse($requests);
            break;

        // Obtener solicitudes ya resueltas (opcional)
        case 'get_resolved_requests':
            if ($method !== 'GET') sendError('Método no permitido', 405);
            $stmt = $db->prepare("
                SELECT sa.*, u.name as worker_name 
                FROM solicitudes_asistencia sa
                JOIN users u ON sa.user_id = u.id
                WHERE sa.estado IN ('aprobado', 'rechazado')
                ORDER BY sa.updated_at DESC
                LIMIT 50
            ");
            $stmt->execute();
            $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
            sendResponse($requests);
            break;

        // Aprobar solicitud
        case 'approve_request':
            if ($method !== 'POST') sendError('Método no permitido', 405);
            $id = $_GET['id'] ?? 0;
            if (!$id) sendError('ID requerido');
            
            $db->beginTransaction();
            try {
                // Obtener la solicitud
                $stmt = $db->prepare("SELECT * FROM solicitudes_asistencia WHERE id = ? AND estado = 'pendiente'");
                $stmt->execute([$id]);
                $req = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$req) throw new Exception('Solicitud no encontrada o ya procesada');
                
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

        // Rechazar solicitud
        case 'reject_request':
            if ($method !== 'POST') sendError('Método no permitido', 405);
            $id = $_GET['id'] ?? 0;
            if (!$id) sendError('ID requerido');
            
            $stmt = $db->prepare("
                UPDATE solicitudes_asistencia 
                SET estado = 'rechazado', updated_at = NOW() 
                WHERE id = ? AND estado = 'pendiente'
            ");
            $stmt->execute([$id]);
            sendResponse(['success' => true, 'message' => 'Solicitud rechazada']);
            break;

        // Obtener datos de asistencia de una semana específica (para mostrar en el admin)
        case 'get_week_asistencia':
            if ($method !== 'GET') sendError('Método no permitido', 405);
            $semana = $_GET['semana'] ?? date('Y-m-d', strtotime('monday this week'));
            $user_id = $_GET['user_id'] ?? 0;
            if (!$user_id) sendError('user_id requerido');
            
            $stmt = $db->prepare("SELECT * FROM asistencias WHERE user_id = ? AND semana = ?");
            $stmt->execute([$user_id, $semana]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);
            sendResponse($data ?: ['semana' => $semana, 'faltas' => '', 'notas' => '']);
            break;

        default:
            sendError('Acción no válida', 400);
    }
} catch (Exception $e) {
    sendError($e->getMessage(), 500);
}
?>