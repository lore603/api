<?php
// api_asistencia.php
require_once '../config.php'; // Tu conexión PDO
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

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
        // ========== TRABAJADOR ==========
        case 'obtener_semana_actual':
            if ($method !== 'GET') sendError('Método no permitido', 405);
            $user_id = $_GET['user_id'] ?? 0;
            if (!$user_id) sendError('user_id requerido');
            $lunes = date('Y-m-d', strtotime('monday this week'));
            $stmt = $pdo->prepare("SELECT faltas FROM asistencias WHERE user_id = ? AND semana = ?");
            $stmt->execute([$user_id, $lunes]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            sendResponse(['semana' => $lunes, 'faltas' => $row ? $row['faltas'] : '']);
            break;

        case 'solicitar_cambio':
            if ($method !== 'POST') sendError('Método no permitido', 405);
            $input = json_decode(file_get_contents('php://input'), true);
            $user_id = $input['user_id'] ?? 0;
            $semana = $input['semana'] ?? '';
            $dia = $input['dia'] ?? '';
            $tipo = $input['tipo'] ?? '';
            $motivo = $input['motivo'] ?? '';
            if (!$user_id || !$semana || !$dia || !$tipo) sendError('Datos incompletos');
            $stmt = $pdo->prepare("INSERT INTO solicitudes_asistencia (user_id, semana, dia, tipo, motivo, estado) VALUES (?, ?, ?, ?, ?, 'pendiente')");
            $stmt->execute([$user_id, $semana, $dia, $tipo, $motivo]);
            sendResponse(['success' => true, 'message' => 'Solicitud enviada']);
            break;

        case 'obtener_historial':
            if ($method !== 'GET') sendError('Método no permitido', 405);
            $user_id = $_GET['user_id'] ?? 0;
            if (!$user_id) sendError('user_id requerido');
            $stmt = $pdo->prepare("SELECT semana, faltas, pago_por_dia, aumento, notas FROM asistencias WHERE user_id = ? ORDER BY semana DESC");
            $stmt->execute([$user_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $historial = [];
            foreach ($rows as $row) {
                $faltas = $row['faltas'] ?? '';
                $diasFalta = $faltas ? count(explode(',', $faltas)) : 0;
                $diasTrabajados = 7 - $diasFalta;
                $pagoBase = $diasTrabajados * floatval($row['pago_por_dia']);
                $aumento = floatval($row['aumento'] ?? 0);
                $pagoTotal = $pagoBase + $aumento;
                $historial[] = [
                    'semana' => $row['semana'],
                    'faltas' => $faltas,
                    'dias_falta' => $diasFalta,
                    'dias_trabajados' => $diasTrabajados,
                    'pago_por_dia' => $row['pago_por_dia'],
                    'aumento' => $aumento,
                    'pago_total' => round($pagoTotal, 2),
                    'notas' => $row['notas'] ?? ''
                ];
            }
            sendResponse($historial);
            break;

        // ========== ADMINISTRADOR ==========
        case 'get_pending_requests':
            if ($method !== 'GET') sendError('Método no permitido', 405);
            $stmt = $pdo->prepare("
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

        case 'approve_request':
            if ($method !== 'POST') sendError('Método no permitido', 405);
            $id = $_GET['id'] ?? 0;
            if (!$id) sendError('ID requerido');
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("SELECT * FROM solicitudes_asistencia WHERE id = ? AND estado = 'pendiente'");
                $stmt->execute([$id]);
                $req = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$req) throw new Exception('Solicitud no encontrada');
                $user_id = $req['user_id'];
                $semana = $req['semana'];
                $dia = $req['dia'];
                $tipo = $req['tipo'];
                $motivo = $req['motivo'];

                $stmt = $pdo->prepare("SELECT * FROM asistencias WHERE user_id = ? AND semana = ?");
                $stmt->execute([$user_id, $semana]);
                $asistencia = $stmt->fetch(PDO::FETCH_ASSOC);
                $faltasArr = [];
                if ($asistencia && !empty($asistencia['faltas'])) {
                    $faltasArr = explode(',', $asistencia['faltas']);
                }
                $notas = $asistencia['notas'] ?? '';
                $pago_por_dia = $asistencia['pago_por_dia'] ?? 350;
                $aumento = $asistencia['aumento'] ?? 0;

                if ($tipo === 'presente') {
                    $faltasArr = array_filter($faltasArr, fn($d) => $d !== $dia);
                } elseif ($tipo === 'falta') {
                    if (!in_array($dia, $faltasArr)) $faltasArr[] = $dia;
                } elseif ($tipo === 'justificado') {
                    $notas .= ($notas ? "\n" : "") . "Justificado día $dia: $motivo";
                }

                $nuevasFaltas = implode(',', array_unique($faltasArr));
                if ($asistencia) {
                    $stmt = $pdo->prepare("UPDATE asistencias SET faltas = ?, notas = ? WHERE id = ?");
                    $stmt->execute([$nuevasFaltas, $notas, $asistencia['id']]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO asistencias (user_id, semana, faltas, pago_por_dia, aumento, notas) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$user_id, $semana, $nuevasFaltas, $pago_por_dia, $aumento, $notas]);
                }
                $stmt = $pdo->prepare("UPDATE solicitudes_asistencia SET estado = 'aprobado', updated_at = NOW() WHERE id = ?");
                $stmt->execute([$id]);
                $pdo->commit();
                sendResponse(['success' => true]);
            } catch (Exception $e) {
                $pdo->rollBack();
                sendError($e->getMessage(), 500);
            }
            break;

        case 'reject_request':
            if ($method !== 'POST') sendError('Método no permitido', 405);
            $id = $_GET['id'] ?? 0;
            if (!$id) sendError('ID requerido');
            $stmt = $pdo->prepare("UPDATE solicitudes_asistencia SET estado = 'rechazado', updated_at = NOW() WHERE id = ?");
            $stmt->execute([$id]);
            sendResponse(['success' => true]);
            break;

        default:
            sendError('Acción no válida', 400);
    }
} catch (Exception $e) {
    sendError($e->getMessage(), 500);
}
?>