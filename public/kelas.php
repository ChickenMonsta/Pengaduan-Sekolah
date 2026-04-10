<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

Security::requireAdmin();

$db = getDB();
$security = new Security($db);

$success = '';
$error = '';

// ==============================================
// PROSES CRUD KELAS
// ==============================================

// CREATE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        $nama_kelas = Security::sanitize($_POST['nama_kelas']);
        $tingkat = Security::sanitize($_POST['tingkat']);
        $jurusan = Security::sanitize($_POST['jurusan']);
        
        if (empty($nama_kelas)) {
            throw new Exception('Nama kelas wajib diisi');
        }
        
        // Cek apakah nama kelas sudah ada
        $stmt = $db->prepare("SELECT id_kelas FROM kelas WHERE nama_kelas = ?");
        $stmt->execute([$nama_kelas]);
        if ($stmt->fetch()) {
            throw new Exception('Nama kelas sudah terdaftar');
        }
        
        $stmt = $db->prepare("INSERT INTO kelas (nama_kelas, tingkat, jurusan) VALUES (?, ?, ?)");
        $stmt->execute([$nama_kelas, $tingkat, $jurusan]);
        
        $security->logActivity('admin', $_SESSION['user_id'], 'TAMBAH_KELAS', $nama_kelas);
        $success = 'Kelas berhasil ditambahkan';
        
        header('Location: kelas.php');
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        $id_kelas = (int)$_POST['id_kelas'];
        $nama_kelas = Security::sanitize($_POST['nama_kelas']);
        $tingkat = Security::sanitize($_POST['tingkat']);
        $jurusan = Security::sanitize($_POST['jurusan']);
        
        if (empty($nama_kelas)) {
            throw new Exception('Nama kelas wajib diisi');
        }
        
        // Cek apakah nama kelas sudah ada (kecuali untuk kelas ini sendiri)
        $stmt = $db->prepare("SELECT id_kelas FROM kelas WHERE nama_kelas = ? AND id_kelas != ?");
        $stmt->execute([$nama_kelas, $id_kelas]);
        if ($stmt->fetch()) {
            throw new Exception('Nama kelas sudah digunakan oleh kelas lain');
        }
        
        $stmt = $db->prepare("UPDATE kelas SET nama_kelas = ?, tingkat = ?, jurusan = ? WHERE id_kelas = ?");
        $stmt->execute([$nama_kelas, $tingkat, $jurusan, $id_kelas]);
        
        $security->logActivity('admin', $_SESSION['user_id'], 'EDIT_KELAS', "ID: $id_kelas");
        $success = 'Kelas berhasil diupdate';
        
        header('Location: kelas.php');
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// DELETE
if (isset($_GET['delete'])) {
    try {
        $id_kelas = (int)$_GET['delete'];
        
        // Ambil nama kelas dulu
        $stmt = $db->prepare("SELECT nama_kelas FROM kelas WHERE id_kelas = ?");
        $stmt->execute([$id_kelas]);
        $kelas = $stmt->fetch();
        
        if (!$kelas) {
            throw new Exception('Kelas tidak ditemukan');
        }
        
        // Cek apakah kelas memiliki siswa
        $stmt = $db->prepare("SELECT COUNT(*) as total FROM siswa WHERE kelas = ?");
        $stmt->execute([$kelas['nama_kelas']]);
        $count = $stmt->fetch()['total'];
        
        if ($count > 0) {
            throw new Exception("Tidak dapat menghapus kelas karena masih memiliki $count siswa. Pindahkan siswa ke kelas lain terlebih dahulu.");
        }
        
        $stmt = $db->prepare("DELETE FROM kelas WHERE id_kelas = ?");
        $stmt->execute([$id_kelas]);
        
        $security->logActivity('admin', $_SESSION['user_id'], 'HAPUS_KELAS', "ID: $id_kelas");
        $success = 'Kelas berhasil dihapus';
        
        header('Location: kelas.php');
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// ==============================================
// AMBIL DATA KELAS DENGAN JUMLAH SISWA
// ==============================================
$stmt = $db->query("
    SELECT k.*, 
           COUNT(s.nis) as jumlah_siswa
    FROM kelas k
    LEFT JOIN siswa s ON k.nama_kelas = s.kelas
    GROUP BY k.id_kelas
    ORDER BY FIELD(k.tingkat, 'X', 'XI', 'XII'), k.nama_kelas ASC
");
$kelas_list = $stmt->fetchAll();

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Kelas - Waduh! Admin</title>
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
        .badge-count {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-blue { background: rgba(59, 130, 246, 0.2); color: #60a5fa; }
        .tingkat-X { background: rgba(34, 197, 94, 0.2); color: #4ade80; }
        .tingkat-XI { background: rgba(59, 130, 246, 0.2); color: #60a5fa; }
        .tingkat-XII { background: rgba(168, 85, 247, 0.2); color: #a855f7; }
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
                        <span class="font-bold text-lg text-white">Manajemen Kelas</span>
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
                    <a href="logout.php" class="px-4 py-2 rounded-xl bg-red-500/20 hover:bg-red-500/30 transition text-sm text-white">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </nav>
        
        <main class="container mx-auto px-4 py-6">
            <div class="flex justify-between items-center mb-6">
                <h1 class="text-2xl font-bold text-white">Manajemen Kelas</h1>
                <button onclick="openModal('tambahModal')" class="btn-primary px-4 py-2 rounded-xl text-sm text-white flex items-center gap-2">
                    <i class="fas fa-plus"></i> Tambah Kelas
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
            
            <!-- Tabel Kelas -->
            <div class="glass-card p-4">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-white/10">
                            <tr class="text-left text-gray-400 text-xs">
                                <th class="pb-2">ID</th>
                                <th class="pb-2">Nama Kelas</th>
                                <th class="pb-2">Tingkat</th>
                                <th class="pb-2">Jurusan</th>
                                <th class="pb-2 text-center">Jumlah Siswa</th>
                                <th class="pb-2 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($kelas_list)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-8 text-gray-400">
                                        <i class="fas fa-inbox text-4xl mb-2 block"></i>
                                        Belum ada data kelas
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($kelas_list as $k): ?>
                                    <tr class="border-b border-white/5 hover:bg-white/5">
                                        <td class="py-2 text-white"><?= $k['id_kelas'] ?></td>
                                        <td class="py-2 text-white font-medium"><?= htmlspecialchars($k['nama_kelas']) ?></td>
                                        <td class="py-2">
                                            <span class="px-2 py-1 rounded-full text-xs tingkat-<?= $k['tingkat'] ?>">
                                                Kelas <?= htmlspecialchars($k['tingkat']) ?>
                                            </span>
                                        </td>
                                        <td class="py-2 text-white"><?= htmlspecialchars($k['jurusan'] ?: '-') ?></td>
                                        <td class="py-2 text-center">
                                            <span class="badge-count badge-blue">
                                                <i class="fas fa-users mr-1"></i> <?= $k['jumlah_siswa'] ?> Siswa
                                            </span>
                                        </td>
                                        <td class="py-2 text-center">
                                            <button onclick="editKelas(<?= $k['id_kelas'] ?>, '<?= htmlspecialchars($k['nama_kelas']) ?>', '<?= $k['tingkat'] ?>', '<?= htmlspecialchars($k['jurusan']) ?>')" 
                                                    class="text-blue-400 mr-2 hover:text-blue-300">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <a href="?delete=<?= $k['id_kelas'] ?>" 
                                               class="text-red-400 hover:text-red-300"
                                               onclick="return confirm('Yakin ingin menghapus kelas <?= htmlspecialchars($k['nama_kelas']) ?>?')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Informasi -->
            <div class="mt-6 glass-card p-4">
                <h3 class="text-sm font-semibold text-white mb-2 flex items-center gap-2">
                    <i class="fas fa-info-circle text-blue-400"></i> Informasi
                </h3>
                <p class="text-gray-400 text-xs">
                    Kelas yang sudah memiliki siswa tidak dapat dihapus. Silakan pindahkan siswa ke kelas lain terlebih dahulu jika ingin menghapus kelas.
                </p>
            </div>
        </main>
    </div>
    
    <!-- Modal Tambah Kelas -->
    <div id="tambahModal" class="modal">
        <div class="glass-card w-full max-w-md mx-4 p-5">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fas fa-plus-circle text-blue-400"></i> Tambah Kelas
                </h2>
                <button onclick="closeModal('tambahModal')" class="text-gray-400 hover:text-white text-2xl">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="tambah">
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Nama Kelas</label>
                    <input type="text" name="nama_kelas" class="input-field" placeholder="Contoh: XII RPL 1" required>
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Tingkat</label>
                    <select name="tingkat" class="input-field" required>
                        <option value="X">X (Sepuluh)</option>
                        <option value="XI">XI (Sebelas)</option>
                        <option value="XII">XII (Dua Belas)</option>
                    </select>
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-1 text-sm">Jurusan</label>
                    <select name="jurusan" class="input-field">
                        <option value="">Pilih Jurusan (Opsional)</option>
                        <option value="RPL">Rekayasa Perangkat Lunak (RPL)</option>
                        <option value="TKJ">Teknik Komputer Jaringan (TKJ)</option>
                        <option value="MM">Multimedia (MM)</option>
                        <option value="AKL">Akuntansi (AKL)</option>
                        <option value="OTKP">Otomatisasi Tata Kelola Perkantoran (OTKP)</option>
                        <option value="BDP">Bisnis Daring Pemasaran (BDP)</option>
                    </select>
                </div>
                
                <button type="submit" class="btn-primary w-full py-2 rounded-xl text-sm text-white">
                    <i class="fas fa-save mr-2"></i> Simpan
                </button>
            </form>
        </div>
    </div>
    
    <!-- Modal Edit Kelas -->
    <div id="editModal" class="modal">
        <div class="glass-card w-full max-w-md mx-4 p-5">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fas fa-edit text-blue-400"></i> Edit Kelas
                </h2>
                <button onclick="closeModal('editModal')" class="text-gray-400 hover:text-white text-2xl">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id_kelas" id="edit_id">
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Nama Kelas</label>
                    <input type="text" name="nama_kelas" id="edit_nama" class="input-field" required>
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Tingkat</label>
                    <select name="tingkat" id="edit_tingkat" class="input-field" required>
                        <option value="X">X (Sepuluh)</option>
                        <option value="XI">XI (Sebelas)</option>
                        <option value="XII">XII (Dua Belas)</option>
                    </select>
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-1 text-sm">Jurusan</label>
                    <select name="jurusan" id="edit_jurusan" class="input-field">
                        <option value="">Pilih Jurusan (Opsional)</option>
                        <option value="RPL">Rekayasa Perangkat Lunak (RPL)</option>
                        <option value="TKJ">Teknik Komputer Jaringan (TKJ)</option>
                        <option value="MM">Multimedia (MM)</option>
                        <option value="AKL">Akuntansi (AKL)</option>
                        <option value="OTKP">Otomatisasi Tata Kelola Perkantoran (OTKP)</option>
                        <option value="BDP">Bisnis Daring Pemasaran (BDP)</option>
                    </select>
                </div>
                
                <button type="submit" class="btn-primary w-full py-2 rounded-xl text-sm text-white">
                    <i class="fas fa-save mr-2"></i> Update
                </button>
            </form>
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
        
        function editKelas(id, nama, tingkat, jurusan) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_nama').value = nama;
            document.getElementById('edit_tingkat').value = tingkat;
            document.getElementById('edit_jurusan').value = jurusan;
            openModal('editModal');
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