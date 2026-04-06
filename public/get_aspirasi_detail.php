<?php
/**
 * get_aspirasi_detail.php - API untuk mengambil detail aspirasi
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

Security::requireAdmin();
header('Content-Type: application/json');

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    echo json_encode(['success' => false, 'error' => 'ID required']);
    exit();
}

$db = getDB();

$stmt = $db->prepare("
    SELECT a.*, s.nama as siswa_nama, s.kelas, k.ket_kategori 
    FROM aspirasi a 
    JOIN siswa s ON a.nis = s.nis 
    JOIN kategori k ON a.id_kategori = k.id_kategori 
    WHERE a.id_aspirasi = ?
");
$stmt->execute([$id]);
$aspirasi = $stmt->fetch();

if (!$aspirasi) {
    echo json_encode(['success' => false, 'error' => 'Data not found']);
    exit();
}

echo json_encode(['success' => true, 'aspirasi' => $aspirasi]);
?>