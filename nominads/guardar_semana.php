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
$trabajadores = $input['trabajadores'] ?? [];

if (!$semana || !is_array($trabajadores)) {
    echo json_encode(['error' => 'Datos incompletos']);
    exit;
}

$dias = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];

try {
    foreach ($trabajadores as $trab) {
        $userId = $trab['id'] ?? 0;
        if (!$userId) continue;

        // Validar permisos por sucursal (si no es admin global)
        if (!in_array($current_user_role, ['1', '7'])) {
            $stmtCheck = $pdo->prepare("SELECT sucursal FROM users WHERE id = ? AND role = 3");
            $stmtCheck->execute([$userId]);
            $sucursalTrab = $stmtCheck->fetchColumn();
            if ($sucursalTrab !== $current_user_sucursal) {
                continue; // saltar este trabajador
            }
        }

        $pagoPorDia = floatval($trab['pagoPorDia'] ?? 350);
        $aumento = floatval($trab['aumento'] ?? 0);
        $asistencias = $trab['asistencias'] ?? array_fill(0, 7, false);
        $faltas = [];
        foreach ($dias as $idx => $dia) {
            if (!$asistencias[$idx]) {
                $faltas[] = $dia;
            }
        }
        $faltasStr = implode(',', $faltas);
        $notas = $trab['notas'] ?? '';

        $stmtCheck = $pdo->prepare("SELECT id FROM asistencias WHERE user_id = ? AND semana = ?");
        $stmtCheck->execute([$userId, $semana]);
        if ($stmtCheck->fetch()) {
            $stmtUpd = $pdo->prepare("UPDATE asistencias SET faltas = ?, aumento = ?, notas = ?, pago_por_dia = ? WHERE user_id = ? AND semana = ?");
            $stmtUpd->execute([$faltasStr, $aumento, $notas, $pagoPorDia, $userId, $semana]);
        } else {
            $stmtIns = $pdo->prepare("INSERT INTO asistencias (user_id, semana, faltas, aumento, notas, pago_por_dia) VALUES (?, ?, ?, ?, ?, ?)");
            $stmtIns->execute([$userId, $semana, $faltasStr, $aumento, $notas, $pagoPorDia]);
        }
    }
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    error_log("Error en guardar_semana.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error en la base de datos']);
}
?>