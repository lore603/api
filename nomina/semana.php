<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$semana = $_GET['semana'] ?? '';
if (!$semana || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana)) {
    http_response_code(400);
    echo json_encode(['error' => 'Semana inválida']);
    exit;
}

try {
    // Obtener todos los trabajadores activos (role=3)
    $stmt = $pdo->prepare("SELECT id, name as nombre FROM users WHERE role = 3 AND activo = 1 ORDER BY name");
    $stmt->execute();
    $trabajadores = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($trabajadores)) {
        echo json_encode([]);
        exit;
    }

    // Obtener asistencias de la semana para estos trabajadores
    $ids = array_column($trabajadores, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT user_id, faltas, aumento, notas, pago_por_dia FROM asistencias WHERE semana = ? AND user_id IN ($placeholders)");
    $params = array_merge([$semana], $ids);
    $stmt->execute($params);
    $asistenciasData = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $asistenciasData[$row['user_id']] = $row;
    }

    // Obtener préstamos y pagos (opcional, si los necesitas)
    $prestamosPorUsuario = [];
    $stmt = $pdo->prepare("SELECT id, user_id, monto_total, semanas_pago FROM prestamos WHERE user_id IN ($placeholders)");
    $stmt->execute($ids);
    $prestamosRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($prestamosRaw as $p) {
        $prestamosPorUsuario[$p['user_id']][] = $p;
    }

    $prestamoIds = array_column($prestamosRaw, 'id');
    $pagosPorPrestamo = [];
    if (!empty($prestamoIds)) {
        $placeholders2 = implode(',', array_fill(0, count($prestamoIds), '?'));
        $stmt = $pdo->prepare("SELECT prestamo_id, id, semana_id, monto, pagado FROM pagos_prestamos WHERE prestamo_id IN ($placeholders2)");
        $stmt->execute($prestamoIds);
        $pagosRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($pagosRaw as $pg) {
            $pagosPorPrestamo[$pg['prestamo_id']][] = $pg;
        }
    }

    // Mapeo de letras de días a índices (0=Lunes, ..., 6=Domingo)
    $diasMap = ['L' => 0, 'M' => 1, 'X' => 2, 'J' => 3, 'V' => 4, 'S' => 5, 'D' => 6];

    $resultado = [];
    foreach ($trabajadores as $t) {
        $userId = $t['id'];
        $asis = $asistenciasData[$userId] ?? null;

        // Generar array de 7 booleanos a partir del campo 'faltas'
        $asistenciasArr = [true, true, true, true, true, true, true]; // todos presentes por defecto
        if ($asis && !empty($asis['faltas'])) {
            $faltasList = explode(',', $asis['faltas']);
            foreach ($faltasList as $dia) {
                $dia = trim($dia);
                if (isset($diasMap[$dia])) {
                    $asistenciasArr[$diasMap[$dia]] = false;
                }
            }
        }

        // Construir préstamos con pagos
        $prestamosData = [];
        if (isset($prestamosPorUsuario[$userId])) {
            foreach ($prestamosPorUsuario[$userId] as $prestamo) {
                $pagosData = [];
                if (isset($pagosPorPrestamo[$prestamo['id']])) {
                    foreach ($pagosPorPrestamo[$prestamo['id']] as $pago) {
                        $pagosData[] = [
                            'id' => $pago['id'],
                            'semanaId' => $pago['semana_id'],
                            'monto' => floatval($pago['monto']),
                            'pagado' => (bool)$pago['pagado']
                        ];
                    }
                }
                $prestamosData[] = [
                    'id' => $prestamo['id'],
                    'montoTotal' => floatval($prestamo['monto_total']),
                    'semanas' => intval($prestamo['semanas_pago']),
                    'pagos' => $pagosData
                ];
            }
        }

        $resultado[] = [
            'id' => $userId,
            'nombre' => $t['nombre'],
            'pagoPorDia' => $asis ? floatval($asis['pago_por_dia']) : 285.0,
            'aumento' => $asis ? floatval($asis['aumento']) : 0,
            'asistencias' => $asistenciasArr,
            'notas' => $asis ? $asis['notas'] : '',
            'prestamos' => $prestamosData,
            'activo' => true
        ];
    }

    echo json_encode($resultado);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>