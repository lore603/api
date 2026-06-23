<?php
header("Access-Control-Allow-Origin: *");
$file = $_GET['file'] ?? '';
$baseDir = __DIR__ . '/../uploads/contratos/';
$safeFile = realpath($baseDir . basename($file));
if (!$safeFile || strpos($safeFile, realpath($baseDir)) !== 0 || !file_exists($safeFile)) {
    http_response_code(404);
    exit('Archivo no encontrado');
}
header("Content-Type: application/pdf");
header("Content-Disposition: inline; filename=\"" . basename($safeFile) . "\"");
header("X-Frame-Options: ALLOWALL");
readfile($safeFile);
exit;
?>