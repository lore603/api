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

// Mostrar errores en desarrollo (opcional, quitar en producción)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config.php'; // Asegurar que $pdo esté definido

$method = $_SERVER['REQUEST_METHOD'];

// ==================== GET ====================
if ($method === 'GET') {
    // ------------------------------------------------------------------
    // 1. Historial de movimientos de un deudor (cargos + abonos)
    // ------------------------------------------------------------------
    if (isset($_GET['historial']) && isset($_GET['id'])) {
        $deudorId = intval($_GET['id']);
        try {
            // Cargos (fiados) desde movimientos
            $cargosStmt = $pdo->prepare("
                SELECT id, fecha, 'CARGO' as tipo, monto, detalles, viaje_id 
                FROM movimientos 
                WHERE deudor_id = ? AND concepto LIKE 'FIADO%'
                ORDER BY fecha ASC, id ASC
            ");
            $cargosStmt->execute([$deudorId]);
            $cargos = $cargosStmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Abonos desde tabla abonos
            $abonosStmt = $pdo->prepare("
                SELECT id, fecha, 'ABONO' as tipo, monto, detalles, NULL as viaje_id 
                FROM abonos 
                WHERE deudor_id = ?
                ORDER BY fecha ASC, id ASC
            ");
            $abonosStmt->execute([$deudorId]);
            $abonos = $abonosStmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Unir y ordenar
            $movimientos = array_merge($cargos, $abonos);
            usort($movimientos, function($a, $b) {
                return strtotime($a['fecha']) - strtotime($b['fecha']);
            });
            
            // Calcular saldo después de cada movimiento
            $saldo = 0;
            foreach ($movimientos as &$mov) {
                if ($mov['tipo'] === 'CARGO') {
                    $saldo += $mov['monto'];
                } else {
                    $saldo -= $mov['monto'];
                }
                $mov['saldo_despues'] = $saldo;
            }
            echo json_encode($movimientos);
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Error en historial: ' . $e->getMessage()]);
        }
        exit;
    }
    
    // ------------------------------------------------------------------
    // 2. Listado de deudores por sucursal (si no existe sucursal_id, se omite)
    // ------------------------------------------------------------------
    $sucursalId = isset($_GET['sucursal_id']) ? intval($_GET['sucursal_id']) : 0;
    try {
        // Verificar si la columna sucursal_id existe en deudores
        $checkCol = $pdo->query("SHOW COLUMNS FROM deudores LIKE 'sucursal_id'");
        $existeSucursal = ($checkCol->rowCount() > 0);
        
        if ($sucursalId && $existeSucursal) {
            $stmt = $pdo->prepare("
                SELECT id, sucursal_id, nombre, saldo_actual, created_at, kilos_inicial, precio_por_kilo 
                FROM deudores 
                WHERE sucursal_id = ?
            ");
            $stmt->execute([$sucursalId]);
        } else {
            $stmt = $pdo->query("
                SELECT id, nombre, saldo_actual, created_at, kilos_inicial, precio_por_kilo 
                FROM deudores
            ");
        }
        $deudores = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($deudores);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Error al listar deudores: ' . $e->getMessage()]);
    }
    exit;
}

// ==================== POST ====================
if ($method === 'POST') {
    // ------------------------------------------------------------------
    // A) Agregar deuda extra (fiado suelto) - add_debt
    //    Busca un viaje activo con la misma fecha y sucursal para asociarlo
    // ------------------------------------------------------------------
    if (isset($_GET['add_debt'])) {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            http_response_code(400);
            echo json_encode(['error' => 'No se recibió JSON válido']);
            exit;
        }
        
        $deudorId = intval($input['deudor_id'] ?? 0);
        $monto = floatval($input['monto'] ?? 0);
        $fecha = $input['fecha'] ?? date('Y-m-d');
        $detalles = $input['detalles'] ?? '';
        
        if ($deudorId <= 0 || $monto <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Datos inválidos: deudor_id y monto > 0 requeridos']);
            exit;
        }
        
        try {
            $pdo->beginTransaction();
            
            // 1. Obtener sucursal del deudor
            $deudorStmt = $pdo->prepare("SELECT sucursal_id FROM deudores WHERE id = ? FOR UPDATE");
            $deudorStmt->execute([$deudorId]);
            $deudor = $deudorStmt->fetch(PDO::FETCH_ASSOC);
            if (!$deudor) {
                throw new Exception("El deudor no existe");
            }
            $sucursalId = $deudor['sucursal_id'];
            
            // 2. Buscar un viaje activo en la misma fecha y sucursal
            $viajeStmt = $pdo->prepare("
                SELECT id, inversion_total, ventas_total 
                FROM viajes 
                WHERE sucursal_id = ? AND fecha_inicio = ? AND estado = 'abierto' 
                LIMIT 1
            ");
            $viajeStmt->execute([$sucursalId, $fecha]);
            $viaje = $viajeStmt->fetch(PDO::FETCH_ASSOC);
            $viajeId = $viaje ? $viaje['id'] : null;
            
            // 3. Insertar el movimiento en la tabla movimientos
            $insertMov = $pdo->prepare("
                INSERT INTO movimientos (viaje_id, deudor_id, concepto, monto, fecha, detalles) 
                VALUES (?, ?, 'FIADO_SUELTO', ?, ?, ?)
            ");
            $insertMov->execute([$viajeId, $deudorId, $monto, $fecha, $detalles]);
            
            // 4. Actualizar saldo del deudor
            $updDeudor = $pdo->prepare("UPDATE deudores SET saldo_actual = saldo_actual + ? WHERE id = ?");
            $updDeudor->execute([$monto, $deudorId]);
            
            // 5. Si se encontró viaje, actualizar ventas y ganancia
            if ($viajeId) {
                $nuevasVentas = $viaje['ventas_total'] + $monto;
                $nuevaGanancia = $nuevasVentas - $viaje['inversion_total'];
                $updViaje = $pdo->prepare("
                    UPDATE viajes 
                    SET ventas_total = ?, ganancia = ? 
                    WHERE id = ?
                ");
                $updViaje->execute([$nuevasVentas, $nuevaGanancia, $viajeId]);
            }
            
            $pdo->commit();
            echo json_encode([
                'success' => true,
                'viaje_id' => $viajeId,
                'message' => $viajeId ? 'Fiado agregado al viaje activo' : 'Fiado agregado sin viaje'
            ]);
        } catch (PDOException $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => 'Error en base de datos: ' . $e->getMessage()]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }
    
    // ------------------------------------------------------------------
    // B) Crear nuevo deudor (sin add_debt)
    // ------------------------------------------------------------------
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input || empty($input['nombre']) || empty($input['sucursal_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Datos incompletos: nombre y sucursal_id requeridos']);
        exit;
    }
    
    $sucursalId = intval($input['sucursal_id']);
    $nombre = trim($input['nombre']);
    $saldoInicial = isset($input['saldo_actual']) ? floatval($input['saldo_actual']) : 0;
    $kilos = isset($input['kilos_inicial']) ? floatval($input['kilos_inicial']) : null;
    $precio = isset($input['precio_por_kilo']) ? floatval($input['precio_por_kilo']) : null;
    
    try {
        // Verificar si la columna sucursal_id existe
        $checkCol = $pdo->query("SHOW COLUMNS FROM deudores LIKE 'sucursal_id'");
        if ($checkCol->rowCount() > 0) {
            $stmt = $pdo->prepare("
                INSERT INTO deudores (sucursal_id, nombre, saldo_actual, kilos_inicial, precio_por_kilo) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$sucursalId, $nombre, $saldoInicial, $kilos, $precio]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO deudores (nombre, saldo_actual, kilos_inicial, precio_por_kilo) 
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$nombre, $saldoInicial, $kilos, $precio]);
        }
        $nuevoId = $pdo->lastInsertId();
        echo json_encode(['id' => $nuevoId, 'success' => true]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Error al crear deudor: ' . $e->getMessage()]);
    }
    exit;
}

// ==================== PUT ====================
if ($method === 'PUT') {
    // Editar deudor (nombre, kilos_inicial, precio_por_kilo)
    $id = intval($_GET['id'] ?? 0);
    if (!$id) {
        http_response_code(400);
        echo json_encode(['error' => 'ID de deudor requerido']);
        exit;
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    $campos = [];
    $params = [];
    
    if (isset($input['nombre'])) {
        $campos[] = "nombre = ?";
        $params[] = $input['nombre'];
    }
    if (array_key_exists('kilos_inicial', $input)) {
        $campos[] = "kilos_inicial = ?";
        $params[] = $input['kilos_inicial'] === null ? null : floatval($input['kilos_inicial']);
    }
    if (array_key_exists('precio_por_kilo', $input)) {
        $campos[] = "precio_por_kilo = ?";
        $params[] = $input['precio_por_kilo'] === null ? null : floatval($input['precio_por_kilo']);
    }
    
    if (empty($campos)) {
        http_response_code(400);
        echo json_encode(['error' => 'No hay campos para actualizar']);
        exit;
    }
    
    $params[] = $id;
    $sql = "UPDATE deudores SET " . implode(", ", $campos) . " WHERE id = ?";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Error al actualizar deudor: ' . $e->getMessage()]);
    }
    exit;
}

// ==================== DELETE ====================
if ($method === 'DELETE') {
    $id = intval($_GET['id'] ?? 0);
    if (!$id) {
        http_response_code(400);
        echo json_encode(['error' => 'ID de deudor requerido']);
        exit;
    }
    
    try {
        $pdo->beginTransaction();
        
        // Eliminar movimientos asociados
        $delMov = $pdo->prepare("DELETE FROM movimientos WHERE deudor_id = ?");
        $delMov->execute([$id]);
        
        // Eliminar abonos asociados
        $delAb = $pdo->prepare("DELETE FROM abonos WHERE deudor_id = ?");
        $delAb->execute([$id]);
        
        // Eliminar el deudor
        $delDeu = $pdo->prepare("DELETE FROM deudores WHERE id = ?");
        $delDeu->execute([$id]);
        
        $pdo->commit();
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['error' => 'Error al eliminar deudor: ' . $e->getMessage()]);
    }
    exit;
}

// Si el método no está permitido
http_response_code(405);
echo json_encode(['error' => 'Método no permitido']);
?>