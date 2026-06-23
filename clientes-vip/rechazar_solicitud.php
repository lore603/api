<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../../libs/tcpdf/tcpdf.php';

$pdf = new TCPDF();
$pdf->AddPage();
$pdf->SetFont('helvetica', '', 12);

$sql = "SELECT name, email, telefono, total_pagar FROM users WHERE role = 6 AND activo = 1 AND total_pagar > 0 ORDER BY name";
$result = $conn->query($sql);

$html = '<h1>Clientes VIP con Deuda</h1><table border="1"><tr><th>Nombre</th><th>Email</th><th>Teléfono</th><th>Deuda</th></tr>';
while ($row = $result->fetch_assoc()) {
    $html .= '<tr><td>'.$row['name'].'</td><td>'.$row['email'].'</td><td>'.$row['telefono'].'</td><td>$'.number_format($row['total_pagar'],2).'</td></tr>';
}
$html .= '</table>';
$pdf->writeHTML($html);
$pdf->Output('deudas_vip.pdf', 'I');