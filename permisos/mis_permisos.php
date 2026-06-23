<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') exit(0);

require_once '../config.php';

$userId = $_GET['user_id'] ?? 0;
if (!$userId) {
    echo json_encode(['error' => 'Usuario no especificado']);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM permisos WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$userId]);
$permisos = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($permisos);
?>