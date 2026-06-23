<?php
require_once '../config.php';
require_once '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

$clienteId = $_GET['id'] ?? 0;
if (!$clienteId) {
    die('ID de cliente no especificado');
}

// Obtener datos del cliente
$stmt = $pdo->prepare("SELECT * FROM clientes WHERE id = ?");
$stmt->execute([$clienteId]);
$cliente = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$cliente) {
    die('Cliente no encontrado');
}

// Obtener movimientos
$stmt = $pdo->prepare("SELECT * FROM historial_clientes WHERE cliente_id = ? ORDER BY fecha ASC");
$stmt->execute([$clienteId]);
$movimientos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Estado de Cuenta');

// Información del cliente
$row = 1;
$sheet->setCellValue("A$row", 'INFORMACIÓN DEL CLIENTE');
$sheet->mergeCells("A$row:E$row");
$sheet->getStyle("A$row")->getFont()->setBold(true)->setSize(14);
$sheet->getStyle("A$row")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('2E7D32');
$sheet->getStyle("A$row")->getFont()->getColor()->setARGB('FFFFFF');
$row++;

$sheet->setCellValue("A$row", 'Nombre:');
$sheet->setCellValue("B$row", $cliente['nombre']);
$row++;
$sheet->setCellValue("A$row", 'Email:');
$sheet->setCellValue("B$row", $cliente['gmail'] ?: '—');
$row++;
$sheet->setCellValue("A$row", 'Teléfono:');
$sheet->setCellValue("B$row", $cliente['telefono'] ?: '—');
$row++;
$sheet->setCellValue("A$row", 'Forma de pago:');
$sheet->setCellValue("B$row", $cliente['forma_pago'] ?: 'Efectivo');
$row++;
$sheet->setCellValue("A$row", 'Concepto:');
$sheet->setCellValue("B$row", $cliente['concepto'] ?: 'Piña');
$row++;
$sheet->setCellValue("A$row", 'Saldo actual:');
$sheet->setCellValue("B$row", $cliente['total_pagar']);
$sheet->getStyle("B$row")->getFont()->setBold(true)->getColor()->setARGB('D32F2F');
$row += 2;

// Cabeceras de movimientos
$sheet->setCellValue("A$row", 'FECHA');
$sheet->setCellValue("B$row", 'CONCEPTO');
$sheet->setCellValue("C$row", 'KILOS');
$sheet->setCellValue("D$row", 'COSTO POR KILO');
$sheet->setCellValue("E$row", 'COSTO TOTAL');
$sheet->setCellValue("F$row", 'SALDO DESPUÉS');
$sheet->setCellValue("G$row", 'ESTADO');
$sheet->setCellValue("H$row", 'DETALLES');
$headerStyle = $sheet->getStyle("A$row:H$row");
$headerStyle->getFont()->setBold(true);
$headerStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('2E7D32');
$headerStyle->getFont()->getColor()->setARGB('FFFFFF');
$row++;

// Datos de movimientos
foreach ($movimientos as $mov) {
    $sheet->setCellValue("A$row", date('d/m/Y', strtotime($mov['fecha'])));
    $sheet->setCellValue("B$row", $mov['concepto']);
    $sheet->setCellValue("C$row", $mov['kilos'] ?: '');
    $sheet->setCellValue("D$row", $mov['costo_por_kilo'] ?: '');
    $sheet->setCellValue("E$row", $mov['costo_total']);
    $sheet->setCellValue("F$row", $mov['saldo_calculado']);
    $sheet->setCellValue("G$row", $mov['estado']);
    $sheet->setCellValue("H$row", $mov['detalles'] ?: '');
    $row++;
}

// Autoajustar columnas
foreach (range('A', 'H') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

// Enviar archivo
$writer = new Xlsx($spreadsheet);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="cliente_' . $cliente['id'] . '_' . preg_replace('/[^a-zA-Z0-9]/', '_', $cliente['nombre']) . '.xlsx"');
header('Cache-Control: max-age=0');
$writer->save('php://output');
exit;
?>