<?php
// public/get_feedback.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

header('Content-Type: application/json');

if (!Security::isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    echo json_encode(['success' => false, 'error' => 'ID required']);
    exit();
}

$db = getDB();

// Cek apakah aspirasi milik user yang login (kecuali admin)
if (!Security::isAdmin()) {
    $stmt = $db->prepare("SELECT user_id FROM aspirasi WHERE id = ?");
    $stmt->execute([$id]);
    $aspirasi = $stmt->fetch();
    if (!$aspirasi || $aspirasi['user_id'] != $_SESSION['user_id']) {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit();
    }
}

$stmt = $db->prepare("
    SELECT fb.*, u.fullname as admin_name 
    FROM umpan_balik fb 
    JOIN users u ON fb.admin_id = u.id 
    WHERE fb.aspirasi_id = ? 
    ORDER BY fb.created_at ASC
");
$stmt->execute([$id]);
$feedback = $stmt->fetchAll();

echo json_encode(['success' => true, 'feedback' => $feedback]);
?>