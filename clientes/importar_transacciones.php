<?php
require_once '../config.php';
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

$respuesta = [
    'success' => false,
    'clientes_procesados' => 0,
    'total_movimientos' => 0,
    'detalles' => [],
    'errores' => []
];

if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
    $respuesta['errores'][] = 'No se recibió el archivo';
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

$zip = new ZipArchive();
if ($zip->open($archivo) !== true) {
    $respuesta['errores'][] = 'No se pudo abrir el archivo ZIP';
    echo json_encode($respuesta);
    exit;
}

// Leer shared strings
$sharedStrings = [];
if (($index = $zip->locateName('xl/sharedStrings.xml')) !== false) {
    $content = $zip->getFromIndex($index);
    $xml = simplexml_load_string($content);
    if ($xml) {
        foreach ($xml->si as $si) {
            $sharedStrings[] = (string)$si->t;
        }
    }
}

$workbookXml = $zip->getFromName('xl/workbook.xml');
$workbook = simplexml_load_string($workbookXml);
if (!$workbook) {
    $respuesta['errores'][] = 'No se pudo leer workbook.xml';
    echo json_encode($respuesta);
    $zip->close();
    exit;
}
$sheets = $workbook->sheets->sheet;

foreach ($sheets as $sheet) {
    $sheetName = (string)$sheet['name'];
    $sheetId = (string)$sheet->attributes('r', true)->id;
    $sheetXml = $zip->getFromName("xl/worksheets/sheet{$sheetId}.xml");
    if (!$sheetXml) {
        $respuesta['errores'][] = "Hoja '$sheetName': no se pudo leer";
        continue;
    }

    $dom = new DOMDocument();
    $dom->loadXML($sheetXml);
    $rows = [];
    foreach ($dom->getElementsByTagName('row') as $rowElem) {
        $rowData = [];
        foreach ($rowElem->getElementsByTagName('c') as $cell) {
            $type = $cell->getAttribute('t');
            $v = $cell->getElementsByTagName('v')->item(0);
            $value = $v ? $v->nodeValue : '';
            if ($type == 's' && is_numeric($value) && isset($sharedStrings[$value])) {
                $value = $sharedStrings[$value];
            }
            $rowData[] = $value;
        }
        if (!empty($rowData)) $rows[] = $rowData;
    }

    if (count($rows) < 3) {
        $respuesta['errores'][] = "Hoja '$sheetName': muy pocas filas";
        continue;
    }

    // Extraer datos del cliente (simplificado: buscar en celdas)
    $nombre = '';
    $gmail = '';
    $telefono = '';
    $forma_pago = 'Efectivo';
    $concepto = 'Piña';

    foreach ($rows as $row) {
        foreach ($row as $colIdx => $cell) {
            $cellStr = strtoupper(trim((string)$cell));
            if (strpos($cellStr, 'ID') !== false && isset($row[$colIdx+1])) {
                $nombre = trim($row[$colIdx+1]);
            } elseif ((strpos($cellStr, 'GMAIL') !== false || strpos($cellStr, 'EMAIL') !== false) && isset($row[$colIdx+1])) {
                $gmail = trim($row[$colIdx+1]);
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
        $respuesta['errores'][] = "Hoja '$sheetName': no se encontró nombre";
        continue;
    }
    if (empty($gmail) || $gmail == 'NA' || $gmail == '@') $gmail = null;

    try {
        $pdo->beginTransaction();

        // Buscar o crear cliente
        $stmt = $pdo->prepare("SELECT id, total_pagar FROM clientes WHERE nombre = ? AND (telefono = ? OR (? IS NULL AND telefono IS NULL))");
        $stmt->execute([$nombre, $telefono, $telefono]);
        $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($cliente) {
            $clienteId = $cliente['id'];
            $saldoActual = (float)$cliente['total_pagar'];
            $stmt = $pdo->prepare("UPDATE clientes SET gmail = ?, telefono = ?, forma_pago = ?, concepto = ? WHERE id = ?");
            $stmt->execute([$gmail, $telefono, $forma_pago, $concepto, $clienteId]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO clientes (nombre, gmail, telefono, total_pagar, forma_pago, concepto, detalles) VALUES (?, ?, ?, 0, ?, ?, 'Importado por Excel')");
            $stmt->execute([$nombre, $gmail, $telefono, $forma_pago, $concepto]);
            $clienteId = $pdo->lastInsertId();
            $saldoActual = 0;
        }

        // Usuario
        $userEmail = $gmail ?: "cliente_{$clienteId}@ejemplo.com";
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

        // Encontrar fila de cabeceras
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
            throw new Exception("No se encontró fila con FECHA y CONCEPTO");
        }

        $movimientos = 0;
        for ($i = $headerRow + 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            if (empty(trim(implode('', $row)))) continue;

            $fechaRaw = trim($row[0] ?? '');
            if ($fechaRaw === '') continue;

            // Convertir fecha
            if (is_numeric($fechaRaw)) {
                $unix = ($fechaRaw - 25569) * 86400;
                $fecha = date('Y-m-d H:i:s', $unix);
            } else {
                $fechaObj = DateTime::createFromFormat('d/m/Y', $fechaRaw);
                if (!$fechaObj) $fechaObj = DateTime::createFromFormat('Y-m-d', $fechaRaw);
                if (!$fechaObj) $fechaObj = DateTime::createFromFormat('Y-m-d H:i:s', $fechaRaw);
                if (!$fechaObj) continue;
                $fecha = $fechaObj->format('Y-m-d H:i:s');
            }

            $conceptoMov = trim($row[1] ?? '');
            if ($conceptoMov === '') continue;

            $kilosRaw = str_replace(',', '.', $row[2] ?? 0);
            $kilos = (float)preg_replace('/\s+/', '', $kilosRaw);
            $precioRaw = str_replace(',', '.', $row[3] ?? 0);
            $precio = (float)preg_replace('/\s+/', '', $precioRaw);
            $costoRaw = str_replace(',', '.', $row[4] ?? 0);
            $costo = (float)preg_replace('/\s+/', '', $costoRaw);
            if ($costo == 0 && $kilos > 0 && $precio > 0) $costo = $kilos * $precio;
            if ($costo == 0) continue;

            if (stripos($conceptoMov, 'ABONO') !== false) {
                $tipo = 'ABONO';
                $nuevoSaldo = $saldoActual - $costo;
                $detalles = "Abono de {$costo} - {$conceptoMov}";
                $kilos = null;
                $precio = null;
            } else {
                $tipo = 'VIAJE';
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
        $respuesta['clientes_procesados']++;
        $respuesta['total_movimientos'] += $movimientos;
        $respuesta['detalles'][] = [
            'hoja' => $sheetName,
            'cliente_id' => $clienteId,
            'nombre' => $nombre,
            'movimientos' => $movimientos,
            'saldo_final' => $saldoActual
        ];

    } catch (Exception $e) {
        $pdo->rollBack();
        $respuesta['errores'][] = "Hoja '$sheetName': " . $e->getMessage();
    }
}

$zip->close();
echo json_encode($respuesta);
?>