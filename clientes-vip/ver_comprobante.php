<?php
header('Access-Control-Allow-Origin: http://localhost:4200');
require_once __DIR__ . '/../config.php';

$pago_id = intval($_GET['id'] ?? 0);
if (!$pago_id) {
    die('ID no válido');
}

$stmt = $pdo->prepare("SELECT comprobante_ruta FROM pagos_viaje WHERE id = ?");
$stmt->execute([$pago_id]);
$ruta_relativa = $stmt->fetchColumn();

if (!$ruta_relativa) {
    die('Comprobante no registrado');
}

// Construir ruta absoluta desde la raíz del servidor
$abs_path = $_SERVER['DOCUMENT_ROOT'] . '/api/' . $ruta_relativa; // Ajusta según tu estructura
// Ejemplo: DOCUMENT_ROOT = C:/xampp/htdocs, ruta_relativa = uploads/comprobantes_pedidos/archivo.jpg
// Resultado: C:/xampp/htdocs/api/uploads/comprobantes_pedidos/archivo.jpg

// Alternativa si guardaste la ruta sin 'api/'
if (!file_exists($abs_path)) {
    $abs_path = $_SERVER['DOCUMENT_ROOT'] . '/' . $ruta_relativa;
}

if (!file_exists($abs_path)) {
    die('Archivo no encontrado en: ' . $abs_path);
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = finfo_file($finfo, $abs_path);
finfo_close($finfo);

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . basename($abs_path) . '"');
readfile($abs_path);
exit;
?>