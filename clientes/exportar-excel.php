<?php
require_once '../config.php';
require_once '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="clientes_completos.xlsx"');
header('Cache-Control: max-age=0');

// Obtener todos los clientes
$stmt = $pdo->query("SELECT * FROM clientes ORDER BY nombre");
$clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($clientes)) {
    die('No hay clientes para exportar');
}

$spreadsheet = new Spreadsheet();
$spreadsheet->removeSheetByIndex(0); // eliminar hoja por defecto

foreach ($clientes as $cliente) {
    $sheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, substr($cliente['nombre'], 0, 31));
    $spreadsheet->addSheet($sheet);
    $sheet->setTitle(substr($cliente['nombre'], 0, 31));
    
    $row = 1;
    
    // Datos del cliente (incluyendo SALDO ACTUAL)
    $sheet->setCellValue("A$row", 'NOMBRE');
    $sheet->setCellValue("B$row", $cliente['nombre']);
    $row++;
    $sheet->setCellValue("A$row", 'EMAIL');
    $sheet->setCellValue("B$row", $cliente['gmail'] ?: '');
    $row++;
    $sheet->setCellValue("A$row", 'TELÉFONO');
    $sheet->setCellValue("B$row", $cliente['telefono'] ?: '');
    $row++;
    $sheet->setCellValue("A$row", 'FORMA PAGO');
    $sheet->setCellValue("B$row", $cliente['forma_pago'] ?: 'Efectivo');
    $row++;
    $sheet->setCellValue("A$row", 'CONCEPTO');
    $sheet->setCellValue("B$row", $cliente['concepto'] ?: 'Piña');
    $row++;
    // Agregamos el saldo actual
    $sheet->setCellValue("A$row", 'SALDO ACTUAL');
    $sheet->setCellValue("B$row", $cliente['total_pagar']);
    $row++;
    
    // Fila vacía de separación
    $row++;
    
    // Obtener movimientos del cliente
    $stmtMov = $pdo->prepare("SELECT * FROM historial_clientes WHERE cliente_id = ? ORDER BY fecha ASC");
    $stmtMov->execute([$cliente['id']]);
    $movimientos = $stmtMov->fetchAll(PDO::FETCH_ASSOC);
    
    // Cabeceras de movimientos
    $sheet->setCellValue("A$row", 'FECHA');
    $sheet->setCellValue("B$row", 'CONCEPTO');
    $sheet->setCellValue("C$row", 'KILOS');
    $sheet->setCellValue("D$row", 'COSTO POR KILO');
    $sheet->setCellValue("E$row", 'COSTO TOTAL');
    
    // Estilo para cabeceras
    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2E7D32']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]
    ];
    $sheet->getStyle("A$row:E$row")->applyFromArray($headerStyle);
    $row++;
    
    // Datos de movimientos
    foreach ($movimientos as $mov) {
        $sheet->setCellValue("A$row", $mov['fecha']);
        $sheet->setCellValue("B$row", $mov['concepto']);
        $sheet->setCellValue("C$row", $mov['kilos'] ?? '');
        $sheet->setCellValue("D$row", $mov['costo_por_kilo'] ?? '');
        $sheet->setCellValue("E$row", $mov['costo_total'] ?? 0);
        $row++;
    }
    
    // Ajustar anchos de columna
    foreach (range('A', 'E') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }
}

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?>