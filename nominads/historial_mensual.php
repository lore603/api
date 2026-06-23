<?php
require_once '../config.php';
header('Content-Type: application/json');
session_start();

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'No autenticado']);
    exit;
}

$current_user_role = $_SESSION['role'] ?? '';
$current_user_sucursal = $_SESSION['sucursal'] ?? '';

if (!in_array($current_user_role, ['1', '2', '7'])) {
    http_response_code(403);
    echo json_encode(['error' => 'No tienes permiso']);
    exit;
}

$userId = filter_var($_GET['user_id'] ?? 0, FILTER_VALIDATE_INT);
if (!$userId) {
    echo json_encode(['error' => 'user_id requerido']);
    exit;
}

if (!in_array($current_user_role, ['1', '7'])) {
    $stmtCheck = $pdo->prepare("SELECT sucursal FROM users WHERE id = ? AND role = 3");
    $stmtCheck->execute([$userId]);
    if ($stmtCheck->fetchColumn() !== $current_user_sucursal) {
        http_response_code(403);
        echo json_encode(['error' => 'No tienes permiso']);
        exit;
    }
}

try {
    $sql = "SELECT 
                DATE_FORMAT(semana, '%Y-%m') as mes,
                SUM(7 - LENGTH(faltas) + IF(LENGTH(faltas)=0, 0, LENGTH(REPLACE(faltas, ',', '')))) as dias_trabajados,
                SUM(LENGTH(faltas) - LENGTH(REPLACE(faltas, ',', '')) + IF(LENGTH(faltas)=0, 0, 1)) as dias_faltados,
                COUNT(*) * 7 as total_dias
            FROM asistencias
            WHERE user_id = ? AND faltas IS NOT NULL
            GROUP BY mes
            ORDER BY mes DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $meses = [
        '01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio',
        '07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'
    ];
    foreach ($result as &$row) {
        $parts = explode('-', $row['mes']);
        $row['mes'] = $meses[$parts[1]] . ' ' . $parts[0];
    }
    echo json_encode($result);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error en BD']);
}
?>