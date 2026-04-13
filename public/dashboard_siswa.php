<?php
/**
 * dashboard_siswa.php - Dashboard Siswa IMPROVED
 * Dengan cek status verifikasi - belum verifikasi tidak bisa buat pengaduan
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

Security::requireSiswa();

$db = getDB();
$nis = $_SESSION['user_id'];
$security = new Security($db);

$success = '';
$error = '';

// Cek status verifikasi siswa
$stmt = $db->prepare("SELECT status_verifikasi, nama, kelas, no_hp FROM siswa WHERE nis = ?");
$stmt->execute([$nis]);
$siswa = $stmt->fetch();

if (!$siswa) {
    // Jika data siswa tidak ditemukan
    session_destroy();
    header('Location: login.php?error=Akun tidak ditemukan');
    exit();
}

$status_verifikasi = $siswa['status_verifikasi'] ?? 'menunggu';

// ==============================================
// PROSES TAMBAH PENGADUAN (HANYA JIKA TERVERIFIKASI)
// ==============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah_pengaduan') {
    // Cek apakah sudah terverifikasi
    if ($status_verifikasi !== 'terverifikasi') {
        $_SESSION['form_error'] = 'Akun Anda belum diverifikasi oleh admin. Silakan tunggu verifikasi terlebih dahulu.';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();
    }
    
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        $security->checkRateLimit($nis);
        
        $id_kategori = (int)$_POST['id_kategori'];
        $lokasi = Security::sanitize($_POST['lokasi']);
        $ket = Security::sanitize($_POST['ket']);
        $no_hp = Security::sanitize($_POST['no_hp']);
        
        if (empty($ket)) {
            throw new Exception('Deskripsi pengaduan wajib diisi');
        }
        
        // Handle file upload
        $foto_path = null;
        if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed) && $_FILES['foto']['size'] <= 2 * 1024 * 1024) {
                $upload_dir = __DIR__ . '/../uploads/';
                if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
                $foto_path = 'uploads/' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                move_uploaded_file($_FILES['foto']['tmp_name'], __DIR__ . '/../' . $foto_path);
            }
        }
        
        $stmt = $db->prepare("
            INSERT INTO aspirasi (nis, id_kategori, lokasi, ket, no_hp, foto, status, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, 'Menunggu', NOW())
        ");
        $stmt->execute([$nis, $id_kategori, $lokasi, $ket, $no_hp, $foto_path]);
        
        $last_id = $db->lastInsertId();
        $security->logActivity('siswa', $nis, 'TAMBAH_ASPIRASI', "ID: $last_id");
        
        $_SESSION['form_success'] = 'Pengaduan berhasil dikirim!';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();
        
    } catch (Exception $e) {
        $_SESSION['form_error'] = $e->getMessage();
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();
    }
}

// Tampilkan pesan
if (isset($_SESSION['form_success'])) {
    $success = $_SESSION['form_success'];
    unset($_SESSION['form_success']);
}
if (isset($_SESSION['form_error'])) {
    $error = $_SESSION['form_error'];
    unset($_SESSION['form_error']);
}

// Get kategori list
$kategori_list = $db->query("SELECT * FROM kategori ORDER BY id_kategori")->fetchAll();

// Ambil data aspirasi user (hanya jika terverifikasi atau sudah punya data)
$stmt = $db->prepare("
    SELECT a.*, k.ket_kategori 
    FROM aspirasi a 
    JOIN kategori k ON a.id_kategori = k.id_kategori
    WHERE a.nis = ? 
    ORDER BY a.created_at DESC
");
$stmt->execute([$nis]);
$aspirasi_list = $stmt->fetchAll();

// Hitung statistik
$total_aspirasi = count($aspirasi_list);
$menunggu = count(array_filter($aspirasi_list, fn($a) => $a['status'] === 'Menunggu'));
$proses = count(array_filter($aspirasi_list, fn($a) => $a['status'] === 'Proses'));
$selesai = count(array_filter($aspirasi_list, fn($a) => $a['status'] === 'Selesai'));

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Siswa - Waduh!</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * { font-family: 'Inter', sans-serif; }
        body {
            background: linear-gradient(135deg, #0f0c29 0%, #1a1a3a 100%);
            min-height: 100vh;
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.08);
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
        .btn-disabled {
            background: #4a5568;
            cursor: not-allowed;
        }
        .btn-disabled:hover {
            transform: none;
            box-shadow: none;
        }
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }
        .status-Menunggu { background: rgba(245, 158, 11, 0.2); color: #fbbf24; }
        .status-Proses { background: rgba(59, 130, 246, 0.2); color: #60a5fa; }
        .status-Selesai { background: rgba(34, 197, 94, 0.2); color: #4ade80; }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            backdrop-filter: blur(5px);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        .modal.active { display: flex; }
        .input-field {
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: 12px;
            padding: 12px 16px;
            color: white;
            width: 100%;
            transition: all 0.3s;
        }
        .input-field:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.2);
        }
        textarea.input-field {
            resize: vertical;
            min-height: 100px;
        }
        select.input-field option {
            background: #1a1a3a;
        }
        .stat-card {
            transition: all 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            background: rgba(255,255,255,0.1);
        }
        .custom-logo {
            width: 35px;
            height: 35px;
            object-fit: contain;
            border-radius: 8px;
        }
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            animation: slideIn 0.3s ease-out;
        }
        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        .toast-success { background: linear-gradient(135deg, #10b981, #059669); }
        .toast-error { background: linear-gradient(135deg, #ef4444, #dc2626); }
        .feedback-img {
            max-width: 100px;
            max-height: 100px;
            border-radius: 8px;
            cursor: pointer;
            margin-top: 8px;
        }
        .warning-banner {
            background: linear-gradient(135deg, #f59e0b, #d97706);
        }
    </style>
</head>
<body class="relative">
    <div class="relative z-10">
        <!-- Navigation -->
        <nav class="glass-card mx-4 mt-4 px-6 py-3 sticky top-0 z-50">
            <div class="flex justify-between items-center flex-wrap gap-3">
                <div class="flex items-center space-x-3">
                    <img src="assets/logo.png" 
                         alt="Logo" 
                         class="custom-logo"
                         onerror="this.src='https://placehold.co/35x35/667eea/white?text=W'">
                    <div>
                        <span class="font-bold text-lg text-white">Waduh!</span>
                        <span class="text-xs text-gray-400 ml-2">Siswa Panel</span>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="text-right hidden md:block">
                        <div class="font-semibold text-white text-sm"><?= Security::escape($siswa['nama']) ?></div>
                        <div class="text-xs text-gray-400">NIS: <?= $nis ?> | Kelas: <?= Security::escape($siswa['kelas']) ?></div>
                    </div>
                    <a href="logout.php" class="px-4 py-2 rounded-xl bg-red-500/20 hover:bg-red-500/30 transition flex items-center gap-2 text-sm text-white">
                        <i class="fas fa-sign-out-alt"></i> <span class="hidden sm:inline">Logout</span>
                    </a>
                </div>
            </div>
        </nav>
        
        <main class="container mx-auto px-4 py-6">
            
            <!-- ============================================== -->
            <!-- WARNING BANNER - Jika Belum Terverifikasi -->
            <!-- ============================================== -->
            <?php if ($status_verifikasi === 'menunggu'): ?>
                <div class="mb-6 p-4 rounded-xl warning-banner text-white">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-clock fa-spin text-2xl"></i>
                        <div class="flex-1">
                            <h3 class="font-bold">Akun Anda Menunggu Verifikasi</h3>
                            <p class="text-sm opacity-90">Akun Anda sedang dalam proses verifikasi oleh admin. Anda belum dapat membuat pengaduan baru sampai akun diverifikasi.</p>
                        </div>
                        <i class="fas fa-shield-alt text-3xl opacity-50"></i>
                    </div>
                </div>
            <?php elseif ($status_verifikasi === 'ditolak'): ?>
                <div class="mb-6 p-4 rounded-xl bg-red-600 text-white">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-times-circle text-2xl"></i>
                        <div class="flex-1">
                            <h3 class="font-bold">Akun Ditolak</h3>
                            <p class="text-sm opacity-90">Maaf, pendaftaran Anda ditolak oleh admin. Silakan hubungi admin sekolah untuk informasi lebih lanjut.</p>
                        </div>
                        <i class="fas fa-frown text-3xl opacity-50"></i>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Welcome Section -->
            <div class="mb-6 text-center">
                <h1 class="text-2xl md:text-3xl font-bold mb-2 text-white">
                    Halo, <span class="bg-gradient-to-r from-blue-400 to-purple-400 bg-clip-text text-transparent"><?= Security::escape($siswa['nama']) ?></span>
                </h1>
                <p class="text-gray-400 text-sm">Sampaikan aspirasi dan pantau status pengaduanmu</p>
            </div>
            
            <!-- Stats Cards -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
                <div class="glass-card p-3 text-center stat-card">
                    <i class="fas fa-clipboard-list text-xl text-blue-400 mb-1"></i>
                    <div class="text-xl font-bold text-white"><?= $total_aspirasi ?></div>
                    <div class="text-gray-400 text-xs">Total Pengaduan</div>
                </div>
                <div class="glass-card p-3 text-center stat-card">
                    <i class="fas fa-clock text-xl text-yellow-400 mb-1"></i>
                    <div class="text-xl font-bold text-white"><?= $menunggu ?></div>
                    <div class="text-gray-400 text-xs">Menunggu</div>
                </div>
                <div class="glass-card p-3 text-center stat-card">
                    <i class="fas fa-spinner fa-spin text-xl text-blue-400 mb-1"></i>
                    <div class="text-xl font-bold text-white"><?= $proses ?></div>
                    <div class="text-gray-400 text-xs">Diproses</div>
                </div>
                <div class="glass-card p-3 text-center stat-card">
                    <i class="fas fa-check-circle text-xl text-green-400 mb-1"></i>
                    <div class="text-xl font-bold text-white"><?= $selesai ?></div>
                    <div class="text-gray-400 text-xs">Selesai</div>
                </div>
            </div>
            
            <!-- Tombol Buat Pengaduan (Disabled jika belum terverifikasi) -->
            <div class="mb-6">
                <?php if ($status_verifikasi === 'terverifikasi'): ?>
                    <button onclick="openModal('tambahModal')" class="btn-primary px-5 py-2 rounded-xl font-semibold flex items-center gap-2 text-sm">
                        <i class="fas fa-plus"></i> Buat Pengaduan Baru
                    </button>
                <?php else: ?>
                    <button class="btn-disabled px-5 py-2 rounded-xl font-semibold flex items-center gap-2 text-sm text-white opacity-50 cursor-not-allowed" disabled>
                        <i class="fas fa-lock"></i> Buat Pengaduan Baru (Terverifikasi Dulu)
                    </button>
                <?php endif; ?>
            </div>
            
            <!-- Alert Messages -->
            <?php if ($error): ?>
                <div class="mb-3 p-2 rounded-lg bg-red-500/20 border border-red-500/50 text-red-300 text-xs">
                    <i class="fas fa-exclamation-circle mr-1"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>
            
            <!-- Riwayat Pengaduan -->
            <div class="glass-card p-4">
                <h2 class="text-lg font-bold mb-3 flex items-center gap-2 text-white">
                    <i class="fas fa-history text-blue-400"></i> Riwayat Pengaduan
                </h2>
                
                <?php if (empty($aspirasi_list)): ?>
                    <div class="text-center py-8 text-gray-400">
                        <i class="fas fa-inbox text-4xl mb-2"></i>
                        <p class="text-sm">Belum ada pengaduan. Buat pengaduan pertama Anda!</p>
                    </div>
                <?php else: ?>
                    <div class="space-y-3">
                        <?php foreach ($aspirasi_list as $aspirasi): ?>
                            <div class="glass-card p-3 transition hover:bg-white/5">
                                <div class="flex flex-wrap justify-between items-start gap-2">
                                    <div class="flex-1">
                                        <div class="flex flex-wrap items-center gap-2 mb-1">
                                            <span class="px-2 py-0.5 rounded-lg text-xs bg-white/10 text-white">
                                                <i class="fas fa-tag mr-1"></i> <?= Security::escape($aspirasi['ket_kategori']) ?>
                                            </span>
                                            <span class="status-badge status-<?= $aspirasi['status'] ?>">
                                                <?php
                                                    $icon = ['Menunggu' => '⏳', 'Proses' => '🔄', 'Selesai' => '✅'];
                                                    echo $icon[$aspirasi['status']] . ' ' . $aspirasi['status'];
                                                ?>
                                            </span>
                                            <span class="text-xs text-gray-400">
                                                <i class="far fa-calendar-alt"></i> <?= date('d/m/Y H:i', strtotime($aspirasi['created_at'])) ?>
                                            </span>
                                        </div>
                                        <div class="text-xs text-gray-500 mb-1">
                                            <i class="fas fa-barcode"></i> ID Laporan: #<?= $aspirasi['id_aspirasi'] ?>
                                        </div>
                                        <?php if ($aspirasi['lokasi']): ?>
                                            <div class="text-xs text-gray-400 mb-1">
                                                <i class="fas fa-location-dot"></i> <?= Security::escape($aspirasi['lokasi']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($aspirasi['no_hp']): ?>
                                            <div class="text-xs text-gray-400 mb-1">
                                                <i class="fab fa-whatsapp"></i> <?= Security::escape($aspirasi['no_hp']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <p class="text-gray-300 text-sm"><?= nl2br(Security::escape($aspirasi['ket'])) ?></p>
                                        
                                        <?php if ($aspirasi['foto']): ?>
                                            <button onclick="showImage('<?= $aspirasi['foto'] ?>')" class="text-blue-400 text-xs mt-1 hover:underline">
                                                <i class="fas fa-image"></i> Lihat Bukti Foto
                                            </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($aspirasi['status'] === 'Selesai'): ?>
                                            <button onclick="showDetail(<?= $aspirasi['id_aspirasi'] ?>)" 
                                                    class="text-green-400 text-xs mt-1 hover:underline ml-2">
                                                <i class="fas fa-file-alt"></i> Lihat Detail Laporan
                                            </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($aspirasi['feedback']): ?>
                                            <div class="mt-2 p-2 rounded-xl bg-purple-500/10 border border-purple-500/30">
                                                <div class="text-xs text-purple-400 mb-1">
                                                    <i class="fas fa-reply"></i> Feedback Admin:
                                                </div>
                                                <p class="text-xs text-gray-300"><?= nl2br(Security::escape($aspirasi['feedback'])) ?></p>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <!-- Modal Tambah Pengaduan (Hanya muncul jika terverifikasi) -->
    <?php if ($status_verifikasi === 'terverifikasi'): ?>
    <div id="tambahModal" class="modal">
        <div class="glass-card w-full max-w-lg mx-4 p-5 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-3">
                <h2 class="text-lg font-bold flex items-center gap-2 text-white">
                    <i class="fas fa-pen-alt text-blue-400"></i> Buat Pengaduan Baru
                </h2>
                <button onclick="closeModal('tambahModal')" class="text-gray-400 hover:text-white text-2xl">&times;</button>
            </div>
            
            <form method="POST" enctype="multipart/form-data" onsubmit="return validateForm()">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="tambah_pengaduan">
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-xs">Kategori Pengaduan</label>
                    <select name="id_kategori" class="input-field text-sm" required>
                        <option value="">Pilih Kategori</option>
                        <?php foreach ($kategori_list as $k): ?>
                            <option value="<?= $k['id_kategori'] ?>"><?= Security::escape($k['ket_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-xs">Lokasi (Opsional)</label>
                    <input type="text" name="lokasi" class="input-field text-sm" placeholder="Contoh: Ruang Kelas XII RPL 1">
                </div>

                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-xs">No HP (Opsional)</label>
                    <input type="text" name="no_hp" class="input-field text-sm" placeholder="Contoh: 081234567890">
                    <p class="text-gray-500 text-xs mt-1">Kosongkan jika tidak ingin mencantumkan nomor HP</p>
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-xs">Deskripsi Pengaduan</label>
                    <textarea name="ket" class="input-field text-sm" placeholder="Jelaskan secara detail masalah..." required></textarea>
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-xs">Foto Bukti (Opsional, maks 2MB)</label>
                    <input type="file" name="foto" id="foto" accept="image/*" class="input-field text-sm">
                    <p class="text-gray-500 text-xs mt-1">Format: JPG, PNG, GIF, WEBP</p>
                </div>
                
                <div class="flex gap-2 mt-4">
                    <button type="submit" id="submitBtn" class="btn-primary px-4 py-2 rounded-xl font-semibold flex items-center gap-2 text-sm">
                        <i class="fas fa-paper-plane"></i> Kirim
                    </button>
                    <button type="button" onclick="closeModal('tambahModal')" class="px-4 py-2 rounded-xl bg-gray-600/50 hover:bg-gray-600/70 transition text-sm">
                        Batal
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Modal Detail Laporan Selesai -->
    <div id="detailModal" class="modal">
        <div class="glass-card w-full max-w-2xl mx-4 p-5 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-3">
                <h2 class="text-lg font-bold flex items-center gap-2 text-white">
                    <i class="fas fa-file-alt text-blue-400"></i> Detail Laporan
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
    
    <!-- Modal Lihat Gambar -->
    <div id="imageModal" class="modal">
        <div class="relative max-w-2xl mx-4">
            <button onclick="closeModal('imageModal')" class="absolute -top-10 right-0 text-white text-3xl hover:text-gray-300">&times;</button>
            <img id="modalImage" src="" alt="Bukti Foto" class="w-full rounded-xl">
        </div>
    </div>
    
    <!-- Toast Notifications -->
    <?php if ($success): ?>
    <div id="successToast" class="toast toast-success glass-card px-4 py-2 rounded-lg shadow-lg">
        <div class="flex items-center gap-2 text-white text-sm">
            <i class="fas fa-check-circle"></i>
            <span><?= htmlspecialchars($success) ?></span>
        </div>
    </div>
    <script>setTimeout(() => { const t = document.getElementById('successToast'); if(t) t.style.display = 'none'; }, 4000);</script>
    <?php endif; ?>
    
    <script>
        function openModal(id) {
            document.getElementById(id).classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
        function showImage(path) {
            document.getElementById('modalImage').src = '../' + path;
            openModal('imageModal');
        }
        
        function validateForm() {
            const ket = document.querySelector('textarea[name="ket"]').value;
            const kategori = document.querySelector('select[name="id_kategori"]').value;
            const foto = document.getElementById('foto');
            
            if (!kategori) {
                alert('Silakan pilih kategori pengaduan');
                return false;
            }
            if (!ket.trim()) {
                alert('Deskripsi pengaduan wajib diisi');
                return false;
            }
            if (foto.files.length > 0) {
                const fileSize = foto.files[0].size / 1024 / 1024;
                if (fileSize > 2) {
                    alert('Ukuran file maksimal 2MB');
                    return false;
                }
            }
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengirim...';
            return true;
        }
        
        async function showDetail(id) {
            openModal('detailModal');
            document.getElementById('detailContent').innerHTML = `
                <div class="text-center py-8">
                    <i class="fas fa-spinner fa-spin text-2xl"></i>
                    <p class="mt-2 text-gray-400">Memuat data...</p>
                </div>
            `;
            
            try {
                const response = await fetch(`get_aspirasi_detail.php?id=${id}`);
                const data = await response.json();
                
                if (data.success) {
                    const statusClass = 'status-' + data.aspirasi.status;
                    let statusIcon = '';
                    if (data.aspirasi.status === 'Menunggu') statusIcon = '⏳';
                    else if (data.aspirasi.status === 'Proses') statusIcon = '🔄';
                    else if (data.aspirasi.status === 'Selesai') statusIcon = '✅';
                    
                    function extractFeedbackPhoto(feedback) {
                        if (!feedback) return null;
                        const match = feedback.match(/\[Bukti Foto: (.*?)\]/);
                        return match ? match[1] : null;
                    }
                    
                    const feedbackPhoto = extractFeedbackPhoto(data.aspirasi.feedback);
                    const cleanFeedback = data.aspirasi.feedback ? data.aspirasi.feedback.replace(/\n\n\[Bukti Foto:.*?\]/, '') : '';
                    
                    let noHpDisplay = data.aspirasi.no_hp ? 
                        `<i class="fab fa-whatsapp"></i> ${data.aspirasi.no_hp}` : '-';
                    
                    document.getElementById('detailContent').innerHTML = `
                        <div class="space-y-3">
                            <div class="grid md:grid-cols-2 gap-2">
                                <div><label class="text-gray-400 text-xs">ID Laporan</label><div class="font-semibold text-sm text-white">#${data.aspirasi.id_aspirasi}</div></div>
                                <div><label class="text-gray-400 text-xs">Status</label><div><span class="status-badge ${statusClass} text-xs">${statusIcon} ${data.aspirasi.status}</span></div></div>
                                <div><label class="text-gray-400 text-xs">NIS Siswa</label><div class="text-sm text-white">${data.aspirasi.nis}</div></div>
                                <div><label class="text-gray-400 text-xs">Nama Siswa</label><div class="font-semibold text-sm text-white">${data.aspirasi.siswa_nama}</div></div>
                                <div><label class="text-gray-400 text-xs">Kelas</label><div class="text-sm text-white">${data.aspirasi.kelas}</div></div>
                                <div><label class="text-gray-400 text-xs">No. HP</label><div class="text-sm text-white">${noHpDisplay}</div></div>
                                <div><label class="text-gray-400 text-xs">Kategori</label><div class="text-sm text-white">${data.aspirasi.ket_kategori}</div></div>
                                <div><label class="text-gray-400 text-xs">Lokasi</label><div class="text-sm text-white">${data.aspirasi.lokasi || '-'}</div></div>
                                <div><label class="text-gray-400 text-xs">Tanggal</label><div class="text-sm text-white">${new Date(data.aspirasi.created_at).toLocaleString('id-ID')}</div></div>
                            </div>
                            <div><label class="text-gray-400 text-xs">Deskripsi</label><div class="bg-white/5 p-2 rounded-lg mt-1 text-sm text-white">${data.aspirasi.ket}</div></div>
                            ${data.aspirasi.foto ? `<div><label class="text-gray-400 text-xs">Foto Bukti</label><div class="mt-1"><img src="../${data.aspirasi.foto}" class="max-w-full rounded-lg max-h-48 object-cover cursor-pointer" onclick="window.open('../${data.aspirasi.foto}', '_blank')"></div></div>` : ''}
                            <div><label class="text-gray-400 text-xs">Feedback Admin</label><div class="bg-purple-500/10 p-2 rounded-lg mt-1 text-sm text-gray-300">${cleanFeedback ? cleanFeedback.replace(/\n/g, '<br>') : '<span class="text-gray-500">Belum ada feedback</span>'}</div>${feedbackPhoto ? `<div class="mt-1"><img src="../${feedbackPhoto}" class="feedback-img" onclick="window.open('../${feedbackPhoto}', '_blank')"></div>` : ''}</div>
                        </div>
                    `;
                } else {
                    document.getElementById('detailContent').innerHTML = `<div class="text-center py-8 text-red-400"><i class="fas fa-exclamation-triangle text-3xl mb-2"></i><p>${data.error || 'Gagal memuat data'}</p></div>`;
                }
            } catch (err) {
                document.getElementById('detailContent').innerHTML = `<div class="text-center py-8 text-red-400"><i class="fas fa-exclamation-triangle text-3xl mb-2"></i><p>Error: ${err.message}</p></div>`;
            }
        }
        
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { document.querySelectorAll('.modal').forEach(m => m.classList.remove('active')); document.body.style.overflow = 'auto'; } });
        document.querySelectorAll('.modal').forEach(modal => { modal.addEventListener('click', (e) => { if (e.target === modal) { modal.classList.remove('active'); document.body.style.overflow = 'auto'; } }); });
    </script>
</body>
</html>