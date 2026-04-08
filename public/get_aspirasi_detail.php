<?php
/**
 * get_aspirasi_detail.php - API untuk mengambil detail aspirasi
 */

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

try {
    $db = getDB();
    
    $stmt = $db->prepare("
        SELECT a.id_aspirasi, a.nis, a.lokasi, a.ket, a.foto, a.status, a.feedback, a.created_at,
               s.nama as siswa_nama, s.kelas,
               k.ket_kategori
        FROM aspirasi a 
        LEFT JOIN siswa s ON a.nis = s.nis 
        LEFT JOIN kategori k ON a.id_kategori = k.id_kategori 
        WHERE a.id_aspirasi = ?
    ");
    $stmt->execute([$id]);
    $aspirasi = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$aspirasi) {
        echo json_encode(['success' => false, 'error' => 'Not found']);
        exit();
    }
    
    // Clean up data for JSON
    $aspirasi['ket'] = htmlspecialchars_decode($aspirasi['ket']);
    $aspirasi['feedback'] = htmlspecialchars_decode($aspirasi['feedback']);
    
    echo json_encode(['success' => true, 'aspirasi' => $aspirasi]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>