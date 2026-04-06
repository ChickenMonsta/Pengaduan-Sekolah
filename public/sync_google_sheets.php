<?php
// public/sync_google_sheets.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/google_sheets.php';

Security::requireAdmin();

header('Content-Type: application/json');

$db = getDB();

// Get data
$stmt = $db->query("
    SELECT a.id, u.fullname as siswa, a.kategori, a.judul, a.deskripsi, a.status, a.created_at
    FROM aspirasi a 
    JOIN users u ON a.user_id = u.id 
    ORDER BY a.created_at DESC
");
$data = $stmt->fetchAll();

$googleSheets = new GoogleSheetsIntegration();
$result = $googleSheets->exportToSheets($data);

if ($result) {
    $security = new Security($db);
    $security->logActivity($_SESSION['user_id'], 'SYNC_GOOGLE_SHEETS', 'Berhasil sync ' . count($data) . ' data');
    echo json_encode(['success' => true, 'message' => 'Data berhasil disinkronkan']);
} else {
    echo json_encode(['success' => false, 'error' => 'Gagal sync ke Google Sheets. Periksa konfigurasi API.']);
}
?>