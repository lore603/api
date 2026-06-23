<?php
// ==================== CABECERAS CORS ====================
header("Access-Control-Allow-Origin: http://localhost:4200");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config.php';

$method = $_SERVER['REQUEST_METHOD'];

// ===== RECALCULAR VENTAS DE UN VIAJE (GET) =====
if ($method === 'GET' && isset($_GET['recalcular']) && isset($_GET['id'])) {
    $viajeId = intval($_GET['id']);
    try {
        $stmt = $pdo->prepare("SELECT SUM(monto) as total_ventas FROM movimientos WHERE viaje_id = ?");
        $stmt->execute([$viajeId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $ventas = floatval($row['total_ventas'] ?? 0);
        
        $invStmt = $pdo->prepare("SELECT inversion_total FROM viajes WHERE id = ?");
        $invStmt->execute([$viajeId]);
        $invRow = $invStmt->fetch(PDO::FETCH_ASSOC);
        $inversion = floatval($invRow['inversion_total'] ?? 0);
        
        $ganancia = $ventas - $inversion;
        
        $update = $pdo->prepare("UPDATE viajes SET ventas_total = ?, ganancia = ? WHERE id = ?");
        $update->execute([$ventas, $ganancia, $viajeId]);
        
        echo json_encode(['success' => true, 'ventas_total' => $ventas, 'ganancia' => $ganancia]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Error al recalcular: ' . $e->getMessage()]);
    }
    exit;
}

// ===== GET: viajes por sucursal/estado, movimientos o items de inversión =====
if ($method === 'GET') {
    // Obtener movimientos de un viaje
    if (isset($_GET['id']) && isset($_GET['movimientos'])) {
        $viajeId = intval($_GET['id']);
        try {
            $stmt = $pdo->prepare("SELECT id, viaje_id, deudor_id, concepto, monto, fecha, detalles FROM movimientos WHERE viaje_id = ? ORDER BY fecha ASC, id ASC");
            $stmt->execute([$viajeId]);
            $movs = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode($movs);
        } catch (PDOException $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }
    
    // Obtener items de inversión de un viaje (si tienes tabla viaje_items_inversion)
    if (isset($_GET['id']) && isset($_GET['items_inversion'])) {
        $viajeId = intval($_GET['id']);
        try {
            $stmt = $pdo->prepare("SELECT id, tipo, concepto, cantidad, precio_unitario, monto, detalles FROM viaje_items_inversion WHERE viaje_id = ? ORDER BY id");
            $stmt->execute([$viajeId]);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode($items);
        } catch (PDOException $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    // Listar viajes por sucursal y estado
    $sucursalId = intval($_GET['sucursal_id'] ?? 0);
    $estado = isset($_GET['estado']) ? $_GET['estado'] : null;
    if (!$sucursalId) {
        http_response_code(400);
        echo json_encode(['error' => 'sucursal_id requerido']);
        exit;
    }
    try {
        $sql = "SELECT * FROM viajes WHERE sucursal_id = ?";
        $params = [$sucursalId];
        if ($estado) {
            $sql .= " AND estado = ?";
            $params[] = $estado;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($data);
    } catch (PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ===== DELETE: eliminar un día completo de un viaje =====
if ($method === 'DELETE' && isset($_GET['id']) && isset($_GET['eliminar_dia'])) {
    $viajeId = intval($_GET['id']);
    $fecha = $_GET['eliminar_dia'];
    if (!$viajeId || empty($fecha)) {
        http_response_code(400);
        echo json_encode(['error' => 'Faltan parámetros: id del viaje y fecha a eliminar']);
        exit;
    }
    
    try {
        $pdo->beginTransaction();
        
        $check = $pdo->prepare("SELECT estado FROM viajes WHERE id = ? FOR UPDATE");
        $check->execute([$viajeId]);
        $viaje = $check->fetch(PDO::FETCH_ASSOC);
        if (!$viaje) throw new Exception("Viaje no encontrado");
        if ($viaje['estado'] === 'cerrado') throw new Exception("No se pueden eliminar días de un viaje ya cerrado");
        
        // Obtener los fiados del día para ajustar saldos de deudores
        $stmtFiados = $pdo->prepare("SELECT deudor_id, monto FROM movimientos WHERE viaje_id = ? AND fecha = ? AND deudor_id IS NOT NULL AND concepto LIKE 'FIADO%'");
        $stmtFiados->execute([$viajeId, $fecha]);
        $fiados = $stmtFiados->fetchAll(PDO::FETCH_ASSOC);
        
        $updateDeudor = $pdo->prepare("UPDATE deudores SET saldo_actual = saldo_actual - ? WHERE id = ?");
        foreach ($fiados as $fiado) {
            $updateDeudor->execute([$fiado['monto'], $fiado['deudor_id']]);
        }
        
        // Eliminar movimientos del día
        $delete = $pdo->prepare("DELETE FROM movimientos WHERE viaje_id = ? AND fecha = ?");
        $delete->execute([$viajeId, $fecha]);
        
        // Recalcular ventas totales del viaje
        $sumStmt = $pdo->prepare("SELECT SUM(monto) as total_ventas FROM movimientos WHERE viaje_id = ?");
        $sumStmt->execute([$viajeId]);
        $ventas = floatval($sumStmt->fetchColumn());
        
        $invStmt = $pdo->prepare("SELECT inversion_total FROM viajes WHERE id = ?");
        $invStmt->execute([$viajeId]);
        $inversion = floatval($invStmt->fetchColumn());
        $ganancia = $ventas - $inversion;
        
        $updateViaje = $pdo->prepare("UPDATE viajes SET ventas_total = ?, ganancia = ? WHERE id = ?");
        $updateViaje->execute([$ventas, $ganancia, $viajeId]);
        
        $pdo->commit();
        echo json_encode(['success' => true, 'ventas_total' => $ventas, 'ganancia' => $ganancia, 'eliminados' => $delete->rowCount()]);
    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ===== DELETE: eliminar un viaje completo =====
if ($method === 'DELETE' && isset($_GET['id']) && isset($_GET['eliminar_completo'])) {
    $viajeId = intval($_GET['id']);
    if (!$viajeId) {
        http_response_code(400);
        echo json_encode(['error' => 'ID de viaje requerido']);
        exit;
    }
    try {
        $pdo->beginTransaction();
        
        $check = $pdo->prepare("SELECT estado FROM viajes WHERE id = ? FOR UPDATE");
        $check->execute([$viajeId]);
        $viaje = $check->fetch(PDO::FETCH_ASSOC);
        if (!$viaje) throw new Exception("Viaje no encontrado");
        
        // Obtener todos los fiados del viaje para restaurar saldos
        $stmtFiados = $pdo->prepare("SELECT deudor_id, monto FROM movimientos WHERE viaje_id = ? AND deudor_id IS NOT NULL AND concepto LIKE 'FIADO%'");
        $stmtFiados->execute([$viajeId]);
        $fiados = $stmtFiados->fetchAll(PDO::FETCH_ASSOC);
        
        $updateDeudor = $pdo->prepare("UPDATE deudores SET saldo_actual = saldo_actual - ? WHERE id = ?");
        foreach ($fiados as $fiado) {
            $updateDeudor->execute([$fiado['monto'], $fiado['deudor_id']]);
        }
        
        // Eliminar movimientos
        $pdo->prepare("DELETE FROM movimientos WHERE viaje_id = ?")->execute([$viajeId]);
        // Eliminar items de inversión (si existe la tabla)
        $pdo->prepare("DELETE FROM viaje_items_inversion WHERE viaje_id = ?")->execute([$viajeId]);
        // Eliminar el viaje
        $pdo->prepare("DELETE FROM viajes WHERE id = ?")->execute([$viajeId]);
        
        $pdo->commit();
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ===== POST: crear nuevo viaje =====
if ($method === 'POST' && !isset($_GET['id']) && !isset($_GET['dia']) && !isset($_GET['cerrar'])) {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input || empty($input['sucursal_id']) || empty($input['fecha_inicio']) || !isset($input['items_inversion'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Datos incompletos (sucursal_id, fecha_inicio, items_inversion)']);
        exit;
    }
    try {
        $pdo->beginTransaction();
        
        // Calcular inversion total
        $invTotal = 0;
        foreach ($input['items_inversion'] as $item) {
            $invTotal += floatval($item['monto']);
        }
        
        // Insertar viaje (solo guardamos inversion_total)
        $stmtViaje = $pdo->prepare("INSERT INTO viajes (sucursal_id, fecha_inicio, estado, inversion_total, ventas_total, ganancia) VALUES (?, ?, 'abierto', ?, 0, 0)");
        $stmtViaje->execute([$input['sucursal_id'], $input['fecha_inicio'], $invTotal]);
        $viajeId = $pdo->lastInsertId();

        // Insertar items de inversión (opcional, para detalle)
        $stmtItem = $pdo->prepare("INSERT INTO viaje_items_inversion (viaje_id, tipo, concepto, cantidad, precio_unitario, monto, detalles) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($input['items_inversion'] as $item) {
            $tipo = $item['tipo'];
            $concepto = $item['concepto'];
            $cantidad = isset($item['cantidad']) ? $item['cantidad'] : null;
            $precio_unitario = isset($item['precio_unitario']) ? $item['precio_unitario'] : null;
            $monto = floatval($item['monto']);
            $detalles = $item['detalles'] ?? '';
            $stmtItem->execute([$viajeId, $tipo, $concepto, $cantidad, $precio_unitario, $monto, $detalles]);
        }
        
        $pdo->commit();
        
        // Devolver el viaje creado
        $stmt = $pdo->prepare("SELECT * FROM viajes WHERE id = ?");
        $stmt->execute([$viajeId]);
        $viaje = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode($viaje);
    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['error' => 'Error al crear viaje: ' . $e->getMessage()]);
    }
    exit;
}

// ===== POST: agregar o editar día a viaje =====
if ($method === 'POST' && isset($_GET['id']) && isset($_GET['dia'])) {
    $viajeId = intval($_GET['id']);
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input || empty($input['fecha']) || empty($input['lineas'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Datos incompletos (fecha y lineas requeridas)']);
        exit;
    }
    $fecha = $input['fecha'];
    $lineas = $input['lineas'];
    $modoEdicion = isset($input['modo_edicion']) && $input['modo_edicion'] === true;
    $fechaOriginal = $input['fecha_original'] ?? null;

    try {
        $pdo->beginTransaction();

        // Verificar que el viaje existe y no está cerrado
        $check = $pdo->prepare("SELECT estado FROM viajes WHERE id = ? FOR UPDATE");
        $check->execute([$viajeId]);
        $viaje = $check->fetch(PDO::FETCH_ASSOC);
        if (!$viaje) throw new Exception("Viaje no encontrado");
        if ($viaje['estado'] === 'cerrado') throw new Exception("No se pueden modificar días de un viaje ya cerrado");

        // Si es modo edición y hay fecha original, eliminar el día antiguo (si es diferente de la nueva fecha)
        if ($modoEdicion && $fechaOriginal && $fechaOriginal !== $fecha) {
            // Eliminar el día en la fecha original
            $stmtFiadosOld = $pdo->prepare("SELECT deudor_id, monto FROM movimientos WHERE viaje_id = ? AND fecha = ? AND deudor_id IS NOT NULL AND concepto LIKE 'FIADO%'");
            $stmtFiadosOld->execute([$viajeId, $fechaOriginal]);
            $fiadosOld = $stmtFiadosOld->fetchAll(PDO::FETCH_ASSOC);
            $updateDeudorOld = $pdo->prepare("UPDATE deudores SET saldo_actual = saldo_actual - ? WHERE id = ?");
            foreach ($fiadosOld as $fiado) {
                $updateDeudorOld->execute([$fiado['monto'], $fiado['deudor_id']]);
            }
            $pdo->prepare("DELETE FROM movimientos WHERE viaje_id = ? AND fecha = ?")->execute([$viajeId, $fechaOriginal]);
        } elseif ($modoEdicion && $fechaOriginal === $fecha) {
            // Misma fecha: eliminar el día existente para reemplazarlo
            $stmtFiadosOld = $pdo->prepare("SELECT deudor_id, monto FROM movimientos WHERE viaje_id = ? AND fecha = ? AND deudor_id IS NOT NULL AND concepto LIKE 'FIADO%'");
            $stmtFiadosOld->execute([$viajeId, $fecha]);
            $fiadosOld = $stmtFiadosOld->fetchAll(PDO::FETCH_ASSOC);
            $updateDeudorOld = $pdo->prepare("UPDATE deudores SET saldo_actual = saldo_actual - ? WHERE id = ?");
            foreach ($fiadosOld as $fiado) {
                $updateDeudorOld->execute([$fiado['monto'], $fiado['deudor_id']]);
            }
            $pdo->prepare("DELETE FROM movimientos WHERE viaje_id = ? AND fecha = ?")->execute([$viajeId, $fecha]);
        }

        // Si no es modo edición o la fecha nueva es diferente de la original, eliminar posibles movimientos previos en la nueva fecha
        // (esto evita duplicados si por error ya había datos)
        if (!$modoEdicion || ($modoEdicion && $fechaOriginal !== $fecha)) {
            // Verificar si ya existen movimientos en la nueva fecha (por ejemplo, si se creó un día antes y luego se edita con otra fecha)
            $checkExistentes = $pdo->prepare("SELECT COUNT(*) FROM movimientos WHERE viaje_id = ? AND fecha = ?");
            $checkExistentes->execute([$viajeId, $fecha]);
            $existen = $checkExistentes->fetchColumn();
            if ($existen > 0) {
                // Eliminar los movimientos existentes en esa fecha y ajustar saldos
                $stmtFiadosExist = $pdo->prepare("SELECT deudor_id, monto FROM movimientos WHERE viaje_id = ? AND fecha = ? AND deudor_id IS NOT NULL AND concepto LIKE 'FIADO%'");
                $stmtFiadosExist->execute([$viajeId, $fecha]);
                $fiadosExist = $stmtFiadosExist->fetchAll(PDO::FETCH_ASSOC);
                $updateDeudorExist = $pdo->prepare("UPDATE deudores SET saldo_actual = saldo_actual - ? WHERE id = ?");
                foreach ($fiadosExist as $fiado) {
                    $updateDeudorExist->execute([$fiado['monto'], $fiado['deudor_id']]);
                }
                $pdo->prepare("DELETE FROM movimientos WHERE viaje_id = ? AND fecha = ?")->execute([$viajeId, $fecha]);
            }
        }

        // Insertar las nuevas líneas
        $stmtMov = $pdo->prepare("INSERT INTO movimientos (viaje_id, deudor_id, concepto, monto, fecha, detalles) VALUES (?, ?, ?, ?, ?, ?)");
        $stmtUpdateDeudor = $pdo->prepare("UPDATE deudores SET saldo_actual = saldo_actual + ? WHERE id = ?");

        foreach ($lineas as $linea) {
            $concepto = $linea['concepto'];
            $monto = floatval($linea['monto']);
            $deudorId = isset($linea['deudor_id']) && $linea['deudor_id'] ? intval($linea['deudor_id']) : null;
            $detalles = $linea['detalles'] ?? '';

            $stmtMov->execute([$viajeId, $deudorId, $concepto, $monto, $fecha, $detalles]);

            if (strpos($concepto, 'FIADO') === 0 && $deudorId) {
                $stmtUpdateDeudor->execute([$monto, $deudorId]);
            }
        }

        // Recalcular ventas totales del viaje
        $totales = $pdo->prepare("SELECT SUM(monto) as ventas FROM movimientos WHERE viaje_id = ?");
        $totales->execute([$viajeId]);
        $ventas = floatval($totales->fetchColumn());
        
        $invStmt = $pdo->prepare("SELECT inversion_total FROM viajes WHERE id = ?");
        $invStmt->execute([$viajeId]);
        $inversion = floatval($invStmt->fetchColumn());
        $ganancia = $ventas - $inversion;

        $updateViaje = $pdo->prepare("UPDATE viajes SET ventas_total = ?, ganancia = ? WHERE id = ?");
        $updateViaje->execute([$ventas, $ganancia, $viajeId]);

        $pdo->commit();
        echo json_encode(['success' => true, 'ventas_total' => $ventas, 'ganancia' => $ganancia]);

    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['error' => 'Error al guardar día: ' . $e->getMessage()]);
    }
    exit;
}

// ===== POST: cerrar viaje =====
if ($method === 'POST' && isset($_GET['id']) && isset($_GET['cerrar'])) {
    $viajeId = intval($_GET['id']);
    try {
        $pdo->beginTransaction();
        $viajeStmt = $pdo->prepare("SELECT inversion_total, ventas_total FROM viajes WHERE id = ? FOR UPDATE");
        $viajeStmt->execute([$viajeId]);
        $viaje = $viajeStmt->fetch(PDO::FETCH_ASSOC);
        if (!$viaje) throw new Exception("Viaje no encontrado");
        $inversion = floatval($viaje['inversion_total']);
        $ventas = floatval($viaje['ventas_total']);
        $ganancia = $ventas - $inversion;
        
        $fechaCierre = date('Y-m-d');
        $cierre = $pdo->prepare("UPDATE viajes SET estado = 'cerrado', fecha_cierre = ?, ganancia = ? WHERE id = ?");
        $cierre->execute([$fechaCierre, $ganancia, $viajeId]);
        $pdo->commit();
        
        $stmt = $pdo->prepare("SELECT * FROM viajes WHERE id = ?");
        $stmt->execute([$viajeId]);
        $viajeActualizado = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode($viajeActualizado);
    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Método no permitido']);
?>