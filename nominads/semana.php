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

$semana = $_GET['semana'] ?? '';
if (!$semana || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana)) {
    http_response_code(400);
    echo json_encode(['error' => 'Semana inválida']);
    exit;
}

$dias = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];

try {
    if (in_array($current_user_role, ['1', '7'])) {
        $stmt = $pdo->prepare("SELECT id, name as nombre, sucursal FROM users WHERE role = 3 AND activo = 1 ORDER BY name");
        $stmt->execute();
    } else {
        $stmt = $pdo->prepare("SELECT id, name as nombre, sucursal FROM users WHERE role = 3 AND activo = 1 AND sucursal = ? ORDER BY name");
        $stmt->execute([$current_user_sucursal]);
    }
    $trabajadores = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $resultado = [];
    foreach ($trabajadores as $trab) {
        $stmtAsis = $pdo->prepare("SELECT faltas, aumento, notas, pago_por_dia FROM asistencias WHERE user_id = ? AND semana = ?");
        $stmtAsis->execute([$trab['id'], $semana]);
        $asis = $stmtAsis->fetch(PDO::FETCH_ASSOC);

        if ($asis) {
            $faltasStr = trim($asis['faltas'] ?? '');
            $faltasArray = $faltasStr ? explode(',', $faltasStr) : [];
            $asistencias = array_map(function($dia) use ($faltasArray) {
                return !in_array($dia, $faltasArray);
            }, $dias);
            $aumento = floatval($asis['aumento'] ?? 0);
            $notas = $asis['notas'] ?? '';
            $pagoPorDia = floatval($asis['pago_por_dia'] ?? 350);
        } else {
            // Si no existe registro, se crea uno por defecto (evita futuros bucles)
            $stmtIns = $pdo->prepare("INSERT INTO asistencias (user_id, semana, faltas, aumento, notas, pago_por_dia, sucursal) VALUES (?, ?, '', 0, '', 350, ?)");
            $stmtIns->execute([$trab['id'], $semana, $trab['sucursal']]);
            $asistencias = array_fill(0, 7, false);
            $aumento = 0;
            $notas = '';
            $pagoPorDia = 350;
        }

        // Obtener préstamos con alias semanas_pago -> semanas
        $stmtPrest = $pdo->prepare("SELECT id, monto_total, semanas_pago as semanas FROM prestamos WHERE user_id = ? AND estado_AV = 'aprobado' ORDER BY created_at DESC");
        $stmtPrest->execute([$trab['id']]);
        $prestamos = $stmtPrest->fetchAll(PDO::FETCH_ASSOC);
        $prestamosData = [];
        foreach ($prestamos as $prestamo) {
            $stmtPagos = $pdo->prepare("SELECT semana_id, monto, pagado FROM pagos_prestamos WHERE prestamo_id = ?");
            $stmtPagos->execute([$prestamo['id']]);
            $pagos = $stmtPagos->fetchAll(PDO::FETCH_ASSOC);
            $prestamosData[] = [
                'id' => $prestamo['id'],
                'montoTotal' => floatval($prestamo['monto_total']),
                'semanas' => intval($prestamo['semanas']),
                'pagos' => array_map(function($pago) {
                    return [
                        'semanaId' => $pago['semana_id'],
                        'monto' => floatval($pago['monto']),
                        'pagado' => (bool)$pago['pagado']
                    ];
                }, $pagos)
            ];
        }

        $resultado[] = [
            'id' => $trab['id'],
            'nombre' => $trab['nombre'],
            'pagoPorDia' => $pagoPorDia,
            'aumento' => $aumento,
            'asistencias' => $asistencias,
            'notas' => $notas,
            'prestamos' => $prestamosData,
            'sucursal' => $trab['sucursal']
        ];
    }

    echo json_encode($resultado);
} catch (PDOException $e) {
    error_log("Error en semana.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error en la base de datos']);
}
?>