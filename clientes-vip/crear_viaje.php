<?php
header('Access-Control-Allow-Origin: http://localhost:4200');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../config.php';

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

if ($data === null) {
    echo json_encode(['success' => false, 'error' => 'JSON inválido']);
    exit;
}

try {
    $cliente_id = (int)($data['cliente_id'] ?? 0);
    $tipo = (int)($data['tipo'] ?? 1);               // 1 viaje, 2 pedido
    $kilos = (float)($data['kilos'] ?? 0);
    $costo_compra = (float)($data['costo_compra'] ?? 0);
    $precio_venta = (float)($data['precio_venta'] ?? 0);
    $sucursal = trim($data['sucursal'] ?? '');
    $user_id = (int)($data['user_id'] ?? ($_SESSION['user_id'] ?? 1));

    // Fecha
    $fecha = trim($data['fecha_viaje'] ?? $data['numero_viaje'] ?? '');
    if (empty($fecha)) {
        $fecha = date('Y-m-d');
    } elseif (strpos($fecha, '/') !== false) {
        $dateObj = DateTime::createFromFormat('d/m/Y', explode(' ', $fecha)[0]);
        if ($dateObj) $fecha = $dateObj->format('Y-m-d');
    }

    if ($cliente_id <= 0 || $kilos <= 0 || $costo_compra <= 0 || $precio_venta <= 0) {
        throw new Exception("Datos inválidos");
    }

    $total_costo = $kilos * $costo_compra;
    $total_venta = $kilos * $precio_venta;
    $ganancia = $total_venta - $total_costo;
    $saldo_pendiente = $total_venta;
    $estado = 'pendiente';

    $pdo->beginTransaction();

    // Insertar en viajes_vip (asegúrate que la tabla tenga tipo y sucursal)
    $sql = "INSERT INTO viajes_vip 
            (cliente_id, user_id, fecha_viaje, kilos, costo_compra, precio_venta,
             total_costo, total_venta, ganancia, saldo_pendiente, estado, tipo, sucursal)
            VALUES 
            (:cliente_id, :user_id, :fecha, :kilos, :costo_compra, :precio_venta,
             :total_costo, :total_venta, :ganancia, :saldo_pendiente, :estado, :tipo, :sucursal)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':cliente_id' => $cliente_id,
        ':user_id' => $user_id,
        ':fecha' => $fecha,
        ':kilos' => $kilos,
        ':costo_compra' => $costo_compra,
        ':precio_venta' => $precio_venta,
        ':total_costo' => $total_costo,
        ':total_venta' => $total_venta,
        ':ganancia' => $ganancia,
        ':saldo_pendiente' => $saldo_pendiente,
        ':estado' => $estado,
        ':tipo' => $tipo,
        ':sucursal' => $sucursal
    ]);

    $movimiento_id = $pdo->lastInsertId();

    // Actualizar total_pagar en la tabla de usuarios (la que uses para clientes VIP)
    // Asumo que la tabla se llama "users". Si es "clientes" o "usuarios", cámbialo.
    $sqlUpdate = "UPDATE users SET total_pagar = (
                        SELECT COALESCE(SUM(saldo_pendiente), 0)
                        FROM viajes_vip WHERE cliente_id = :cliente_id
                    ) WHERE id = :cliente_id";
    $stmtUpdate = $pdo->prepare($sqlUpdate);
    $stmtUpdate->execute([':cliente_id' => $cliente_id]);

    // Obtener el nuevo total
    $sqlSelect = "SELECT total_pagar FROM users WHERE id = :cliente_id";
    $stmtSelect = $pdo->prepare($sqlSelect);
    $stmtSelect->execute([':cliente_id' => $cliente_id]);
    $nuevo_total = (float)$stmtSelect->fetchColumn();

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => ($tipo == 1 ? 'Viaje' : 'Pedido') . ' creado correctamente',
        'movimiento_id' => $movimiento_id,
        'nuevo_total_pagar' => $nuevo_total
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>