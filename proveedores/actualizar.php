<?php
require_once '../config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

$id = $_GET['id'] ?? 0;
if (!$id) {
    http_response_code(400);
    echo json_encode(['error' => 'ID de proveedor requerido']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos JSON inválidos']);
    exit;
}

$total_pagar = $data['total_pagar'] ?? null;
$concepto = trim($data['concepto'] ?? '');
$detalles = trim($data['detalles'] ?? '');
$forma_pago = trim($data['forma_pago'] ?? '');
$tipo_operacion = trim($data['tipo_operacion'] ?? '');
$kilos = isset($data['kilos']) ? floatval($data['kilos']) : null;
$costo_por_kilo = isset($data['costo_por_kilo']) ? floatval($data['costo_por_kilo']) : null;

// Crear tabla de historial con los campos necesarios si no existe
$pdo->exec("CREATE TABLE IF NOT EXISTS historial_proveedores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proveedor_id INT NOT NULL,
    fecha DATETIME NOT NULL,
    concepto VARCHAR(100),
    detalles TEXT,
    forma_pago VARCHAR(50),
    tipo_operacion VARCHAR(50),
    kilos DECIMAL(10,2),
    costo_por_kilo DECIMAL(10,2),
    costo_total DECIMAL(12,2),
    costo_total_str VARCHAR(50),
    saldo_calculado DECIMAL(12,2),
    estado VARCHAR(20),
    FOREIGN KEY (proveedor_id) REFERENCES proveedores(id) ON DELETE CASCADE
)");

try {
    $pdo->beginTransaction();

    // 1. Obtener todos los movimientos anteriores ordenados por fecha ASC
    $stmt = $pdo->prepare("SELECT id, tipo_operacion, costo_total FROM historial_proveedores WHERE proveedor_id = ? ORDER BY fecha ASC, id ASC");
    $stmt->execute([$id]);
    $movimientos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Calcular saldo acumulado hasta el último movimiento
    $saldo_anterior = 0;
    foreach ($movimientos as $m) {
        if ($m['tipo_operacion'] == 'COMPRA') {
            $saldo_anterior += $m['costo_total'];
        } elseif ($m['tipo_operacion'] == 'ABONO') {
            $saldo_anterior -= $m['costo_total'];
        }
    }

    // 3. Calcular nuevo movimiento
    if ($tipo_operacion == 'COMPRA') {
        $costo_total = $kilos * $costo_por_kilo;
        $costo_total_str = '$' . number_format($costo_total, 2);
        $nuevo_saldo = $saldo_anterior + $costo_total;
    } elseif ($tipo_operacion == 'ABONO') {
        // El monto del abono se recibe en 'kilos' o en una variable específica.
        // Adaptamos: suponemos que 'kilos' contiene el monto abonado.
        $costo_total = $kilos; // monto abonado
        $costo_total_str = '$' . number_format($costo_total, 2);
        $nuevo_saldo = $saldo_anterior - $costo_total;
    } else {
        throw new Exception("Tipo de operación no válida");
    }

    $estado = $nuevo_saldo > 0 ? 'CON DEUDA' : ($nuevo_saldo < 0 ? 'SALDO A FAVOR' : 'SALDADO');

    // 4. Insertar el nuevo movimiento con el saldo calculado
    $stmt = $pdo->prepare("INSERT INTO historial_proveedores 
        (proveedor_id, fecha, concepto, detalles, forma_pago, tipo_operacion, kilos, costo_por_kilo, costo_total, costo_total_str, saldo_calculado, estado) 
        VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $id,
        $concepto,
        $detalles,
        $forma_pago,
        $tipo_operacion,
        $kilos,
        $costo_por_kilo,
        $costo_total,
        $costo_total_str,
        $nuevo_saldo,
        $estado
    ]);

    // 5. Actualizar el saldo del proveedor
    $stmt = $pdo->prepare("UPDATE proveedores SET total_pagar = ? WHERE id = ?");
    $stmt->execute([$nuevo_saldo, $id]);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Operación exitosa',
        'nuevo_saldo' => $nuevo_saldo
    ]);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>