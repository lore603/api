<?php
require_once '../config.php';
header('Content-Type: application/json');

$semana = $_GET['semana'] ?? '';
if (!$semana || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana)) {
    http_response_code(400);
    echo json_encode(['error' => 'Semana inválida']);
    exit;
}

try {
    $stmt = $pdo->query("SELECT id, nombre, pago_por_dia FROM empleados ORDER BY nombre");
    $empleados = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $resultado = [];

    foreach ($empleados as $emp) {
        $stmt = $pdo->prepare("SELECT lunes, martes, miercoles, jueves, viernes, sabado, domingo, aumento, notas FROM asistencias WHERE empleado_id = ? AND semana = ?");
        $stmt->execute([$emp['id'], $semana]);
        $asis = $stmt->fetch(PDO::FETCH_ASSOC);
        $asistencias = $asis ? [
            (bool)$asis['lunes'],
            (bool)$asis['martes'],
            (bool)$asis['miercoles'],
            (bool)$asis['jueves'],
            (bool)$asis['viernes'],
            (bool)$asis['sabado'],
            (bool)$asis['domingo']
        ] : [false, false, false, false, false, false, false];
        $aumento = $asis ? floatval($asis['aumento']) : 0;
        $notas = $asis ? $asis['notas'] : '';

        // Obtener préstamos activos
        $stmt = $pdo->prepare("SELECT id, monto_total, semanas FROM prestamos WHERE empleado_id = ?");
        $stmt->execute([$emp['id']]);
        $prestamos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $prestamosData = [];
        foreach ($prestamos as $prestamo) {
            $stmt2 = $pdo->prepare("SELECT semana, monto, pagado FROM pagos_prestamos WHERE prestamo_id = ?");
            $stmt2->execute([$prestamo['id']]);
            $pagos = $stmt2->fetchAll(PDO::FETCH_ASSOC);
            $prestamosData[] = [
                'id' => $prestamo['id'],
                'montoTotal' => floatval($prestamo['monto_total']),
                'semanas' => intval($prestamo['semanas']),
                'pagos' => array_map(function($pago) {
                    return [
                        'semanaId' => $pago['semana'],
                        'monto' => floatval($pago['monto']),
                        'pagado' => (bool)$pago['pagado']
                    ];
                }, $pagos)
            ];
        }

        $resultado[] = [
            'id' => $emp['id'],
            'nombre' => $emp['nombre'],
            'pagoPorDia' => floatval($emp['pago_por_dia']),
            'aumento' => $aumento,
            'asistencias' => $asistencias,
            'notas' => $notas,
            'prestamos' => $prestamosData
        ];
    }
    echo json_encode($resultado);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>