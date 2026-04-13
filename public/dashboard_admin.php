<?php
/**
 * dashboard_admin.php - Dashboard Admin LENGKAP
 * Fitur: Filter, Export Excel/PDF, Upload Feedback Foto, Chart, Manajemen Pengaduan
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

Security::requireAdmin();

$db = getDB();
$security = new Security($db);

$success = '';
$error = '';

// Get kategori list untuk filter
$kategori_list = $db->query("SELECT * FROM kategori ORDER BY id_kategori")->fetchAll();

// ==============================================
// PROSES POST (Update Status, Feedback, Delete)
// ==============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        // Update Status
        if ($_POST['action'] === 'update_status') {
            $id_aspirasi = (int)$_POST['id_aspirasi'];
            $status = Security::sanitize($_POST['status']);
            
            $stmt = $db->prepare("UPDATE aspirasi SET status = ? WHERE id_aspirasi = ?");
            $stmt->execute([$status, $id_aspirasi]);
            
            $security->logActivity('admin', $_SESSION['user_id'], 'UPDATE_STATUS', "ID: $id_aspirasi -> $status");
            $success = 'Status berhasil diupdate';
        }
        
        // Tambah/Edit Feedback dengan Upload Foto
        if ($_POST['action'] === 'tambah_feedback') {
            $id_aspirasi = (int)$_POST['id_aspirasi'];
            $feedback = Security::sanitize($_POST['feedback']);
            
            // Handle upload foto feedback
            $feedback_foto = null;
            if (isset($_FILES['feedback_foto']) && $_FILES['feedback_foto']['error'] === UPLOAD_ERR_OK) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $ext = strtolower(pathinfo($_FILES['feedback_foto']['name'], PATHINFO_EXTENSION));
                
                if (in_array($ext, $allowed) && $_FILES['feedback_foto']['size'] <= 2 * 1024 * 1024) {
                    $upload_dir = __DIR__ . '/../uploads/feedback/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    $feedback_foto = 'uploads/feedback/' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                    move_uploaded_file($_FILES['feedback_foto']['tmp_name'], __DIR__ . '/../' . $feedback_foto);
                }
            }
            
            // Append foto ke feedback text jika ada
            if ($feedback_foto) {
                $feedback .= "\n\n[Bukti Foto: " . $feedback_foto . "]";
            }
            
            $stmt = $db->prepare("UPDATE aspirasi SET feedback = ? WHERE id_aspirasi = ?");
            $stmt->execute([$feedback, $id_aspirasi]);
            
            $security->logActivity('admin', $_SESSION['user_id'], 'TAMBAH_FEEDBACK', "ID: $id_aspirasi");
            $success = 'Feedback berhasil dikirim';
        }
        
        // Hapus Pengaduan
        if ($_POST['action'] === 'delete_aspirasi') {
            $id_aspirasi = (int)$_POST['id_aspirasi'];
            
            // Hapus file foto jika ada
            $stmt = $db->prepare("SELECT foto FROM aspirasi WHERE id_aspirasi = ?");
            $stmt->execute([$id_aspirasi]);
            $foto = $stmt->fetchColumn();
            
            if ($foto && file_exists(__DIR__ . '/../' . $foto)) {
                unlink(__DIR__ . '/../' . $foto);
            }
            
            $stmt = $db->prepare("DELETE FROM aspirasi WHERE id_aspirasi = ?");
            $stmt->execute([$id_aspirasi]);
            
            $security->logActivity('admin', $_SESSION['user_id'], 'DELETE_ASPIRASI', "ID: $id_aspirasi");
            $success = 'Pengaduan berhasil dihapus';
        }
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// ==============================================
// FILTER PARAMETERS
// ==============================================
$filter_kategori = $_GET['kategori'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_tanggal = $_GET['tanggal'] ?? '';
$search = $_GET['search'] ?? '';

// ==============================================
// BUILD QUERY - DENGAN NO_HP
// ==============================================
$sql = "
    SELECT a.*, a.no_hp, s.nama as siswa_nama, s.kelas, k.ket_kategori 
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
    $sql .= " AND (a.ket LIKE ? OR s.nama LIKE ? OR a.lokasi LIKE ? OR a.no_hp LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$sql .= " ORDER BY a.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$aspirasi_list = $stmt->fetchAll();

// ==============================================
// STATISTIK UNTUK CHART
// ==============================================

// Statistik status
$stmt = $db->query("
    SELECT 
        SUM(CASE WHEN status = 'Menunggu' THEN 1 ELSE 0 END) as menunggu,
        SUM(CASE WHEN status = 'Proses' THEN 1 ELSE 0 END) as proses,
        SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END) as selesai,
        COUNT(*) as total
    FROM aspirasi
");
$stats = $stmt->fetch();

// Hitung persentase progres
$progress_percent = $stats['total'] > 0 ? round(($stats['selesai'] / $stats['total']) * 100) : 0;

// Statistik per kategori
$kategori_stats = $db->query("
    SELECT k.ket_kategori, COUNT(a.id_aspirasi) as total 
    FROM kategori k
    LEFT JOIN aspirasi a ON k.id_kategori = a.id_kategori
    GROUP BY k.id_kategori
")->fetchAll();

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Waduh!</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * { font-family: 'Inter', sans-serif; }
        
        body {
            background: linear-gradient(135deg, #0f0c29 0%, #1a1a3a 100%);
            min-height: 100vh;
        }
        
        .glass-card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.3s ease;
        }
        
        .glass-card:hover {
            border-color: rgba(102, 126, 234, 0.5);
            transform: translateY(-2px);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-Menunggu {
            background: rgba(245, 158, 11, 0.2);
            color: #fbbf24;
        }
        
        .status-Proses {
            background: rgba(59, 130, 246, 0.2);
            color: #60a5fa;
        }
        
        .status-Selesai {
            background: rgba(34, 197, 94, 0.2);
            color: #4ade80;
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            backdrop-filter: blur(5px);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        
        .modal.active {
            display: flex;
        }
        
        .input-field {
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 12px;
            padding: 10px 14px;
            color: white;
            width: 100%;
            transition: all 0.3s;
        }
        
        .input-field:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.2);
        }
        
        select.input-field option {
            background: #1a1a3a;
        }
        
        .stat-card {
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            background: rgba(255, 255, 255, 0.1);
        }
        
        .table-wrapper {
            overflow-x: auto;
        }
        
        table {
            min-width: 1100px;
        }
        
        .progress-bar {
            height: 10px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #10b981, #059669);
            border-radius: 10px;
            transition: width 0.5s ease;
        }
        
        .feedback-img {
            max-width: 100px;
            max-height: 100px;
            border-radius: 8px;
            cursor: pointer;
            margin-top: 8px;
        }
        
        .custom-logo {
            width: 35px;
            height: 35px;
            object-fit: contain;
            border-radius: 8px;
        }
        
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 10px;
        }
        
        ::-webkit-scrollbar-thumb {
            background: rgba(102, 126, 234, 0.5);
            border-radius: 10px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: #667eea;
        }
        
        .whatsapp-link {
            color: #25D366;
            transition: all 0.2s;
        }
        
        .whatsapp-link:hover {
            color: #128C7E;
            transform: scale(1.1);
        }
    </style>
</head>
<body>
    <div class="relative z-10">
        
        <!-- ============================================== -->
        <!-- NAVIGATION BAR -->
        <!-- ============================================== -->
        <nav class="glass-card mx-4 mt-4 px-6 py-3 sticky top-0 z-50">
            <div class="flex justify-between items-center flex-wrap gap-3">
                
                <!-- Logo dan Nama -->
                <div class="flex items-center space-x-3">
                    <img src="assets/logo.png" 
                         alt="Logo Waduh!" 
                         class="custom-logo"
                         onerror="this.src='https://placehold.co/35x35/667eea/white?text=W'">
                    <div>
                        <span class="font-bold text-lg text-white">Waduh! Admin</span>
                        <span class="text-xs text-gray-400 ml-2">Panel Administrator</span>
                    </div>
                </div>
                
                <!-- Menu Navigasi -->
                <div class="flex items-center space-x-4 flex-wrap gap-2">
                    <a href="manajemen_siswa.php" class="px-4 py-2 rounded-xl bg-indigo-500/20 hover:bg-indigo-500/30 transition text-sm text-white">
                        <i class="fas fa-users"></i> Manajemen Siswa
                    </a>
                    <a href="verifikasi_siswa.php" class="px-4 py-2 rounded-xl bg-green-500/20 hover:bg-green-500/30 transition text-sm text-white">
                        <i class="fas fa-user-check"></i> Verifikasi
                    </a>
                    <a href="kategori.php" class="px-4 py-2 rounded-xl bg-purple-500/20 hover:bg-purple-500/30 transition text-sm text-white">
                        <i class="fas fa-tags"></i> Kategori
                    </a>
                    <a href="kelas.php" class="px-4 py-2 rounded-xl bg-yellow-500/20 hover:bg-yellow-500/30 transition text-sm text-white">
                        <i class="fas fa-building"></i> Kelas
                    </a>
                </div>
                
                <!-- User Info dan Logout -->
                <div class="flex items-center space-x-4">
                    <div class="text-right hidden md:block">
                        <div class="font-semibold text-sm text-white">
                            <?= Security::escape($_SESSION['username'] ?? $_SESSION['fullname'] ?? 'Administrator') ?>
                        </div>
                        <div class="text-xs text-gray-400">Administrator</div>
                    </div>
                    <a href="logout.php" class="px-4 py-2 rounded-xl bg-red-500/20 hover:bg-red-500/30 transition flex items-center gap-2 text-sm text-white">
                        <i class="fas fa-sign-out-alt"></i>
                        <span class="hidden sm:inline">Logout</span>
                    </a>
                </div>
            </div>
        </nav>
        
        <!-- ============================================== -->
        <!-- MAIN CONTENT -->
        <!-- ============================================== -->
        <main class="container mx-auto px-4 py-6">
            
            <!-- Judul Halaman -->
            <h1 class="text-2xl font-bold mb-6 text-white">Dashboard Administrator</h1>
            
            <!-- ============================================== -->
            <!-- STATISTICS CARDS -->
            <!-- ============================================== -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                
                <div class="glass-card p-4 text-center stat-card">
                    <i class="fas fa-clipboard-list text-2xl text-blue-400 mb-2"></i>
                    <div class="text-2xl font-bold text-white"><?= $stats['total'] ?></div>
                    <div class="text-gray-400 text-xs">Total Pengaduan</div>
                </div>
                
                <div class="glass-card p-4 text-center stat-card">
                    <i class="fas fa-clock text-2xl text-yellow-400 mb-2"></i>
                    <div class="text-2xl font-bold text-white"><?= $stats['menunggu'] ?></div>
                    <div class="text-gray-400 text-xs">Menunggu</div>
                </div>
                
                <div class="glass-card p-4 text-center stat-card">
                    <i class="fas fa-spinner fa-spin text-2xl text-blue-400 mb-2"></i>
                    <div class="text-2xl font-bold text-white"><?= $stats['proses'] ?></div>
                    <div class="text-gray-400 text-xs">Diproses</div>
                </div>
                
                <div class="glass-card p-4 text-center stat-card">
                    <i class="fas fa-check-circle text-2xl text-green-400 mb-2"></i>
                    <div class="text-2xl font-bold text-white"><?= $stats['selesai'] ?></div>
                    <div class="text-gray-400 text-xs">Selesai</div>
                </div>
            </div>
            
            <!-- ============================================== -->
            <!-- CHARTS ROW -->
            <!-- ============================================== -->
            <div class="grid md:grid-cols-2 gap-6 mb-6">
                
                <!-- Chart Kategori -->
                <div class="glass-card p-5">
                    <h3 class="font-semibold mb-4 flex items-center gap-2 text-sm text-white">
                        <i class="fas fa-chart-pie text-blue-400"></i> Statistik per Kategori
                    </h3>
                    <canvas id="kategoriChart" height="180"></canvas>
                </div>
                
                <!-- Chart Progres -->
                <div class="glass-card p-5">
                    <h3 class="font-semibold mb-4 flex items-center gap-2 text-sm text-white">
                        <i class="fas fa-chart-line text-green-400"></i> Progres Penyelesaian
                    </h3>
                    
                    <div class="text-center mb-4">
                        <div class="text-4xl font-bold text-green-400"><?= $progress_percent ?>%</div>
                        <div class="text-gray-400 text-sm mt-1">Pengaduan Selesai</div>
                    </div>
                    
                    <div class="progress-bar mb-3">
                        <div class="progress-fill" style="width: <?= $progress_percent ?>%"></div>
                    </div>
                    
                    <div class="flex justify-between text-xs text-gray-400">
                        <span><i class="fas fa-hourglass-half mr-1"></i> Belum: <?= $stats['total'] - $stats['selesai'] ?></span>
                        <span><i class="fas fa-check-circle mr-1"></i> Selesai: <?= $stats['selesai'] ?></span>
                    </div>
                    
                    <div class="mt-4 pt-3 border-t border-white/10">
                        <div class="flex justify-between text-xs">
                            <div>
                                <span class="inline-block w-2 h-2 rounded-full bg-yellow-400 mr-1"></span>
                                <span class="text-gray-400">Menunggu: <?= $stats['menunggu'] ?></span>
                            </div>
                            <div>
                                <span class="inline-block w-2 h-2 rounded-full bg-blue-400 mr-1"></span>
                                <span class="text-gray-400">Diproses: <?= $stats['proses'] ?></span>
                            </div>
                            <div>
                                <span class="inline-block w-2 h-2 rounded-full bg-green-400 mr-1"></span>
                                <span class="text-gray-400">Selesai: <?= $stats['selesai'] ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- ============================================== -->
            <!-- EXPORT BUTTONS -->
            <!-- ============================================== -->
            <div class="flex flex-wrap gap-3 mb-6">
                <button onclick="exportToExcel()" class="btn-primary px-4 py-2 rounded-xl flex items-center gap-2 text-sm text-white">
                    <i class="fas fa-file-excel"></i> Export ke Excel
                </button>
                <button onclick="window.location.href='export_pdf.php'" class="px-4 py-2 rounded-xl bg-red-600/30 hover:bg-red-600/50 flex items-center gap-2 text-sm text-white">
                    <i class="fas fa-file-pdf"></i> Export ke PDF
                </button>
            </div>
            
            <!-- ============================================== -->
            <!-- ALERT MESSAGES -->
            <!-- ============================================== -->
            <?php if ($error): ?>
                <div class="mb-4 p-3 rounded-lg bg-red-500/20 border border-red-500/50 text-red-300 text-sm">
                    <i class="fas fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="mb-4 p-3 rounded-lg bg-green-500/20 border border-green-500/50 text-green-300 text-sm">
                    <i class="fas fa-check-circle mr-2"></i> <?= htmlspecialchars($success) ?>
                </div>
            <?php endif; ?>
            
            <!-- ============================================== -->
            <!-- FILTER FORM -->
            <!-- ============================================== -->
            <div class="glass-card p-4 mb-6">
                <form method="GET" class="grid md:grid-cols-5 gap-3">
                    <input type="text" 
                           name="search" 
                           placeholder="Cari siswa/lokasi/deskripsi/no HP..." 
                           value="<?= htmlspecialchars($search) ?>" 
                           class="input-field text-sm">
                    
                    <select name="kategori" class="input-field text-sm">
                        <option value="all">Semua Kategori</option>
                        <?php foreach ($kategori_list as $k): ?>
                            <option value="<?= $k['id_kategori'] ?>" <?= $filter_kategori == $k['id_kategori'] ? 'selected' : '' ?>>
                                <?= Security::escape($k['ket_kategori']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <select name="status" class="input-field text-sm">
                        <option value="all">Semua Status</option>
                        <option value="Menunggu" <?= $filter_status === 'Menunggu' ? 'selected' : '' ?>>Menunggu</option>
                        <option value="Proses" <?= $filter_status === 'Proses' ? 'selected' : '' ?>>Diproses</option>
                        <option value="Selesai" <?= $filter_status === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                    </select>
                    
                    <input type="date" 
                           name="tanggal" 
                           value="<?= htmlspecialchars($filter_tanggal) ?>" 
                           class="input-field text-sm">
                    
                    <button type="submit" class="btn-primary px-3 py-2 rounded-xl flex items-center justify-center gap-2 text-sm text-white">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                </form>
            </div>
            
            <!-- ============================================== -->
            <!-- TABEL ASPIRASI DENGAN NO HP -->
            <!-- ============================================== -->
            <div class="glass-card p-4 table-wrapper">
                <table class="w-full text-sm">
                    <thead class="border-b border-white/10">
                        <tr class="text-left text-gray-400 text-xs">
                            <th class="pb-2">ID</th>
                            <th class="pb-2">NIS</th>
                            <th class="pb-2">Siswa</th>
                            <th class="pb-2">Kelas</th>
                            <th class="pb-2">No. HP</th>
                            <th class="pb-2">Kategori</th>
                            <th class="pb-2">Lokasi</th>
                            <th class="pb-2">Deskripsi</th>
                            <th class="pb-2">Status</th>
                            <th class="pb-2">Tanggal</th>
                            <th class="pb-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($aspirasi_list)): ?>
                            <tr>
                                <td colspan="11" class="text-center py-8 text-gray-400">
                                    <i class="fas fa-inbox text-3xl mb-2 block"></i>
                                    Tidak ada data pengaduan
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($aspirasi_list as $a): ?>
                                <tr class="border-b border-white/5 hover:bg-white/5">
                                    <td class="py-2 text-white">#<?= $a['id_aspirasi'] ?></td>
                                    <td class="py-2 text-white"><?= $a['nis'] ?></td>
                                    <td class="py-2 text-white"><?= Security::escape($a['siswa_nama']) ?></td>
                                    <td class="py-2 text-white"><?= Security::escape($a['kelas']) ?></td>
                                    <td class="py-2">
                                        <?php if (!empty($a['no_hp'])): ?>
                                            <a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $a['no_hp']) ?>" 
                                               target="_blank" 
                                               class="whatsapp-link inline-flex items-center gap-1 text-sm hover:underline"
                                               title="Chat via WhatsApp">
                                                <i class="fab fa-whatsapp"></i> <?= Security::escape($a['no_hp']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-gray-500 text-xs">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-2 text-white"><?= Security::escape($a['ket_kategori']) ?></td>
                                    <td class="py-2 text-white"><?= Security::escape($a['lokasi'] ?: '-') ?></td>
                                    <td class="py-2 max-w-[200px] truncate text-white" title="<?= Security::escape($a['ket']) ?>">
                                        <?= substr(Security::escape($a['ket']), 0, 40) ?>...
                                    </td>
                                    <td class="py-2">
                                        <form method="POST" class="inline-block">
                                            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="id_aspirasi" value="<?= $a['id_aspirasi'] ?>">
                                            <select name="status" 
                                                    onchange="this.form.submit()" 
                                                    class="status-badge status-<?= $a['status'] ?> border-0 text-xs cursor-pointer">
                                                <option value="Menunggu" <?= $a['status'] === 'Menunggu' ? 'selected' : '' ?>>Menunggu</option>
                                                <option value="Proses" <?= $a['status'] === 'Proses' ? 'selected' : '' ?>>Proses</option>
                                                <option value="Selesai" <?= $a['status'] === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                                            </select>
                                        </form>
                                    </td>
                                    <td class="py-2 text-xs text-white"><?= date('d/m/Y', strtotime($a['created_at'])) ?></td>
                                    <td class="py-2">
                                        <button onclick="detailAspirasi(<?= $a['id_aspirasi'] ?>)" 
                                                class="text-blue-400 mr-2 hover:text-blue-300 text-sm">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <form method="POST" class="inline-block" onsubmit="return confirm('Yakin ingin menghapus pengaduan ini?')">
                                            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                            <input type="hidden" name="action" value="delete_aspirasi">
                                            <input type="hidden" name="id_aspirasi" value="<?= $a['id_aspirasi'] ?>">
                                            <button type="submit" class="text-red-400 hover:text-red-300 text-sm">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    
    <!-- ============================================== -->
    <!-- MODAL DETAIL ASPIRASI -->
    <!-- ============================================== -->
    <div id="detailModal" class="modal">
        <div class="glass-card w-full max-w-3xl mx-4 p-5 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-bold flex items-center gap-2 text-white">
                    <i class="fas fa-file-alt text-blue-400"></i> Detail Pengaduan
                </h2>
                <button onclick="closeModal('detailModal')" class="text-gray-400 hover:text-white text-2xl">&times;</button>
            </div>
            <div id="detailContent">
                <div class="text-center py-8">
                    <i class="fas fa-spinner fa-spin text-2xl"></i>
                    <p class="mt-2 text-gray-400">Memuat data...</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- ============================================== -->
    <!-- JAVASCRIPT -->
    <!-- ============================================== -->
    <script>
        // Chart Kategori
        const kategoriLabels = <?= json_encode(array_column($kategori_stats, 'ket_kategori')) ?>;
        const kategoriData = <?= json_encode(array_column($kategori_stats, 'total')) ?>;
        
        new Chart(document.getElementById('kategoriChart'), {
            type: 'doughnut',
            data: {
                labels: kategoriLabels,
                datasets: [{
                    data: kategoriData,
                    backgroundColor: ['#667eea', '#f59e0b', '#10b981', '#ef4444', '#8b5cf6', '#ec4899', '#06b6d4'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        labels: {
                            color: '#9ca3af',
                            font: { size: 10 }
                        }
                    }
                }
            }
        });
        
        // Fungsi Modal
        function openModal(id) {
            document.getElementById(id).classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
        // Fungsi extract feedback text (tanpa foto)
        function extractFeedbackText(feedback) {
            if (!feedback) return '';
            const photoMatch = feedback.match(/\n\n\[Bukti Foto:.*?\]/);
            if (photoMatch) {
                return feedback.replace(photoMatch[0], '');
            }
            return feedback;
        }
        
        // Fungsi extract foto dari feedback
        function extractFeedbackPhoto(feedback) {
            if (!feedback) return null;
            const match = feedback.match(/\[Bukti Foto: (.*?)\]/);
            return match ? match[1] : null;
        }
        
        // Fungsi ambil detail aspirasi
        async function detailAspirasi(id) {
            openModal('detailModal');
            
            try {
                const response = await fetch(`get_aspirasi_detail.php?id=${id}`);
                const data = await response.json();
                
                if (data.success) {
                    const statusClass = 'status-' + data.aspirasi.status;
                    let statusIcon = '';
                    if (data.aspirasi.status === 'Menunggu') statusIcon = '⏳';
                    else if (data.aspirasi.status === 'Proses') statusIcon = '🔄';
                    else if (data.aspirasi.status === 'Selesai') statusIcon = '✅';
                    
                    const feedbackText = extractFeedbackText(data.aspirasi.feedback);
                    const feedbackPhoto = extractFeedbackPhoto(data.aspirasi.feedback);
                    
                    let noHpDisplay = data.aspirasi.no_hp ? 
                        `<a href="https://wa.me/${data.aspirasi.no_hp.replace(/[^0-9]/g, '')}" target="_blank" class="text-green-400 hover:underline">
                            <i class="fab fa-whatsapp"></i> ${data.aspirasi.no_hp}
                        </a>` : '-';
                    
                    let html = `
                        <div class="space-y-4">
                            <div class="grid md:grid-cols-2 gap-3">
                                <div>
                                    <label class="text-gray-400 text-xs">ID Laporan</label>
                                    <div class="font-semibold text-sm text-white">#${data.aspirasi.id_aspirasi}</div>
                                </div>
                                <div>
                                    <label class="text-gray-400 text-xs">Status</label>
                                    <div><span class="status-badge ${statusClass} text-xs">${statusIcon} ${data.aspirasi.status}</span></div>
                                </div>
                                <div>
                                    <label class="text-gray-400 text-xs">NIS Siswa</label>
                                    <div class="text-sm text-white">${data.aspirasi.nis}</div>
                                </div>
                                <div>
                                    <label class="text-gray-400 text-xs">Nama Siswa</label>
                                    <div class="font-semibold text-sm text-white">${data.aspirasi.siswa_nama}</div>
                                </div>
                                <div>
                                    <label class="text-gray-400 text-xs">Kelas</label>
                                    <div class="text-sm text-white">${data.aspirasi.kelas}</div>
                                </div>
                                <div>
                                    <label class="text-gray-400 text-xs">No. HP</label>
                                    <div class="text-sm text-white">${noHpDisplay}</div>
                                </div>
                                <div>
                                    <label class="text-gray-400 text-xs">Kategori</label>
                                    <div class="text-sm text-white">${data.aspirasi.ket_kategori}</div>
                                </div>
                                <div>
                                    <label class="text-gray-400 text-xs">Lokasi</label>
                                    <div class="text-sm text-white">${data.aspirasi.lokasi || '-'}</div>
                                </div>
                                <div>
                                    <label class="text-gray-400 text-xs">Tanggal Pengaduan</label>
                                    <div class="text-sm text-white">${new Date(data.aspirasi.created_at).toLocaleString('id-ID')}</div>
                                </div>
                            </div>
                            
                            <div>
                                <label class="text-gray-400 text-xs">Deskripsi Pengaduan</label>
                                <div class="bg-white/5 p-2 rounded-lg mt-1 text-sm text-white">${data.aspirasi.ket}</div>
                            </div>
                    `;
                    
                    if (data.aspirasi.foto) {
                        html += `
                            <div>
                                <label class="text-gray-400 text-xs">Foto Bukti Pengaduan</label>
                                <div class="mt-1">
                                    <img src="../${data.aspirasi.foto}" class="max-w-full rounded-lg max-h-48 object-cover cursor-pointer" 
                                         onclick="window.open('../${data.aspirasi.foto}', '_blank')">
                                </div>
                            </div>
                        `;
                    }
                    
                    html += `
                            <div>
                                <label class="text-gray-400 text-xs">Feedback Admin</label>
                                <div class="bg-purple-500/10 p-2 rounded-lg mt-1 text-sm text-gray-300">
                                    ${feedbackText ? feedbackText.replace(/\n/g, '<br>') : '<span class="text-gray-500">Belum ada feedback</span>'}
                                </div>
                    `;
                    
                    if (feedbackPhoto) {
                        html += `
                                <div class="mt-1">
                                    <img src="../${feedbackPhoto}" class="feedback-img" onclick="window.open('../${feedbackPhoto}', '_blank')">
                                </div>
                        `;
                    }
                    
                    html += `
                            </div>
                            
                            <form method="POST" enctype="multipart/form-data" class="mt-4">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="action" value="tambah_feedback">
                                <input type="hidden" name="id_aspirasi" value="${id}">
                                <label class="block text-gray-400 text-xs mb-2">Tambah/Edit Feedback</label>
                                <textarea name="feedback" class="input-field mb-2 text-sm" placeholder="Tulis feedback untuk siswa..." rows="3">${feedbackText || ''}</textarea>
                                <label class="block text-gray-400 text-xs mb-2">Upload Bukti Foto (Opsional)</label>
                                <input type="file" name="feedback_foto" accept="image/*" class="input-field text-sm">
                                <p class="text-gray-500 text-xs mt-1">Format: JPG, PNG, GIF, WEBP (Maks 2MB)</p>
                                <button type="submit" class="btn-primary px-4 py-2 rounded-xl text-sm mt-3 text-white">Kirim Feedback</button>
                            </form>
                        </div>
                    `;
                    
                    document.getElementById('detailContent').innerHTML = html;
                } else {
                    document.getElementById('detailContent').innerHTML = `
                        <div class="text-center py-8 text-red-400">
                            <i class="fas fa-exclamation-triangle text-3xl mb-2"></i>
                            <p>${data.error || 'Gagal memuat detail pengaduan'}</p>
                        </div>
                    `;
                }
            } catch (err) {
                document.getElementById('detailContent').innerHTML = `
                    <div class="text-center py-8 text-red-400">
                        <i class="fas fa-exclamation-triangle text-3xl mb-2"></i>
                        <p>Terjadi kesalahan: ${err.message}</p>
                    </div>
                `;
            }
        }
        
        // Export ke Excel
        function exportToExcel() {
            window.location.href = 'export_excel.php' + window.location.search;
        }
        
        // Tutup modal dengan ESC
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal').forEach(m => m.classList.remove('active'));
                document.body.style.overflow = 'auto';
            }
        });
        
        // Tutup modal klik di luar
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', (e) => {
                if (e.target === modal) {
                    modal.classList.remove('active');
                    document.body.style.overflow = 'auto';
                }
            });
        });
    </script>
</body>
</html>