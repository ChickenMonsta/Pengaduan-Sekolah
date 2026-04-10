<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

Security::requireAdmin();

$db = getDB();
$security = new Security($db);

$success = '';
$error = '';

// Proses verifikasi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        $nis = (int)$_POST['nis'];
        $status = $_POST['status_verifikasi'];
        
        if ($status === 'terverifikasi' || $status === 'ditolak') {
            $stmt = $db->prepare("
                UPDATE siswa 
                SET status_verifikasi = ?, verified_by = ?, verified_at = NOW() 
                WHERE nis = ?
            ");
            $stmt->execute([$status, $_SESSION['user_id'], $nis]);
            
            $security->logActivity('admin', $_SESSION['user_id'], 'VERIFIKASI_SISWA', "NIS: $nis -> $status");
            $success = "Siswa berhasil di" . ($status === 'terverifikasi' ? 'verifikasi' : 'tolak');
        }
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Ambil daftar siswa menunggu verifikasi
$stmt = $db->prepare("
    SELECT s.*, a.username as admin_name 
    FROM siswa s 
    LEFT JOIN admin a ON s.verified_by = a.id_admin 
    WHERE s.status_verifikasi = 'menunggu' 
    ORDER BY s.created_at ASC
");
$stmt->execute();
$siswa_menunggu = $stmt->fetchAll();

// Ambil daftar siswa sudah terverifikasi
$stmt = $db->prepare("
    SELECT s.*, a.username as admin_name 
    FROM siswa s 
    LEFT JOIN admin a ON s.verified_by = a.id_admin 
    WHERE s.status_verifikasi != 'menunggu' 
    ORDER BY s.verified_at DESC
");
$stmt->execute();
$siswa_terverifikasi = $stmt->fetchAll();

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Siswa - SIPADU Admin</title>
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
        .foto-profil {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            object-fit: cover;
            cursor: pointer;
            border: 2px solid #667eea;
        }
        .modal-img {
            max-width: 300px;
            border-radius: 16px;
        }
        .status-menunggu { background: rgba(245, 158, 11, 0.2); color: #fbbf24; }
        .status-terverifikasi { background: rgba(34, 197, 94, 0.2); color: #4ade80; }
        .status-ditolak { background: rgba(239, 68, 68, 0.2); color: #f87171; }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.9);
            backdrop-filter: blur(5px);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        .modal.active { display: flex; }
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
                        <span class="font-bold text-lg text-white">Verifikasi Siswa</span>
                        <span class="text-xs text-gray-400 ml-2">Administrator</span>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="dashboard_admin.php" class="px-4 py-2 rounded-xl bg-blue-500/20 hover:bg-blue-500/30 transition text-sm text-white">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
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
            <h1 class="text-2xl font-bold mb-6 text-white">Verifikasi Akun Siswa</h1>
            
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
            
            <!-- Tabs -->
            <div class="flex gap-2 mb-6">
                <button onclick="showTab('menunggu')" id="tabMenungguBtn" class="tab-btn px-5 py-2 rounded-xl bg-white/10 hover:bg-white/20 transition text-white text-sm flex items-center gap-2">
                    <i class="fas fa-clock"></i> Menunggu Verifikasi <span class="bg-yellow-500/30 px-2 py-0.5 rounded-full text-xs"><?= count($siswa_menunggu) ?></span>
                </button>
                <button onclick="showTab('terverifikasi')" id="tabTerverifikasiBtn" class="tab-btn px-5 py-2 rounded-xl bg-white/10 hover:bg-white/20 transition text-white text-sm flex items-center gap-2">
                    <i class="fas fa-check-circle"></i> Terverifikasi
                </button>
            </div>
            
            <!-- Tabel Menunggu Verifikasi -->
            <div id="tabMenunggu" class="tab-content">
                <div class="glass-card p-4">
                    <h2 class="text-lg font-bold mb-4 text-white flex items-center gap-2">
                        <i class="fas fa-user-clock text-yellow-400"></i> Daftar Siswa Menunggu Verifikasi
                    </h2>
                    
                    <?php if (empty($siswa_menunggu)): ?>
                        <div class="text-center py-8 text-gray-400">
                            <i class="fas fa-check-circle text-5xl mb-3 text-green-400"></i>
                            <p>Tidak ada siswa yang menunggu verifikasi</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="border-b border-white/10">
                                    <tr class="text-left text-gray-400 text-xs">
                                        <th class="pb-2">Foto</th>
                                        <th class="pb-2">NIS</th>
                                        <th class="pb-2">Nama</th>
                                        <th class="pb-2">Kelas</th>
                                        <th class="pb-2">Email</th>
                                        <th class="pb-2">Tanggal Daftar</th>
                                        <th class="pb-2">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($siswa_menunggu as $s): ?>
                                        <tr class="border-b border-white/5 hover:bg-white/5">
                                            <td class="py-2">
                                                <?php if ($s['foto_profil']): ?>
                                                    <img src="../<?= $s['foto_profil'] ?>" class="foto-profil" onclick="showImage('../<?= $s['foto_profil'] ?>')">
                                                <?php else: ?>
                                                    <div class="w-[60px] h-[60px] rounded-full bg-gray-600 flex items-center justify-center">
                                                        <i class="fas fa-user text-2xl text-gray-400"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-2 text-white"><?= $s['nis'] ?></td>
                                            <td class="py-2 text-white"><?= htmlspecialchars($s['nama']) ?></td>
                                            <td class="py-2 text-white"><?= htmlspecialchars($s['kelas']) ?></td>
                                            <td class="py-2 text-white"><?= htmlspecialchars($s['email']) ?></td>
                                            <td class="py-2 text-white text-xs"><?= date('d/m/Y H:i', strtotime($s['created_at'])) ?></td>
                                            <td class="py-2">
                                                <form method="POST" class="inline-block" onsubmit="return confirm('Verifikasi siswa ini?')">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                                    <input type="hidden" name="action" value="verifikasi">
                                                    <input type="hidden" name="nis" value="<?= $s['nis'] ?>">
                                                    <input type="hidden" name="status_verifikasi" value="terverifikasi">
                                                    <button type="submit" class="btn-success px-3 py-1 rounded-lg text-white text-xs mr-1">
                                                        <i class="fas fa-check"></i> Verifikasi
                                                    </button>
                                                </form>
                                                <form method="POST" class="inline-block" onsubmit="return confirm('Tolak pendaftaran siswa ini?')">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                                    <input type="hidden" name="action" value="verifikasi">
                                                    <input type="hidden" name="nis" value="<?= $s['nis'] ?>">
                                                    <input type="hidden" name="status_verifikasi" value="ditolak">
                                                    <button type="submit" class="btn-danger px-3 py-1 rounded-lg text-white text-xs">
                                                        <i class="fas fa-times"></i> Tolak
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Tabel Sudah Terverifikasi -->
            <div id="tabTerverifikasi" class="tab-content" style="display: none;">
                <div class="glass-card p-4">
                    <h2 class="text-lg font-bold mb-4 text-white flex items-center gap-2">
                        <i class="fas fa-user-check text-green-400"></i> Daftar Siswa Terverifikasi
                    </h2>
                    
                    <?php if (empty($siswa_terverifikasi)): ?>
                        <div class="text-center py-8 text-gray-400">
                            <i class="fas fa-inbox text-5xl mb-3"></i>
                            <p>Belum ada siswa yang terverifikasi</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="border-b border-white/10">
                                    <tr class="text-left text-gray-400 text-xs">
                                        <th class="pb-2">Foto</th>
                                        <th class="pb-2">NIS</th>
                                        <th class="pb-2">Nama</th>
                                        <th class="pb-2">Kelas</th>
                                        <th class="pb-2">Status</th>
                                        <th class="pb-2">Diverifikasi Oleh</th>
                                        <th class="pb-2">Tanggal Verifikasi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($siswa_terverifikasi as $s): ?>
                                        <tr class="border-b border-white/5 hover:bg-white/5">
                                            <td class="py-2">
                                                <?php if ($s['foto_profil']): ?>
                                                    <img src="../<?= $s['foto_profil'] ?>" class="foto-profil" onclick="showImage('../<?= $s['foto_profil'] ?>')">
                                                <?php else: ?>
                                                    <div class="w-[60px] h-[60px] rounded-full bg-gray-600 flex items-center justify-center">
                                                        <i class="fas fa-user text-2xl text-gray-400"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-2 text-white"><?= $s['nis'] ?></td>
                                            <td class="py-2 text-white"><?= htmlspecialchars($s['nama']) ?></td>
                                            <td class="py-2 text-white"><?= htmlspecialchars($s['kelas']) ?></td>
                                            <td class="py-2">
                                                <span class="px-2 py-1 rounded-full text-xs status-<?= $s['status_verifikasi'] ?>">
                                                    <?= $s['status_verifikasi'] === 'terverifikasi' ? '✅ Terverifikasi' : '❌ Ditolak' ?>
                                                </span>
                                            </td>
                                            <td class="py-2 text-white text-xs"><?= htmlspecialchars($s['admin_name'] ?? '-') ?></td>
                                            <td class="py-2 text-white text-xs"><?= date('d/m/Y H:i', strtotime($s['verified_at'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Modal Gambar -->
    <div id="imageModal" class="modal">
        <div class="relative">
            <button onclick="closeImageModal()" class="absolute -top-10 right-0 text-white text-3xl hover:text-gray-300">&times;</button>
            <img id="modalImage" src="" class="modal-img">
        </div>
    </div>
    
    <script>
        function showTab(tab) {
            if (tab === 'menunggu') {
                document.getElementById('tabMenunggu').style.display = 'block';
                document.getElementById('tabTerverifikasi').style.display = 'none';
            } else {
                document.getElementById('tabMenunggu').style.display = 'none';
                document.getElementById('tabTerverifikasi').style.display = 'block';
            }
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
            if (e.key === 'Escape') closeImageModal();
        });
        
        document.getElementById('imageModal').addEventListener('click', (e) => {
            if (e.target === document.getElementById('imageModal')) closeImageModal();
        });
    </script>
</body>
</html>