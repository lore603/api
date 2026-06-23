<?php
require_once '../vendor/autoload.php';
require_once '../config.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
error_reporting(E_ALL);
ini_set('display_errors', 0); // No mostrar errores en pantalla, solo logs

$respuesta = [
    'success' => false,
    'clientes_procesados' => 0,
    'total_movimientos' => 0,
    'detalles' => [],
    'errores' => []
];

if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
    $respuesta['errores'][] = 'No se recibió archivo';
    echo json_encode($respuesta);
    exit;
}

$archivo = $_FILES['archivo']['tmp_name'];
$extension = strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION));
if ($extension !== 'xlsx') {
    $respuesta['errores'][] = 'Solo se permiten archivos .xlsx';
    echo json_encode($respuesta);
    exit;
}

try {
    $spreadsheet = IOFactory::load($archivo);
    $worksheet = $spreadsheet->getActiveSheet();
    $rows = $worksheet->toArray(); // Lee todas las celdas como array

    // 1. Extraer datos del cliente (buscar etiquetas en mayúscula)
    $nombre = '';
    $email = '';
    $telefono = '';
    $forma_pago = 'Efectivo';
    $concepto = 'Piña';

    foreach ($rows as $row) {
        foreach ($row as $colIdx => $cell) {
            $cellStr = strtoupper(trim((string)$cell));
            if (strpos($cellStr, 'NOMBRE') !== false && isset($row[$colIdx+1])) {
                $nombre = trim($row[$colIdx+1]);
            } elseif ((strpos($cellStr, 'EMAIL') !== false || strpos($cellStr, 'GMAIL') !== false) && isset($row[$colIdx+1])) {
                $email = trim($row[$colIdx+1]);
            } elseif ((strpos($cellStr, 'TELÉFONO') !== false || strpos($cellStr, 'TELEFONO') !== false) && isset($row[$colIdx+1])) {
                $telefono = trim($row[$colIdx+1]);
            } elseif (strpos($cellStr, 'FORMA PAGO') !== false && isset($row[$colIdx+1])) {
                $forma_pago = trim($row[$colIdx+1]);
            } elseif (strpos($cellStr, 'CONCEPTO') !== false && isset($row[$colIdx+1])) {
                $concepto = trim($row[$colIdx+1]);
            }
        }
    }

    if (empty($nombre)) {
        throw new Exception('No se encontró el nombre del cliente en el archivo');
    }
    if (empty($email) || $email == 'NA' || $email == '@') {
        $email = null;
    }

    // 2. Crear/actualizar cliente y usuario
    $pdo->beginTransaction();

    // Cliente
    $stmt = $pdo->prepare("SELECT id, total_pagar FROM clientes WHERE nombre = ? AND (telefono = ? OR (? IS NULL AND telefono IS NULL))");
    $stmt->execute([$nombre, $telefono, $telefono]);
    $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($cliente) {
        $clienteId = $cliente['id'];
        $saldoActual = (float)$cliente['total_pagar'];
        $stmt = $pdo->prepare("UPDATE clientes SET gmail = ?, telefono = ?, forma_pago = ?, concepto = ? WHERE id = ?");
        $stmt->execute([$email, $telefono, $forma_pago, $concepto, $clienteId]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO clientes (nombre, gmail, telefono, total_pagar, forma_pago, concepto, detalles) VALUES (?, ?, ?, 0, ?, ?, 'Importado por Excel')");
        $stmt->execute([$nombre, $email, $telefono, $forma_pago, $concepto]);
        $clienteId = $pdo->lastInsertId();
        $saldoActual = 0;
    }

    // Usuario (role=4)
    $userEmail = $email ?: "cliente_{$clienteId}@ejemplo.com";
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$userEmail]);
    if (!$stmt->fetch()) {
        $pass = password_hash('12345678', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, activo, telefono, total_pagar) VALUES (?, ?, ?, 4, 1, ?, ?)");
        $stmt->execute([$nombre, $userEmail, $pass, $telefono, $saldoActual]);
    } else {
        $stmt = $pdo->prepare("UPDATE users SET name = ?, telefono = ?, total_pagar = ? WHERE email = ?");
        $stmt->execute([$nombre, $telefono, $saldoActual, $userEmail]);
    }

    // 3. Encontrar la fila de cabeceras de movimientos (debe contener "FECHA" y "CONCEPTO")
    $headerRow = -1;
    for ($i = 0; $i < count($rows); $i++) {
        $hasFecha = false;
        $hasConcepto = false;
        foreach ($rows[$i] as $cell) {
            $cellStr = strtoupper(trim((string)$cell));
            if (strpos($cellStr, 'FECHA') !== false) $hasFecha = true;
            if (strpos($cellStr, 'CONCEPTO') !== false) $hasConcepto = true;
        }
        if ($hasFecha && $hasConcepto) {
            $headerRow = $i;
            break;
        }
    }
    if ($headerRow == -1) {
        throw new Exception('No se encontró fila con "FECHA" y "CONCEPTO"');
    }

    // 4. Procesar movimientos
    $movimientos = 0;
    for ($i = $headerRow + 1; $i < count($rows); $i++) {
        $row = $rows[$i];
        if (empty(trim(implode('', $row)))) continue;

        $fechaRaw = trim($row[0] ?? '');
        if ($fechaRaw === '') continue;

        // Convertir fecha (soporta número serial de Excel o texto)
        if (is_numeric($fechaRaw)) {
            $fecha = Date::excelToDateTimeObject($fechaRaw)->format('Y-m-d H:i:s');
        } else {
            $fechaObj = DateTime::createFromFormat('d/m/Y', $fechaRaw);
            if (!$fechaObj) $fechaObj = DateTime::createFromFormat('Y-m-d', $fechaRaw);
            if (!$fechaObj) $fechaObj = DateTime::createFromFormat('Y-m-d H:i:s', $fechaRaw);
            if (!$fechaObj) continue;
            $fecha = $fechaObj->format('Y-m-d H:i:s');
        }

        $conceptoMov = trim($row[1] ?? '');
        if ($conceptoMov === '') continue;

        $kilos = 0;
        if (isset($row[2]) && trim($row[2]) !== '') {
            $kilosRaw = str_replace(',', '.', $row[2]);
            $kilos = (float)preg_replace('/[^0-9.-]/', '', $kilosRaw);
        }
        $precio = 0;
        if (isset($row[3]) && trim($row[3]) !== '') {
            $precioRaw = str_replace(',', '.', $row[3]);
            $precio = (float)preg_replace('/[^0-9.-]/', '', $precioRaw);
        }
        $costo = 0;
        if (isset($row[4]) && trim($row[4]) !== '') {
            $costoRaw = str_replace(',', '.', $row[4]);
            $costo = (float)preg_replace('/[^0-9.-]/', '', $costoRaw);
        }
        if ($costo == 0 && $kilos > 0 && $precio > 0) {
            $costo = $kilos * $precio;
        }
        if ($costo == 0) continue;

        $tipo = (stripos($conceptoMov, 'ABONO') !== false) ? 'ABONO' : 'VIAJE';
        if ($tipo == 'ABONO') {
            $nuevoSaldo = $saldoActual - $costo;
            $detalles = "Abono de {$costo} - {$conceptoMov}";
            $kilos = null;
            $precio = null;
        } else {
            $nuevoSaldo = $saldoActual + $costo;
            $detalles = "Viaje: {$kilos} kg x {$precio}/kg";
        }

        $costoStr = '$' . number_format($costo, 2, '.', ',');
        $estado = ($nuevoSaldo > 0) ? 'CON DEUDA' : 'SALDADO';

        $stmt = $pdo->prepare("INSERT INTO historial_clientes 
            (cliente_id, fecha, concepto, detalles, forma_pago, tipo_operacion, 
             kilos, costo_por_kilo, costo_total, costo_total_str, saldo_calculado, estado)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $clienteId, $fecha, $conceptoMov, $detalles, $forma_pago, $tipo,
            $kilos, $precio, $costo, $costoStr, $nuevoSaldo, $estado
        ]);

        $stmt = $pdo->prepare("UPDATE clientes SET total_pagar = ? WHERE id = ?");
        $stmt->execute([$nuevoSaldo, $clienteId]);
        $stmt = $pdo->prepare("UPDATE users SET total_pagar = ? WHERE email = ?");
        $stmt->execute([$nuevoSaldo, $userEmail]);

        $saldoActual = $nuevoSaldo;
        $movimientos++;
    }

    $pdo->commit();

    $respuesta['success'] = true;
    $respuesta['clientes_procesados'] = 1;
    $respuesta['total_movimientos'] = $movimientos;
    $respuesta['detalles'][] = [
        'cliente_id' => $clienteId,
        'nombre' => $nombre,
        'movimientos' => $movimientos,
        'saldo_final' => $saldoActual
    ];

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    $respuesta['errores'][] = $e->getMessage();
}

echo json_encode($respuesta);
?>