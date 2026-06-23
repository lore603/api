<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

try {
    $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

    if ($userId > 0) {
        $stmt = $pdo->prepare("
            SELECT p.*, u.name as nombre ,u.sucursal 
            FROM prestamos p
            JOIN users u ON p.user_id = u.id
            WHERE p.user_id = ?
            ORDER BY p.created_at DESC
        ");
        $stmt->execute([$userId]);
    } else {
        $stmt = $pdo->prepare("
            SELECT p.*, u.name as nombre, u.sucursal 
            FROM prestamos p
            JOIN users u ON p.user_id = u.id
            WHERE u.role = 3
            ORDER BY p.created_at DESC
        ");
        $stmt->execute();
    }

    $prestamos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $resultado = [];

    foreach ($prestamos as $p) {
        // Obtener pagos
        $stmt2 = $pdo->prepare("SELECT id, semana_id, monto, pagado FROM pagos_prestamos WHERE prestamo_id = ? ORDER BY semana_id");
        $stmt2->execute([$p['id']]);
        $pagos = $stmt2->fetchAll(PDO::FETCH_ASSOC);

        // Calcular estado de pago
        if (empty($pagos)) {
            $estadoPago = 'no pagado';
        } else {
            $totalPagados = 0;
            foreach ($pagos as $pago) {
                if ($pago['pagado']) $totalPagados++;
            }
            if ($totalPagados == count($pagos)) {
                $estadoPago = 'pagado';
            } elseif ($totalPagados > 0) {
                $estadoPago = 'pendiente';
            } else {
                $estadoPago = 'no pagado';
            }
        }

        $resultado[] = [
            'id' => $p['id'],
            'user_id' => $p['user_id'],
            'nombre' => $p['nombre'],
            'sucursal' => $p['sucursal'] ?? 'principal',
            'monto_total' => floatval($p['monto_total']),
            'semanas_pago' => intval($p['semanas_pago']),
            'motivo' => $p['motivo'] ?? '',
            'estado_AV' => $p['estado_AV'],      // estado de aprobación
            'estado' => $estadoPago,        // nuevo campo calculado
            'admin_comentario' => $p['admin_comentario'] ?? '',
            'created_at' => $p['created_at'],
            'pagos' => array_map(function($pg) {
                return [
                    'id' => $pg['id'],
                    'semana_id' => $pg['semana_id'],
                    'monto' => floatval($pg['monto']),
                    'pagado' => (bool)$pg['pagado']
                ];
            }, $pagos)
        ];
    }
    echo json_encode($resultado);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>