<?php
require_once '../config.php';

$id = $_GET['id'] ?? 0;
if (!$id) responder(null, false, 'ID requerido');

try {
    $stmt = $pdo->prepare("DELETE FROM viajes_vip WHERE id = ?");
    $stmt->execute([$id]);
    responder(['eliminado' => true]);
} catch (Exception $e) {
    responder(null, false, $e->getMessage());
}
?>