<?php
/**
 * export_pdf.php - Export data ke PDF (HTML format untuk print)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

Security::requireAdmin();

$db = getDB();

// Ambil semua data (tanpa id_pelaporan)
$stmt = $db->query("
    SELECT a.id_aspirasi, a.nis, a.lokasi, a.ket, a.foto, a.status, a.feedback, a.created_at,
           s.nama as siswa_nama, s.kelas,
           k.ket_kategori
    FROM aspirasi a 
    JOIN siswa s ON a.nis = s.nis 
    JOIN kategori k ON a.id_kategori = k.id_kategori 
    ORDER BY a.created_at DESC
");
$data = $stmt->fetchAll();

// Hitung statistik
$total = count($data);
$menunggu = count(array_filter($data, fn($d) => $d['status'] === 'Menunggu'));
$proses = count(array_filter($data, fn($d) => $d['status'] === 'Proses'));
$selesai = count(array_filter($data, fn($d) => $d['status'] === 'Selesai'));

function extractFeedbackText($feedback) {
    if (!$feedback) return '';
    $clean = preg_replace('/\n\n\[Bukti Foto:.*?\]/', '', $feedback);
    return $clean;
}

function extractFeedbackPhoto($feedback) {
    if (!$feedback) return null;
    preg_match('/\[Bukti Foto: (.*?)\]/', $feedback, $match);
    return $match[1] ?? null;
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Laporan Pengaduan - SIPADU</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; font-size: 12px; }
        h1 { color: #667eea; text-align: center; margin-bottom: 5px; }
        .subtitle { text-align: center; color: #666; margin-bottom: 20px; }
        .stats { display: flex; justify-content: space-between; margin-bottom: 20px; padding: 10px; background: #f5f5f5; border-radius: 8px; }
        .stat-box { text-align: center; flex: 1; }
        .stat-number { font-size: 20px; font-weight: bold; color: #667eea; }
        .stat-label { font-size: 11px; color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; vertical-align: top; }
        th { background: #667eea; color: white; font-weight: bold; }
        tr:nth-child(even) { background: #f9f9f9; }
        .footer { text-align: center; margin-top: 30px; font-size: 10px; color: #999; }
        .status-menunggu { color: #f59e0b; }
        .status-proses { color: #3b82f6; }
        .status-selesai { color: #10b981; }
        .feedback-img { max-width: 80px; max-height: 80px; }
        .foto-bukti { max-width: 100px; max-height: 100px; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    <h1>SIPADU - Sistem Pengaduan Sarana Sekolah</h1>
    <div class="subtitle">Laporan Pengaduan - Dicetak: <?= date('d/m/Y H:i:s') ?></div>
    
    <div class="stats">
        <div class="stat-box"><div class="stat-number"><?= $total ?></div><div class="stat-label">Total Pengaduan</div></div>
        <div class="stat-box"><div class="stat-number"><?= $menunggu ?></div><div class="stat-label">Menunggu</div></div>
        <div class="stat-box"><div class="stat-number"><?= $proses ?></div><div class="stat-label">Diproses</div></div>
        <div class="stat-box"><div class="stat-number"><?= $selesai ?></div><div class="stat-label">Selesai</div></div>
    </div>
    
    <table>
        <thead>
            <tr><th>ID</th><th>NIS</th><th>Siswa</th><th>Kelas</th><th>Kategori</th><th>Lokasi</th><th>Deskripsi</th><th>Status</th><th>Tanggal</th><th>Foto Bukti</th><th>Feedback</th><th>Bukti Feedback</th></tr>
        </thead>
        <tbody>
            <?php foreach ($data as $d): ?>
            <tr>
                <td><?= $d['id_aspirasi'] ?></td>
                <td><?= $d['nis'] ?></td>
                <td><?= htmlspecialchars($d['siswa_nama']) ?></td>
                <td><?= htmlspecialchars($d['kelas']) ?></td>
                <td><?= htmlspecialchars($d['ket_kategori']) ?></td>
                <td><?= htmlspecialchars($d['lokasi'] ?: '-') ?></td>
                <td><?= nl2br(htmlspecialchars(substr($d['ket'], 0, 150))) ?>...</td>
                <td class="status-<?= strtolower($d['status']) ?>"><?= $d['status'] ?></td>
                <td><?= date('d/m/Y', strtotime($d['created_at'])) ?></td>
                <td><?php if ($d['foto']): ?><img src="../<?= $d['foto'] ?>" class="foto-bukti" style="max-width:80px;max-height:80px;"><?php else: ?>-<?php endif; ?></td>
                <td><?= nl2br(htmlspecialchars(substr(extractFeedbackText($d['feedback']), 0, 150))) ?>...</td>
                <td><?php $fbPhoto = extractFeedbackPhoto($d['feedback']); if ($fbPhoto): ?><img src="../<?= $fbPhoto ?>" class="feedback-img" style="max-width:80px;max-height:80px;"><?php else: ?>-<?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div class="footer">
        <p>Dicetak oleh: <?= htmlspecialchars($_SESSION['username']) ?> | SIPADU - Sistem Pengaduan Sarana Sekolah</p>
    </div>
    
    <script>window.print();</script>
</body>
</html>