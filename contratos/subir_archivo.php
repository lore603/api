<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_errors.log');

if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
    $errorCode = $_FILES['archivo']['error'] ?? 'ninguno';
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => "No se recibió archivo. Código: $errorCode"]);
    exit;
}
if (move_uploaded_file($archivo['tmp_name'], $rutaAbsoluta)) {
    chmod($rutaAbsoluta, 0644);  // Permisos de lectura para todos
    echo json_encode(['success' => true, 'url' => $rutaRelativa]);
}
$archivo = $_FILES['archivo'];
$ext = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
$allowed = ['pdf', 'jpg', 'jpeg', 'png'];
if (!in_array($ext, $allowed)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => "Formato no permitido: $ext"]);
    exit;
}

$uploadDir = __DIR__ . '/../uploads/contratos/';
if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0777, true)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'No se pudo crear la carpeta']);
        exit;
    }
}

$nombre = 'contrato_' . time() . '_' . uniqid() . '.' . $ext;
$rutaRelativa = 'uploads/contratos/' . $nombre;   // Ruta desde la raíz del servidor
$rutaAbsoluta = $uploadDir . $nombre;

if (move_uploaded_file($archivo['tmp_name'], $rutaAbsoluta)) {
    echo json_encode(['success' => true, 'url' => $rutaRelativa]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error al mover archivo']);
}
?>