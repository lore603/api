<?php
// ─────────────────────────────────────────────────────────────────────────────
// PROBLEMA CORREGIDO: CREATE TABLE IF NOT EXISTS en cada request
//
// ANTES: cada vez que alguien actualizaba un cliente, PHP ejecutaba
//        "CREATE TABLE IF NOT EXISTS historial_clientes (...)" — esto bloquea
//        el metadata lock de MySQL en cada petición aunque ya exista la tabla.
//
// SOLUCIÓN: ejecutar ese CREATE TABLE UNA sola vez (en migración/setup).
//           Aquí simplemente se elimina. El script de migración va aparte.
// ─────────────────────────────────────────────────────────────────────────────

require_once '../config.php';

// CORS ya viene de config.php — NO duplicar aquí

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    http_response_code(400);
    echo json_encode(['error' => 'ID de cliente requerido']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos JSON inválidos']);
    exit;
}

$total_pagar     = isset($data['total_pagar'])     ? (float)$data['total_pagar']     : null;
$concepto        = trim($data['concepto']        ?? '');
$detalles        = trim($data['detalles']        ?? '');
$forma_pago      = trim($data['forma_pago']      ?? '');
$tipo_operacion  = trim($data['tipo_operacion']  ?? '');
$kilos           = isset($data['kilos'])           ? (float)$data['kilos']           : null;
$costo_por_kilo  = isset($data['costo_por_kilo'])  ? (float)$data['costo_por_kilo']  : null;

if (!in_array($tipo_operacion, ['VIAJE', 'ABONO'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Tipo de operación no válida']);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT total_pagar FROM clientes WHERE id = ?");
    $stmt->execute([$id]);
    $cliente = $stmt->fetch();
    if (!$cliente) throw new Exception("Cliente no encontrado");

    $saldo_anterior = (float)$cliente['total_pagar'];

    if ($tipo_operacion === 'VIAJE') {
        $costo_total = $kilos * $costo_por_kilo;
        $nuevo_saldo = $saldo_anterior + $costo_total;
    } else { // ABONO
        $costo_total = $saldo_anterior - $total_pagar;
        $nuevo_saldo = $total_pagar;
    }

    $estado = $nuevo_saldo > 0 ? 'CON DEUDA' : ($nuevo_saldo < 0 ? 'SALDO A FAVOR' : 'SALDADO');

    // MEJORA: eliminar costo_total_str — es un campo calculado que puede
    //         generarse en el frontend (Angular) con CurrencyPipe.
    //         Reduce ~15 bytes por fila × miles de registros.
    $pdo->prepare("UPDATE clientes SET total_pagar = ? WHERE id = ?")
        ->execute([$nuevo_saldo, $id]);

    $pdo->prepare(
       "INSERT INTO historial_clientes
            (cliente_id, fecha, concepto, detalles, forma_pago, tipo_operacion,
             kilos, costo_por_kilo, costo_total, saldo_calculado, estado)
        VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    )->execute([
        $id, $concepto, $detalles, $forma_pago, $tipo_operacion,
        $kilos, $costo_por_kilo, $costo_total, $nuevo_saldo, $estado,
    ]);

    $pdo->commit();
    echo json_encode([
        'success'     => true,
        'nuevo_saldo' => $nuevo_saldo,
    ]);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    error_log('[actualizar cliente] ' . $e->getMessage());
    echo json_encode(['error' => $e->getMessage()]);
}