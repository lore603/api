<?php
require_once 'config.php'; // Ajusta la ruta si es necesario
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Verificar archivo subido
if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['error' => 'Error al subir archivo']);
    exit;
}

$archivo = $_FILES['archivo']['tmp_name'];
$extension = strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION));
if ($extension !== 'xlsx') {
    echo json_encode(['error' => 'Solo se permiten archivos .xlsx']);
    exit;
}

// Abrir ZIP
$zip = new ZipArchive();
if ($zip->open($archivo) !== true) {
    echo json_encode(['error' => 'No se pudo abrir el archivo ZIP']);
    exit;
}

// Leer shared strings (para celdas de texto)
$sharedStrings = [];
if (($index = $zip->locateName('xl/sharedStrings.xml')) !== false) {
    $content = $zip->getFromIndex($index);
    $xml = simplexml_load_string($content);
    foreach ($xml->si as $si) {
        $sharedStrings[] = (string)$si->t;
    }
}

// Leer primera hoja del libro
$workbookXml = $zip->getFromName('xl/workbook.xml');
$workbook = simplexml_load_string($workbookXml);
$sheets = $workbook->sheets->sheet;
$firstSheet = $sheets[0];
$sheetId = (string)$firstSheet->attributes('r', true)->id;
$sheetXml = $zip->getFromName("xl/worksheets/sheet{$sheetId}.xml");
$zip->close();

if (!$sheetXml) {
    echo json_encode(['error' => 'No se pudo leer la hoja del Excel']);
    exit;
}

// Parsear filas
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

if (count($rows) < 2) {
    echo json_encode(['error' => 'El archivo no tiene suficientes filas']);
    exit;
}

// Asumimos que la primera fila es cabecera (se omite)
$headers = array_shift($rows);
// Mapear columnas por nombre (flexible)
$map = [
    'nombre' => null,
    'gmail' => null,
    'telefono' => null,
    'total_pagar' => null,
    'concepto' => null,
    'detalles' => null,
    'forma_pago' => null
];
foreach ($headers as $idx => $header) {
    $headerClean = strtoupper(trim($header));
    if (strpos($headerClean, 'NOMBRE') !== false) $map['nombre'] = $idx;
    elseif (strpos($headerClean, 'GMAIL') !== false || strpos($headerClean, 'EMAIL') !== false) $map['gmail'] = $idx;
    elseif (strpos($headerClean, 'TELÉFONO') !== false || strpos($headerClean, 'TELEFONO') !== false) $map['telefono'] = $idx;
    elseif (strpos($headerClean, 'TOTAL_PAGAR') !== false || strpos($headerClean, 'SALDO') !== false) $map['total_pagar'] = $idx;
    elseif (strpos($headerClean, 'CONCEPTO') !== false) $map['concepto'] = $idx;
    elseif (strpos($headerClean, 'DETALLES') !== false) $map['detalles'] = $idx;
    elseif (strpos($headerClean, 'FORMA PAGO') !== false || strpos($headerClean, 'FORMA_PAGO') !== false) $map['forma_pago'] = $idx;
}
if ($map['nombre'] === null) {
    echo json_encode(['error' => 'No se encontró la columna NOMBRE en el archivo']);
    exit;
}

$insertados = 0;
$errores = [];

foreach ($rows as $row) {
    $nombre = trim($row[$map['nombre']] ?? '');
    if (empty($nombre)) {
        $errores[] = "Fila omitida: nombre vacío";
        continue;
    }

    $gmail = trim($row[$map['gmail']] ?? '');
    if ($gmail == '' || $gmail == 'NA') $gmail = null;

    $telefono = trim($row[$map['telefono']] ?? '');
    if ($telefono == '' || $telefono == 'NA') $telefono = null;

    $total_pagar = 0;
    if ($map['total_pagar'] !== null) {
        $total_pagar = (float)str_replace(',', '.', $row[$map['total_pagar']] ?? 0);
    }

    $concepto = ($map['concepto'] !== null) ? trim($row[$map['concepto']]) : 'Piña';
    $detalles = ($map['detalles'] !== null) ? trim($row[$map['detalles']]) : '';
    $forma_pago = ($map['forma_pago'] !== null) ? trim($row[$map['forma_pago']]) : 'Efectivo';

    try {
        // Verificar si el cliente ya existe por nombre y teléfono
        $stmt = $pdo->prepare("SELECT id FROM clientes WHERE nombre = ? AND (telefono = ? OR (? IS NULL AND telefono IS NULL))");
        $stmt->execute([$nombre, $telefono, $telefono]);
        if ($stmt->fetch()) {
            $errores[] = "Cliente '$nombre' ya existe, omitido";
            continue;
        }

        // Insertar cliente
        $stmt = $pdo->prepare("INSERT INTO clientes (nombre, gmail, telefono, total_pagar, concepto, detalles, forma_pago) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$nombre, $gmail, $telefono, $total_pagar, $concepto, $detalles, $forma_pago]);
        $clienteId = $pdo->lastInsertId();

        // Crear usuario asociado (role=4)
        $email = $gmail ?: "cliente_{$clienteId}@ejemplo.com";
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if (!$stmt->fetch()) {
            $password_hash = password_hash('12345678', PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, activo, telefono, total_pagar) VALUES (?, ?, ?, 4, 1, ?, ?)");
            $stmt->execute([$nombre, $email, $password_hash, $telefono, $total_pagar]);
        }

        $insertados++;
    } catch (Exception $e) {
        $errores[] = "Error con cliente '$nombre': " . $e->getMessage();
    }
}

echo json_encode([
    'success' => true,
    'insertados' => $insertados,
    'errores' => $errores
]);
?>