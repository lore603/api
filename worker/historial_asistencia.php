<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$userId = $_GET['user_id'] ?? 0;
if (!$userId) {
    http_response_code(400);
    echo json_encode(['error' => 'Usuario no especificado']);
    exit;
}

try {
    // Obtener todas las asistencias del usuario
    $stmt = $pdo->prepare("
        SELECT semana, faltas, pago_por_dia, aumento, notas
        FROM asistencias
        WHERE user_id = ?
        ORDER BY semana DESC
    ");
    $stmt->execute([$userId]);
    $asistencias = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Obtener todos los pagos de préstamos del usuario (para calcular descuentos por semana)
    $stmt = $pdo->prepare("
        SELECT pp.semana_id, SUM(pp.monto) as total_descuento
        FROM pagos_prestamos pp
        JOIN prestamos p ON pp.prestamo_id = p.id
        WHERE p.user_id = ?
        GROUP BY pp.semana_id
    ");
    $stmt->execute([$userId]);
    $descuentosPorSemana = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $descuentosPorSemana[$row['semana_id']] = floatval($row['total_descuento']);
    }

    $resultado = [];
    $diasMap = ['L','M','X','J','V','S','D'];

    foreach ($asistencias as $asis) {
        $semana = $asis['semana'];
        $fechaInicio = new DateTime($semana);
        $fechaFin = clone $fechaInicio;
        $fechaFin->modify('+6 days');

        $faltasStr = $asis['faltas'] ?? '';
        $faltasArray = $faltasStr ? explode(',', $faltasStr) : [];
        $diasFalta = count($faltasArray);
        $diasTrabajados = 7 - $diasFalta;
        $pagoPorDia = floatval($asis['pago_por_dia']);
        $aumento = floatval($asis['aumento']);
        $pagoBruto = ($diasTrabajados * $pagoPorDia) + $aumento;
        $descuento = $descuentosPorSemana[$semana] ?? 0;
        $pagoNeto = $pagoBruto - $descuento;

        $resultado[] = [
            'semana_inicio' => $semana,
            'semana_fin' => $fechaFin->format('Y-m-d'),
            'faltas' => $faltasStr ?: '—',
            'dias_trabajados' => $diasTrabajados,
            'pago_por_dia' => $pagoPorDia,
            'aumento' => $aumento,
            'descuento' => $descuento,
            'pago_bruto' => $pagoBruto,
            'pago_neto' => $pagoNeto,
            'notas' => $asis['notas'] ?? '—'
        ];
    }

    echo json_encode($resultado);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>