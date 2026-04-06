<?php
/**
 * export_excel.php - Export data ke Excel (CSV format)
 * Tanpa library tambahan
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

Security::requireAdmin();

$db = getDB();

// Filter parameters sama seperti di dashboard
$filter_kategori = $_GET['kategori'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_tanggal = $_GET['tanggal'] ?? '';
$search = $_GET['search'] ?? '';

$sql = "
    SELECT a.id_aspirasi, a.id_pelaporan, a.nis, s.nama as siswa_nama, s.kelas, 
           k.ket_kategori, a.lokasi, a.ket, a.status, a.created_at
    FROM aspirasi a 
    JOIN siswa s ON a.nis = s.nis 
    JOIN kategori k ON a.id_kategori = k.id_kategori 
    WHERE 1=1
";
$params = [];

if ($filter_kategori && $filter_kategori !== 'all') {
    $sql .= " AND a.id_kategori = ?";
    $params[] = $filter_kategori;
}
if ($filter_status && $filter_status !== 'all') {
    $sql .= " AND a.status = ?";
    $params[] = $filter_status;
}
if ($filter_tanggal) {
    $sql .= " AND DATE(a.created_at) = ?";
    $params[] = $filter_tanggal;
}
if ($search) {
    $sql .= " AND (a.ket LIKE ? OR s.nama LIKE ? OR a.lokasi LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$sql .= " ORDER BY a.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll();

// Set headers untuk download CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="laporan_pengaduan_' . date('Y-m-d') . '.csv"');

// Buat output
$output = fopen('php://output', 'w');

// Header kolom
fputcsv($output, ['ID', 'ID Pelaporan', 'NIS', 'Nama Siswa', 'Kelas', 'Kategori', 'Lokasi', 'Deskripsi', 'Status', 'Tanggal']);

// Data
foreach ($data as $row) {
    fputcsv($output, [
        $row['id_aspirasi'],
        $row['id_pelaporan'],
        $row['nis'],
        $row['siswa_nama'],
        $row['kelas'],
        $row['ket_kategori'],
        $row['lokasi'] ?? '',
        $row['ket'],
        $row['status'],
        date('d/m/Y H:i', strtotime($row['created_at']))
    ]);
}

fclose($output);
exit();
?>