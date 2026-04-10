<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

Security::requireAdmin();

$db = getDB();
$security = new Security($db);

$success = '';
$error = '';

// ==============================================
// PROSES CRUD KATEGORI
// ==============================================

// CREATE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        $ket_kategori = Security::sanitize($_POST['ket_kategori']);
        $icon = Security::sanitize($_POST['icon']);
        
        if (empty($ket_kategori)) {
            throw new Exception('Nama kategori wajib diisi');
        }
        
        $stmt = $db->prepare("INSERT INTO kategori (ket_kategori, icon) VALUES (?, ?)");
        $stmt->execute([$ket_kategori, $icon]);
        
        $security->logActivity('admin', $_SESSION['user_id'], 'TAMBAH_KATEGORI', $ket_kategori);
        $success = 'Kategori berhasil ditambahkan';
        
        // Redirect untuk menghindari resubmit
        header('Location: kategori.php');
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        $id_kategori = (int)$_POST['id_kategori'];
        $ket_kategori = Security::sanitize($_POST['ket_kategori']);
        $icon = Security::sanitize($_POST['icon']);
        
        if (empty($ket_kategori)) {
            throw new Exception('Nama kategori wajib diisi');
        }
        
        $stmt = $db->prepare("UPDATE kategori SET ket_kategori = ?, icon = ? WHERE id_kategori = ?");
        $stmt->execute([$ket_kategori, $icon, $id_kategori]);
        
        $security->logActivity('admin', $_SESSION['user_id'], 'EDIT_KATEGORI', "ID: $id_kategori");
        $success = 'Kategori berhasil diupdate';
        
        header('Location: kategori.php');
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// DELETE
if (isset($_GET['delete'])) {
    try {
        $id_kategori = (int)$_GET['delete'];
        
        // Cek apakah kategori memiliki pengaduan
        $stmt = $db->prepare("SELECT COUNT(*) as total FROM aspirasi WHERE id_kategori = ?");
        $stmt->execute([$id_kategori]);
        $count = $stmt->fetch()['total'];
        
        if ($count > 0) {
            throw new Exception("Tidak dapat menghapus kategori karena masih memiliki $count pengaduan. Hapus atau pindahkan pengaduan terlebih dahulu.");
        }
        
        $stmt = $db->prepare("DELETE FROM kategori WHERE id_kategori = ?");
        $stmt->execute([$id_kategori]);
        
        $security->logActivity('admin', $_SESSION['user_id'], 'HAPUS_KATEGORI', "ID: $id_kategori");
        $success = 'Kategori berhasil dihapus';
        
        header('Location: kategori.php');
        exit();
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// ==============================================
// AMBIL DATA KATEGORI DENGAN COUNT PENGADUAN
// ==============================================
$stmt = $db->query("
    SELECT k.*, 
           COUNT(a.id_aspirasi) as jumlah_pengaduan,
           SUM(CASE WHEN a.status = 'Menunggu' THEN 1 ELSE 0 END) as menunggu,
           SUM(CASE WHEN a.status = 'Proses' THEN 1 ELSE 0 END) as proses,
           SUM(CASE WHEN a.status = 'Selesai' THEN 1 ELSE 0 END) as selesai
    FROM kategori k
    LEFT JOIN aspirasi a ON k.id_kategori = a.id_kategori
    GROUP BY k.id_kategori
    ORDER BY k.id_kategori ASC
");
$kategori_list = $stmt->fetchAll();

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Kategori - SIPADU Admin</title>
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
        .btn-success {
            background: linear-gradient(135deg, #10b981, #059669);
        }
        .btn-danger {
            background: linear-gradient(135deg, #ef4444, #dc2626);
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
        .badge-count {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-blue { background: rgba(59, 130, 246, 0.2); color: #60a5fa; }
        .badge-yellow { background: rgba(245, 158, 11, 0.2); color: #fbbf24; }
        .badge-green { background: rgba(34, 197, 94, 0.2); color: #4ade80; }
    </style>
</head>
<body>
    <div class="relative z-10">
        <!-- Navigation -->
        <nav class="glass-card mx-4 mt-4 px-6 py-3 sticky top-0 z-50">
            <div class="flex justify-between items-center flex-wrap gap-3">
                <div class="flex items-center space-x-3">
                    <img src="assets/logo.png" alt="Logo" class="custom-logo" onerror="this.src='https://placehold.co/35x35/667eea/white?text=S'">
                    <div>
                        <span class="font-bold text-lg text-white">Manajemen Kategori</span>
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
                    <a href="logout.php" class="px-4 py-2 rounded-xl bg-red-500/20 hover:bg-red-500/30 transition text-sm text-white">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </nav>
        
        <main class="container mx-auto px-4 py-6">
            <div class="flex justify-between items-center mb-6">
                <h1 class="text-2xl font-bold text-white">Manajemen Kategori</h1>
                <button onclick="openModal('tambahModal')" class="btn-primary px-4 py-2 rounded-xl text-sm text-white flex items-center gap-2">
                    <i class="fas fa-plus"></i> Tambah Kategori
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
            
            <!-- Tabel Kategori -->
            <div class="glass-card p-4">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-white/10">
                            <tr class="text-left text-gray-400 text-xs">
                                <th class="pb-2">ID</th>
                                <th class="pb-2">Icon</th>
                                <th class="pb-2">Nama Kategori</th>
                                <th class="pb-2 text-center">Total Pengaduan</th>
                                <th class="pb-2 text-center">Menunggu</th>
                                <th class="pb-2 text-center">Diproses</th>
                                <th class="pb-2 text-center">Selesai</th>
                                <th class="pb-2 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($kategori_list as $k): ?>
                                <tr class="border-b border-white/5 hover:bg-white/5">
                                    <td class="py-2 text-white"><?= $k['id_kategori'] ?></td>
                                    <td class="py-2">
                                        <i class="<?= htmlspecialchars($k['icon']) ?> text-xl text-blue-400"></i>
                                    </td>
                                    <td class="py-2 text-white font-medium"><?= htmlspecialchars($k['ket_kategori']) ?></td>
                                    <td class="py-2 text-center">
                                        <span class="badge-count badge-blue">
                                            <?= $k['jumlah_pengaduan'] ?>
                                        </span>
                                    </td>
                                    <td class="py-2 text-center">
                                        <span class="badge-count badge-yellow">
                                            <?= $k['menunggu'] ?>
                                        </span>
                                    </td>
                                    <td class="py-2 text-center">
                                        <span class="badge-count badge-blue">
                                            <?= $k['proses'] ?>
                                        </span>
                                    </td>
                                    <td class="py-2 text-center">
                                        <span class="badge-count badge-green">
                                            <?= $k['selesai'] ?>
                                        </span>
                                    </td>
                                    <td class="py-2 text-center">
                                        <button onclick="editKategori(<?= $k['id_kategori'] ?>, '<?= htmlspecialchars($k['ket_kategori']) ?>', '<?= htmlspecialchars($k['icon']) ?>')" 
                                                class="text-blue-400 mr-2 hover:text-blue-300">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <a href="?delete=<?= $k['id_kategori'] ?>" 
                                           class="text-red-400 hover:text-red-300"
                                           onclick="return confirm('Yakin ingin menghapus kategori ini?')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Modal Tambah Kategori -->
    <div id="tambahModal" class="modal">
        <div class="glass-card w-full max-w-md mx-4 p-5">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fas fa-plus-circle text-blue-400"></i> Tambah Kategori
                </h2>
                <button onclick="closeModal('tambahModal')" class="text-gray-400 hover:text-white text-2xl">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="tambah">
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Nama Kategori</label>
                    <input type="text" name="ket_kategori" class="input-field" placeholder="Contoh: Sarana Belajar" required>
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-1 text-sm">Icon (Font Awesome)</label>
                    <input type="text" name="icon" class="input-field" placeholder="Contoh: fas fa-chalkboard" value="fas fa-folder">
                    <p class="text-gray-500 text-xs mt-1">Gunakan icon dari Font Awesome, contoh: <code class="text-blue-400">fas fa-book</code>, <code class="text-blue-400">fas fa-laptop</code></p>
                </div>
                
                <button type="submit" class="btn-primary w-full py-2 rounded-xl text-sm text-white">
                    <i class="fas fa-save mr-2"></i> Simpan
                </button>
            </form>
        </div>
    </div>
    
    <!-- Modal Edit Kategori -->
    <div id="editModal" class="modal">
        <div class="glass-card w-full max-w-md mx-4 p-5">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fas fa-edit text-blue-400"></i> Edit Kategori
                </h2>
                <button onclick="closeModal('editModal')" class="text-gray-400 hover:text-white text-2xl">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id_kategori" id="edit_id">
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Nama Kategori</label>
                    <input type="text" name="ket_kategori" id="edit_nama" class="input-field" required>
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-1 text-sm">Icon (Font Awesome)</label>
                    <input type="text" name="icon" id="edit_icon" class="input-field">
                    <p class="text-gray-500 text-xs mt-1">Gunakan icon dari Font Awesome, contoh: <code class="text-blue-400">fas fa-book</code></p>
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
        
        function editKategori(id, nama, icon) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_nama').value = nama;
            document.getElementById('edit_icon').value = icon;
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