<?php
/**
 * get_aspirasi_detail.php - API untuk mengambil detail aspirasi
 */

// Matikan error reporting untuk output bersih
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

header('Content-Type: application/json');

// Cek login
if (!Security::isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized. Silakan login terlebih dahulu.']);
    exit();
}

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    echo json_encode(['success' => false, 'error' => 'ID pengaduan tidak ditemukan.']);
    exit();
}

try {
    $db = getDB();
    
    // PERBAIKAN: no_hp diambil dari tabel aspirasi (a.no_hp)
    $stmt = $db->prepare("
        SELECT a.id_aspirasi, a.nis, a.lokasi, a.ket, a.foto, a.status, a.feedback, a.created_at, a.no_hp,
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
        echo json_encode(['success' => false, 'error' => 'Data tidak ditemukan. ID: ' . $id]);
        exit();
    }
    
    // Clean up data for JSON
    $aspirasi['ket'] = htmlspecialchars_decode($aspirasi['ket']);
    $aspirasi['feedback'] = htmlspecialchars_decode($aspirasi['feedback']);
    $aspirasi['siswa_nama'] = htmlspecialchars($aspirasi['siswa_nama'] ?? 'Tidak diketahui');
    $aspirasi['kelas'] = htmlspecialchars($aspirasi['kelas'] ?? '-');
    $aspirasi['ket_kategori'] = htmlspecialchars($aspirasi['ket_kategori'] ?? '-');
    $aspirasi['lokasi'] = htmlspecialchars($aspirasi['lokasi'] ?? '-');
    $aspirasi['no_hp'] = htmlspecialchars($aspirasi['no_hp'] ?? '');
    
    echo json_encode(['success' => true, 'aspirasi' => $aspirasi]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Error: ' . $e->getMessage()]);
}
?>