<?php
/**
 * get_publik_detail.php - API untuk mengambil detail aspirasi (PUBLIK/TANPA LOGIN)
 * Hanya untuk pengaduan dengan status 'Selesai'
 */

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    echo json_encode(['success' => false, 'error' => 'ID pengaduan tidak ditemukan.']);
    exit();
}

try {
    $db = getDB();
    
    // Query hanya untuk pengaduan dengan status 'Selesai' (publik)
    $stmt = $db->prepare("
        SELECT a.id_aspirasi, a.nis, a.lokasi, a.ket, a.foto, a.status, a.feedback, a.created_at,
               s.nama as siswa_nama, s.kelas,
               k.ket_kategori
        FROM aspirasi a 
        LEFT JOIN siswa s ON a.nis = s.nis 
        LEFT JOIN kategori k ON a.id_kategori = k.id_kategori 
        WHERE a.id_aspirasi = ? AND a.status = 'Selesai'
    ");
    $stmt->execute([$id]);
    $aspirasi = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$aspirasi) {
        echo json_encode(['success' => false, 'error' => 'Data tidak ditemukan atau belum selesai.']);
        exit();
    }
    
    // Sembunyikan NIS untuk publik (privasi)
    $aspirasi['nis'] = '••••••••••';
    $aspirasi['siswa_nama'] = 'Siswa';
    $aspirasi['kelas'] = '-';
    
    echo json_encode(['success' => true, 'aspirasi' => $aspirasi]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Error: ' . $e->getMessage()]);
}
?>