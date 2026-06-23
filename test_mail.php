<?php
session_start();
require_once '../config.php'; // O tu ruta a config.php

echo json_encode([
    'user_id' => $_SESSION['user_id'] ?? null,
    'role' => $_SESSION['role'] ?? null,
    'sucursal' => $_SESSION['sucursal'] ?? null,
    'session_id' => session_id()
]);
?>