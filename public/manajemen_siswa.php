<?php
/**
 * manajemen_siswa.php - Halaman Manajemen Akun Siswa
 * CRUD (Create, Read, Update, Delete) untuk data siswa
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

Security::requireAdmin();

$db = getDB();
$security = new Security($db);

$success = '';
$error = '';

// ==============================================
// PROSES CRUD SISWA
// ==============================================

// CREATE - Tambah Siswa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        $nis = Security::sanitize($_POST['nis']);
        $nama = Security::sanitize($_POST['nama']);
        $kelas = Security::sanitize($_POST['kelas']);
        $email = Security::sanitize($_POST['email']);
        $no_hp = Security::sanitize($_POST['no_hp']);
        $password = $_POST['password'];
        $status_verifikasi = Security::sanitize($_POST['status_verifikasi']);
        
        // Validasi
        if (empty($nis) || empty($nama) || empty($kelas) || empty($password)) {
            throw new Exception('NIS, Nama, Kelas, dan Password wajib diisi');
        }
        
        if (!preg_match('/^[0-9]{10}$/', $nis)) {
            throw new Exception('NIS harus 10 digit angka');
        }
        
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Format email tidak valid');
        }
        
        if (strlen($password) < 6) {
            throw new Exception('Password minimal 6 karakter');
        }
        
        // Cek duplikat
        $stmt = $db->prepare("SELECT nis FROM siswa WHERE nis = ? OR email = ?");
        $stmt->execute([$nis, $email]);
        if ($stmt->fetch()) {
            throw new Exception('NIS atau email sudah terdaftar');
        }
        
        // Insert
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("
            INSERT INTO siswa (nis, nama, kelas, email, no_hp, password, status_verifikasi, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$nis, $nama, $kelas, $email, $no_hp, $hashedPassword, $status_verifikasi]);
        
        $security->logActivity('admin', $_SESSION['user_id'], 'TAMBAH_SISWA', "NIS: $nis");
        $success = 'Siswa berhasil ditambahkan';
        
        header('Location: manajemen_siswa.php');
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// UPDATE - Edit Siswa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        $nis = Security::sanitize($_POST['nis']);
        $nama = Security::sanitize($_POST['nama']);
        $kelas = Security::sanitize($_POST['kelas']);
        $email = Security::sanitize($_POST['email']);
        $no_hp = Security::sanitize($_POST['no_hp']);
        $status_verifikasi = Security::sanitize($_POST['status_verifikasi']);
        $new_password = $_POST['new_password'];
        
        if (empty($nis) || empty($nama) || empty($kelas)) {
            throw new Exception('NIS, Nama, dan Kelas wajib diisi');
        }
        
        // Update password jika diisi
        if (!empty($new_password)) {
            if (strlen($new_password) < 6) {
                throw new Exception('Password minimal 6 karakter');
            }
            $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("
                UPDATE siswa 
                SET nama = ?, kelas = ?, email = ?, no_hp = ?, password = ?, status_verifikasi = ? 
                WHERE nis = ?
            ");
            $stmt->execute([$nama, $kelas, $email, $no_hp, $hashedPassword, $status_verifikasi, $nis]);
        } else {
            $stmt = $db->prepare("
                UPDATE siswa 
                SET nama = ?, kelas = ?, email = ?, no_hp = ?, status_verifikasi = ? 
                WHERE nis = ?
            ");
            $stmt->execute([$nama, $kelas, $email, $no_hp, $status_verifikasi, $nis]);
        }
        
        $security->logActivity('admin', $_SESSION['user_id'], 'EDIT_SISWA', "NIS: $nis");
        $success = 'Siswa berhasil diupdate';
        
        header('Location: manajemen_siswa.php');
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// DELETE - Hapus Siswa
if (isset($_GET['delete'])) {
    try {
        $nis = (int)$_GET['delete'];
        
        // Cek apakah siswa memiliki pengaduan
        $stmt = $db->prepare("SELECT COUNT(*) as total FROM aspirasi WHERE nis = ?");
        $stmt->execute([$nis]);
        $count = $stmt->fetch()['total'];
        
        if ($count > 0) {
            throw new Exception("Tidak dapat menghapus siswa karena masih memiliki $count pengaduan. Hapus pengaduan terlebih dahulu.");
        }
        
        // Hapus foto profil jika ada
        $stmt = $db->prepare("SELECT foto_profil FROM siswa WHERE nis = ?");
        $stmt->execute([$nis]);
        $foto = $stmt->fetchColumn();
        if ($foto && file_exists(__DIR__ . '/../' . $foto)) {
            unlink(__DIR__ . '/../' . $foto);
        }
        
        $stmt = $db->prepare("DELETE FROM siswa WHERE nis = ?");
        $stmt->execute([$nis]);
        
        $security->logActivity('admin', $_SESSION['user_id'], 'HAPUS_SISWA', "NIS: $nis");
        $success = 'Siswa berhasil dihapus';
        
        header('Location: manajemen_siswa.php');
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// RESET PASSWORD
if (isset($_GET['reset_password'])) {
    try {
        $nis = (int)$_GET['reset_password'];
        $default_password = 'Siswa123';
        $hashedPassword = password_hash($default_password, PASSWORD_DEFAULT);
        
        $stmt = $db->prepare("UPDATE siswa SET password = ? WHERE nis = ?");
        $stmt->execute([$hashedPassword, $nis]);
        
        $security->logActivity('admin', $_SESSION['user_id'], 'RESET_PASSWORD_SISWA', "NIS: $nis");
        $success = 'Password berhasil direset menjadi <strong>Siswa123</strong>';
        
        header('Location: manajemen_siswa.php');
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// ==============================================
// AMBIL DATA SISWA
// ==============================================

// Search dan filter
$search = $_GET['search'] ?? '';
$filter_status = $_GET['status_verifikasi'] ?? '';
$filter_kelas = $_GET['kelas'] ?? '';

$sql = "SELECT s.*, k.nama_kelas, k.tingkat 
        FROM siswa s 
        LEFT JOIN kelas k ON s.kelas = k.nama_kelas
        WHERE 1=1";
$params = [];

if ($search) {
    $sql .= " AND (s.nis LIKE ? OR s.nama LIKE ? OR s.email LIKE ? OR s.no_hp LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if ($filter_status && $filter_status !== 'all') {
    $sql .= " AND s.status_verifikasi = ?";
    $params[] = $filter_status;
}

if ($filter_kelas && $filter_kelas !== 'all') {
    $sql .= " AND s.kelas = ?";
    $params[] = $filter_kelas;
}

$sql .= " ORDER BY s.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$siswa_list = $stmt->fetchAll();

// Ambil daftar kelas untuk filter dan form
$kelas_list = $db->query("SELECT nama_kelas FROM kelas ORDER BY tingkat, nama_kelas")->fetchAll();

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Siswa - Waduh! Admin</title>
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
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.3s ease;
        }
        .glass-card:hover {
            border-color: rgba(102, 126, 234, 0.5);
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        .btn-danger {
            background: linear-gradient(135deg, #ef4444, #dc2626);
        }
        .btn-warning {
            background: linear-gradient(135deg, #f59e0b, #d97706);
        }
        .btn-success {
            background: linear-gradient(135deg, #10b981, #059669);
        }
        .custom-logo {
            width: 35px;
            height: 35px;
            object-fit: contain;
            border-radius: 8px;
        }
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
            padding: 10px 14px;
            color: white;
            width: 100%;
        }
        .input-field:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.2);
        }
        select.input-field option {
            background: #1a1a3a;
        }
        .status-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }
        .status-terverifikasi { background: rgba(34, 197, 94, 0.2); color: #4ade80; }
        .status-menunggu { background: rgba(245, 158, 11, 0.2); color: #fbbf24; }
        .status-ditolak { background: rgba(239, 68, 68, 0.2); color: #f87171; }
        .table-wrapper {
            overflow-x: auto;
        }
        table {
            min-width: 900px;
        }
        .foto-profil-thumb {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            cursor: pointer;
        }
        .whatsapp-link {
            color: #25D366;
        }
        .whatsapp-link:hover {
            color: #128C7E;
        }
    </style>
</head>
<body>
    <div class="relative z-10">
        <!-- Navigation -->
        <nav class="glass-card mx-4 mt-4 px-6 py-3 sticky top-0 z-50">
            <div class="flex justify-between items-center flex-wrap gap-3">
                <div class="flex items-center space-x-3">
                    <img src="assets/logo.png" alt="Logo" class="custom-logo" onerror="this.src='https://placehold.co/35x35/667eea/white?text=W'">
                    <div>
                        <span class="font-bold text-lg text-white">Manajemen Siswa</span>
                        <span class="text-xs text-gray-400 ml-2">Administrator</span>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="dashboard_admin.php" class="px-4 py-2 rounded-xl bg-blue-500/20 hover:bg-blue-500/30 transition text-sm text-white">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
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
                    <a href="logout.php" class="px-4 py-2 rounded-xl bg-red-500/20 hover:bg-red-500/30 transition text-sm text-white">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </nav>
        
        <main class="container mx-auto px-4 py-6">
            <div class="flex justify-between items-center mb-6">
                <h1 class="text-2xl font-bold text-white">Manajemen Akun Siswa</h1>
                <button onclick="openModal('tambahModal')" class="btn-primary px-4 py-2 rounded-xl text-sm text-white flex items-center gap-2">
                    <i class="fas fa-plus"></i> Tambah Siswa
                </button>
            </div>
            
            <!-- Alert -->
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
            
            <!-- Filter Form -->
            <div class="glass-card p-4 mb-6">
                <form method="GET" class="grid md:grid-cols-4 gap-3">
                    <input type="text" name="search" placeholder="Cari NIS/Nama/Email/No HP..." value="<?= htmlspecialchars($search) ?>" class="input-field text-sm">
                    <select name="status_verifikasi" class="input-field text-sm">
                        <option value="all">Semua Status</option>
                        <option value="terverifikasi" <?= $filter_status === 'terverifikasi' ? 'selected' : '' ?>>Terverifikasi</option>
                        <option value="menunggu" <?= $filter_status === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                        <option value="ditolak" <?= $filter_status === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                    </select>
                    <select name="kelas" class="input-field text-sm">
                        <option value="all">Semua Kelas</option>
                        <?php foreach ($kelas_list as $k): ?>
                            <option value="<?= htmlspecialchars($k['nama_kelas']) ?>" <?= $filter_kelas === $k['nama_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn-primary px-3 py-2 rounded-xl flex items-center justify-center gap-2 text-sm text-white">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                </form>
            </div>
            
            <!-- Tabel Siswa -->
            <div class="glass-card p-4 table-wrapper">
                <table class="w-full text-sm">
                    <thead class="border-b border-white/10">
                        <tr class="text-left text-gray-400 text-xs">
                            <th class="pb-2">Foto</th>
                            <th class="pb-2">NIS</th>
                            <th class="pb-2">Nama</th>
                            <th class="pb-2">Kelas</th>
                            <th class="pb-2">Email</th>
                            <th class="pb-2">No. HP</th>
                            <th class="pb-2">Status</th>
                            <th class="pb-2">Tanggal Daftar</th>
                            <th class="pb-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($siswa_list)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-8 text-gray-400">
                                    <i class="fas fa-inbox text-3xl mb-2 block"></i>
                                    Tidak ada data siswa
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($siswa_list as $s): ?>
                                <tr class="border-b border-white/5 hover:bg-white/5">
                                    <td class="py-2">
                                        <?php if ($s['foto_profil'] && file_exists(__DIR__ . '/../' . $s['foto_profil'])): ?>
                                            <img src="../<?= $s['foto_profil'] ?>" 
                                                 class="foto-profil-thumb" 
                                                 onclick="showImage('../<?= $s['foto_profil'] ?>')"
                                                 title="Klik untuk perbesar">
                                        <?php else: ?>
                                            <div class="w-10 h-10 rounded-full bg-gray-600 flex items-center justify-center">
                                                <i class="fas fa-user text-gray-400 text-sm"></i>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-2 text-white"><?= $s['nis'] ?></td>
                                    <td class="py-2 text-white font-medium"><?= htmlspecialchars($s['nama']) ?></td>
                                    <td class="py-2 text-white"><?= htmlspecialchars($s['kelas'] ?: '-') ?></td>
                                    <td class="py-2 text-white"><?= htmlspecialchars($s['email'] ?: '-') ?></td>
                                    <td class="py-2">
                                        <?php if ($s['no_hp']): ?>
                                            <a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $s['no_hp']) ?>" 
                                               target="_blank" 
                                               class="whatsapp-link hover:underline flex items-center gap-1">
                                                <i class="fab fa-whatsapp"></i> <?= htmlspecialchars($s['no_hp']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-gray-500">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-2">
                                        <span class="status-badge status-<?= $s['status_verifikasi'] ?>">
                                            <?= $s['status_verifikasi'] === 'terverifikasi' ? '✅ Terverifikasi' : ($s['status_verifikasi'] === 'menunggu' ? '⏳ Menunggu' : '❌ Ditolak') ?>
                                        </span>
                                    </td>
                                    <td class="py-2 text-xs text-white"><?= date('d/m/Y', strtotime($s['created_at'])) ?></td>
                                    <td class="py-2">
                                        <button onclick="editSiswa(<?= htmlspecialchars(json_encode($s)) ?>)" 
                                                class="text-blue-400 mr-2 hover:text-blue-300">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <a href="?reset_password=<?= $s['nis'] ?>" 
                                           class="text-yellow-400 mr-2 hover:text-yellow-300"
                                           onclick="return confirm('Reset password siswa ini menjadi default (Siswa123)?')">
                                            <i class="fas fa-key"></i>
                                        </a>
                                        <a href="?delete=<?= $s['nis'] ?>" 
                                           class="text-red-400 hover:text-red-300"
                                           onclick="return confirm('Yakin ingin menghapus siswa <?= htmlspecialchars($s['nama']) ?>? Semua data pengaduan akan terhapus.')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    
    <!-- Modal Tambah Siswa -->
    <div id="tambahModal" class="modal">
        <div class="glass-card w-full max-w-md mx-4 p-5">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fas fa-user-plus text-blue-400"></i> Tambah Siswa
                </h2>
                <button onclick="closeModal('tambahModal')" class="text-gray-400 hover:text-white text-2xl">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="tambah">
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">NIS (10 digit) <span class="text-red-400">*</span></label>
                    <input type="text" name="nis" class="input-field" placeholder="1234567890" maxlength="10" required pattern="[0-9]{10}" oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,10)">
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Nama Lengkap <span class="text-red-400">*</span></label>
                    <input type="text" name="nama" class="input-field" required>
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Kelas <span class="text-red-400">*</span></label>
                    <select name="kelas" class="input-field" required>
                        <option value="">Pilih Kelas</option>
                        <?php foreach ($kelas_list as $k): ?>
                            <option value="<?= htmlspecialchars($k['nama_kelas']) ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Email</label>
                    <input type="email" name="email" class="input-field" placeholder="email@contoh.com">
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">No. HP (Opsional)</label>
                    <input type="text" name="no_hp" class="input-field" placeholder="081234567890" oninput="this.value=this.value.replace(/[^0-9]/g,'')">
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Password <span class="text-red-400">*</span></label>
                    <input type="password" name="password" class="input-field" required placeholder="Minimal 6 karakter">
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-1 text-sm">Status Verifikasi</label>
                    <select name="status_verifikasi" class="input-field">
                        <option value="menunggu">Menunggu</option>
                        <option value="terverifikasi">Terverifikasi</option>
                        <option value="ditolak">Ditolak</option>
                    </select>
                </div>
                
                <button type="submit" class="btn-primary w-full py-2 rounded-xl text-sm text-white">
                    <i class="fas fa-save mr-2"></i> Simpan
                </button>
            </form>
        </div>
    </div>
    
    <!-- Modal Edit Siswa -->
    <div id="editModal" class="modal">
        <div class="glass-card w-full max-w-md mx-4 p-5">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fas fa-user-edit text-blue-400"></i> Edit Siswa
                </h2>
                <button onclick="closeModal('editModal')" class="text-gray-400 hover:text-white text-2xl">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="nis" id="edit_nis">
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Nama Lengkap <span class="text-red-400">*</span></label>
                    <input type="text" name="nama" id="edit_nama" class="input-field" required>
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Kelas <span class="text-red-400">*</span></label>
                    <select name="kelas" id="edit_kelas" class="input-field" required>
                        <option value="">Pilih Kelas</option>
                        <?php foreach ($kelas_list as $k): ?>
                            <option value="<?= htmlspecialchars($k['nama_kelas']) ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Email</label>
                    <input type="email" name="email" id="edit_email" class="input-field">
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">No. HP</label>
                    <input type="text" name="no_hp" id="edit_no_hp" class="input-field" oninput="this.value=this.value.replace(/[^0-9]/g,'')">
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Password Baru (Kosongkan jika tidak diubah)</label>
                    <input type="password" name="new_password" class="input-field" placeholder="Minimal 6 karakter">
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-1 text-sm">Status Verifikasi</label>
                    <select name="status_verifikasi" id="edit_status" class="input-field">
                        <option value="menunggu">Menunggu</option>
                        <option value="terverifikasi">Terverifikasi</option>
                        <option value="ditolak">Ditolak</option>
                    </select>
                </div>
                
                <button type="submit" class="btn-primary w-full py-2 rounded-xl text-sm text-white">
                    <i class="fas fa-save mr-2"></i> Update
                </button>
            </form>
        </div>
    </div>
    
    <!-- Modal Gambar -->
    <div id="imageModal" class="modal">
        <div class="relative">
            <button onclick="closeImageModal()" class="absolute -top-10 right-0 text-white text-3xl hover:text-gray-300">&times;</button>
            <img id="modalImage" src="" class="max-w-[90vw] max-h-[90vh] rounded-xl">
        </div>
    </div>
    
    <script>
        function openModal(id) {
            document.getElementById(id).classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
        function editSiswa(siswa) {
            document.getElementById('edit_nis').value = siswa.nis;
            document.getElementById('edit_nama').value = siswa.nama;
            document.getElementById('edit_kelas').value = siswa.kelas;
            document.getElementById('edit_email').value = siswa.email || '';
            document.getElementById('edit_no_hp').value = siswa.no_hp || '';
            document.getElementById('edit_status').value = siswa.status_verifikasi;
            openModal('editModal');
        }
        
        function showImage(src) {
            document.getElementById('modalImage').src = src;
            document.getElementById('imageModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeImageModal() {
            document.getElementById('imageModal').classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal').forEach(m => m.classList.remove('active'));
                document.body.style.overflow = 'auto';
            }
        });
        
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