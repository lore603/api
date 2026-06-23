<?php
require_once '../config.php';
header('Content-Type: application/json');

$user_id = $_GET['user_id'] ?? 0;
if (!$user_id) {
    http_response_code(400);
    echo json_encode(['error' => 'ID de usuario requerido']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT semana, faltas FROM asistencias WHERE user_id = ? ORDER BY semana ASC");
    $stmt->execute([$user_id]);
    $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $dias_mes = [];
    $dias_trabajados_por_mes = [];

    foreach ($registros as $reg) {
        $fecha = new DateTime($reg['semana']);
        $mes = $fecha->format('F'); // nombre del mes en español
        $faltasStr = $reg['faltas'];
        $diasFaltados = empty($faltasStr) ? 0 : count(explode(',', $faltasStr));
        $diasTrabajados = 7 - $diasFaltados;

        if (!isset($dias_trabajados_por_mes[$mes])) {
            $dias_trabajados_por_mes[$mes] = 0;
            $dias_mes[$mes] = 0;
        }
        $dias_trabajados_por_mes[$mes] += $diasTrabajados;
        $dias_mes[$mes] += $diasFaltados;
    }

    $resultado = [];
    foreach ($dias_trabajados_por_mes as $mes => $trabajados) {
        $resultado[] = [
            'mes' => $mes,
            'dias_trabajados' => $trabajados,
            'dias_faltados' => $dias_mes[$mes],
            'total_dias' => $trabajados + $dias_mes[$mes]
        ];
    }
    echo json_encode($resultado);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>