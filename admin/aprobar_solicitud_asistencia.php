<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$input = json_decode(file_get_contents('php://input'), true);
$id = $input['id'] ?? 0;
$estado = $input['estado'] ?? '';
$comentario = $input['admin_comentario'] ?? '';

if (!$id || !in_array($estado, ['aprobado', 'rechazado'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos inválidos']);
    exit;
}

try {
    // Obtener la solicitud
    $stmt = $pdo->prepare("SELECT * FROM solicitudes_asistencia WHERE id = ?");
    $stmt->execute([$id]);
    $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$solicitud) {
        http_response_code(404);
        echo json_encode(['error' => 'Solicitud no encontrada']);
        exit;
    }

    if ($estado === 'aprobado') {
        $userId = $solicitud['user_id'];
        $semana = $solicitud['semana'];
        $dia = $solicitud['dia']; // 'L','M','X','J','V','S','D'
        $tipo = $solicitud['tipo']; // 'presente', 'falta', 'justificado'

        // Obtener o crear el registro de asistencia para esa semana
        $stmt = $pdo->prepare("SELECT * FROM asistencias WHERE user_id = ? AND semana = ?");
        $stmt->execute([$userId, $semana]);
        $asistencia = $stmt->fetch(PDO::FETCH_ASSOC);

        $faltasArr = [];
        if ($asistencia && !empty($asistencia['faltas'])) {
            $faltasArr = explode(',', $asistencia['faltas']);
        }

        if ($tipo === 'presente') {
            // Quitar el día de las faltas
            $faltasArr = array_filter($faltasArr, fn($d) => $d !== $dia);
        } elseif ($tipo === 'falta') {
            // Agregar el día si no está
            if (!in_array($dia, $faltasArr)) {
                $faltasArr[] = $dia;
            }
        }
        // Para 'justificado' podrías tratarlo como presente o agregar una nota

        $nuevasFaltas = implode(',', array_unique($faltasArr));
        $pagoPorDia = $asistencia['pago_por_dia'] ?? 350;
        $aumento = $asistencia['aumento'] ?? 0;
        $notas = $asistencia['notas'] ?? '';

        if ($asistencia) {
            $stmt = $pdo->prepare("UPDATE asistencias SET faltas = ? WHERE id = ?");
            $stmt->execute([$nuevasFaltas, $asistencia['id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO asistencias (user_id, semana, faltas, pago_por_dia, aumento, notas) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$userId, $semana, $nuevasFaltas, $pagoPorDia, $aumento, $notas]);
        }
    }

    // Actualizar estado de la solicitud
    $stmt = $pdo->prepare("UPDATE solicitudes_asistencia SET estado = ?, admin_comentario = ? WHERE id = ?");
    $stmt->execute([$estado, $comentario, $id]);

    echo json_encode(['success' => true, 'message' => "Solicitud {$estado}"]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>