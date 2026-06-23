<?php
require_once '../config.php';
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1); // Mostrar errores temporalmente (desactivar en producción)

// Leer y decodificar JSON
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'No se recibieron datos JSON válidos']);
    exit;
}

// Validar campos obligatorios
$categoria = trim($input['categoria'] ?? '');
$nombre = trim($input['nombre'] ?? '');
$fecha_inicio = $input['fecha_inicio'] ?? '';
$archivo_url = trim($input['archivo_url'] ?? '');
$detalles = trim($input['detalles'] ?? '');
$pagos = $input['pagos'] ?? [];

if (empty($categoria)) {
    http_response_code(400);
    echo json_encode(['error' => 'La categoría es obligatoria']);
    exit;
}
if (empty($nombre)) {
    http_response_code(400);
    echo json_encode(['error' => 'El nombre es obligatorio']);
    exit;
}
if (empty($fecha_inicio)) {
    http_response_code(400);
    echo json_encode(['error' => 'La fecha de inicio es obligatoria']);
    exit;
}
if (res.success && res.contrato) {
  this.contratos.unshift(res.contrato);   // agregar al inicio
  this.filtrarContratos();
  this.cdr.detectChanges();
  this.cerrarModalNuevo();
}
// Validar formato de fecha
$date = DateTime::createFromFormat('Y-m-d', $fecha_inicio);
if (!$date || $date->format('Y-m-d') !== $fecha_inicio) {
    http_response_code(400);
    echo json_encode(['error' => 'Formato de fecha inválido (use YYYY-MM-DD)']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Insertar contrato
    $stmt = $pdo->prepare("INSERT INTO contratos (categoria, nombre, detalles, fecha_inicio, archivo_url, estado) VALUES (?, ?, ?, ?, ?, 'activo')");
    $stmt->execute([$categoria, $nombre, $detalles, $fecha_inicio, $archivo_url]);
    $contratoId = $pdo->lastInsertId();

    // Insertar pagos
    $total = 0;
    $pagosInsertados = 0;
    foreach ($pagos as $pago) {
        $fecha = $pago['fecha'] ?? '';
        $monto = floatval($pago['monto'] ?? 0);
        $estado = $pago['estado'] ?? 'pendiente';
        if (!empty($fecha) && $monto > 0) {
            // Validar formato de fecha del pago
            $fechaPago = DateTime::createFromFormat('Y-m-d', $fecha);
            if (!$fechaPago) {
                // Si la fecha no es válida, saltar este pago (o lanzar error)
                continue;
            }
            $stmt2 = $pdo->prepare("INSERT INTO pagos_contratos (contrato_id, fecha_pago, monto, estado) VALUES (?, ?, ?, ?)");
            $stmt2->execute([$contratoId, $fecha, $monto, $estado]);
            $total += $monto;
            $pagosInsertados++;
        }
    }

    // Actualizar total del contrato
    $stmt3 = $pdo->prepare("UPDATE contratos SET total = ? WHERE id = ?");
    $stmt3->execute([$total, $contratoId]);

    $pdo->commit();
    echo json_encode(['success' => true, 'id' => $contratoId, 'pagos_insertados' => $pagosInsertados]);
} catch (PDOException $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Error de base de datos: ' . $e->getMessage()]);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Error general: ' . $e->getMessage()]);
}
?>