<?php
/**
 * index.php - Halaman Beranda PREMIUM FINAL
 * Dengan fitur lengkap: Pagination, Detail Modal, WA Button, Progres, GLB Model
 * Tambahan: Foto Profil di Navbar untuk user yang login
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

$db = getDB();
$isLoggedIn = Security::isLoggedIn();
$userName = '';
$userRole = '';

if ($isLoggedIn) {
    $userName = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User';
    $userRole = $_SESSION['role'] ?? '';
}

// Ambil statistik publik
$stmt = $db->query("SELECT COUNT(*) as total FROM aspirasi");
$total_pengaduan = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COUNT(*) as total FROM aspirasi WHERE status = 'Selesai'");
$total_selesai = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COUNT(*) as total FROM aspirasi WHERE status != 'Selesai'");
$total_belum_selesai = $stmt->fetch()['total'];

// Hitung persentase progres
$progress_percent = $total_pengaduan > 0 ? round(($total_selesai / $total_pengaduan) * 100) : 0;

$stmt = $db->query("SELECT COUNT(*) as total FROM siswa");
$total_siswa = $stmt->fetch()['total'];

// Pagination untuk pengaduan selesai
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 5;
$offset = ($page - 1) * $limit;

// Hitung total data untuk pagination
$stmt = $db->query("SELECT COUNT(*) as total FROM aspirasi WHERE status = 'Selesai'");
$total_data = $stmt->fetch()['total'];
$total_pages = ceil($total_data / $limit);

// Ambil pengaduan selesai dengan pagination
$stmt = $db->prepare("
    SELECT a.id_aspirasi, a.nis, a.lokasi, a.ket, a.foto, a.status, a.feedback, a.created_at,
           k.ket_kategori 
    FROM aspirasi a 
    JOIN kategori k ON a.id_kategori = k.id_kategori 
    WHERE a.status = 'Selesai'
    ORDER BY a.created_at DESC 
    LIMIT ? OFFSET ?
");
$stmt->bindValue(1, $limit, PDO::PARAM_INT);
$stmt->bindValue(2, $offset, PDO::PARAM_INT);
$stmt->execute();
$pengaduan_selesai = $stmt->fetchAll();

// Ambil foto profil untuk siswa yang login
$foto_profil = null;
if ($isLoggedIn && $userRole === 'siswa') {
    $stmt = $db->prepare("SELECT foto_profil FROM siswa WHERE nis = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $foto_profil = $stmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Waduh! - Sistem Pengaduan Sarana Sekolah</title>
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- GLTF Loader untuk GLB 3D Model -->
    <script type="importmap">
        {
            "imports": {
                "three": "https://unpkg.com/three@0.128.0/build/three.module.js",
                "three/addons/": "https://unpkg.com/three@0.128.0/examples/jsm/"
            }
        }
    </script>
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    
    <style>
        * { font-family: 'Inter', sans-serif; }
        body { overflow-x: hidden; }
        .glass-card {
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(12px);
            border-radius: 24px;
            border: 1px solid rgba(255, 255, 255, 0.15);
            transition: all 0.3s ease;
        }
        .glass-card:hover {
            border-color: rgba(102, 126, 234, 0.5);
            transform: translateY(-5px);
        }
        .gradient-text {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.4);
        }
        #canvas-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
        }
        .stat-number {
            font-size: 48px;
            font-weight: 800;
            background: linear-gradient(135deg, #667eea, #a8b4ff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .pagination .active {
            background: linear-gradient(135deg, #667eea, #764ba2);
        }
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        .custom-logo {
            width: 50px;
            height: 40px;
            object-fit: contain;
        }
        .wa-button {
            position: fixed;
            bottom: 30px;
            right: 30px;
            z-index: 1000;
            background: #25D366;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.3);
            transition: all 0.3s ease;
            cursor: pointer;
        }
        .wa-button:hover {
            transform: scale(1.1);
            box-shadow: 0 6px 20px rgba(37, 211, 102, 0.4);
        }
        .wa-button i {
            font-size: 32px;
            color: white;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            backdrop-filter: blur(8px);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        .modal.active {
            display: flex;
            animation: fadeIn 0.3s ease;
        }
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        .progress-bar {
            height: 12px;
            background: rgba(255,255,255,0.2);
            border-radius: 10px;
            overflow: hidden;
        }
        .progress-fill {
            height: 100%;
            background: linear-gradient(135deg, #10b981, #059669);
            border-radius: 10px;
            transition: width 0.5s ease;
        }
        .social-link {
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .social-link:hover {
            color: #667eea;
            transform: translateY(-2px);
        }
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-Menunggu { background: rgba(245, 158, 11, 0.2); color: #fbbf24; }
        .status-Proses { background: rgba(59, 130, 246, 0.2); color: #60a5fa; }
        .status-Selesai { background: rgba(34, 197, 94, 0.2); color: #4ade80; }
    </style>
</head>
<body class="text-white">

<div id="canvas-container"></div>

<!-- Floating WA Button -->
<a href="https://wa.me/6281234567890?text=Halo%20Waduh!%2C%20saya%20ingin%20bertanya%20tentang%20pengaduan%20sarana%20sekolah" 
   target="_blank" 
   class="wa-button"
   title="Hubungi Customer Service">
    <i class="fab fa-whatsapp"></i>
</a>

<!-- Navigation -->
<nav class="glass-card mx-6 mt-6 px-6 py-4 sticky top-0 z-50">
    <div class="container mx-auto flex justify-between items-center flex-wrap gap-4">
        <div class="flex items-center space-x-3">
            <img src="assets/logo.png" 
                 alt="Logo Waduh!" 
                 class="custom-logo"
                 onerror="this.src='https://placehold.co/40x40/667eea/white?text=W'">
            <div>
                <span class="font-bold text-2xl">Waduh!</span>
                <span class="text-sm text-gray-300 ml-2 hidden md:inline">| Sistem Pengaduan Sarana</span>
            </div>
        </div>
        
        <div class="hidden md:flex space-x-8">
            <a href="#home" class="hover:text-blue-400 transition">Beranda</a>
            <a href="#layanan" class="hover:text-blue-400 transition">Tentang</a>
            <a href="#features" class="hover:text-blue-400 transition">Fitur</a>
            <a href="#stats" class="hover:text-blue-400 transition">Statistik</a>
            <a href="#reports" class="hover:text-blue-400 transition">Pengaduan</a>
        </div>
        
        <div class="flex space-x-3">
            <?php if ($isLoggedIn): ?>
                <div class="flex items-center gap-3">
                    <!-- Foto Profil -->
                    <?php if ($userRole === 'siswa' && $foto_profil && file_exists(__DIR__ . '/../' . $foto_profil)): ?>
                        <img src="<?= $foto_profil ?>" 
                             alt="Foto Profil" 
                             class="w-10 h-10 rounded-full object-cover border-2 border-blue-500">
                    <?php elseif ($userRole === 'siswa'): ?>
                        <div class="user-avatar">
                            <?= strtoupper(substr($userName, 0, 1)) ?>
                        </div>
                    <?php elseif ($userRole === 'admin'): ?>
                        <div class="user-avatar bg-gradient-to-r from-red-500 to-pink-600">
                            <i class="fas fa-crown text-white text-sm"></i>
                        </div>
                    <?php else: ?>
                        <div class="user-avatar">
                            <i class="fas fa-user text-white text-sm"></i>
                        </div>
                    <?php endif; ?>
                    
                    <div class="hidden sm:block">
                        <div class="text-sm font-semibold"><?= htmlspecialchars($userName) ?></div>
                        <div class="text-xs text-gray-400"><?= $userRole === 'admin' ? 'Administrator' : 'Siswa' ?></div>
                    </div>
                    
                    <?php if ($userRole === 'admin'): ?>
                        <a href="dashboard_admin.php" class="px-4 py-2 rounded-xl bg-blue-500/20 hover:bg-blue-500/30 transition">
                            <i class="fas fa-tachometer-alt"></i> Dashboard
                        </a>
                    <?php else: ?>
                        <a href="dashboard_siswa.php" class="px-4 py-2 rounded-xl bg-blue-500/20 hover:bg-blue-500/30 transition">
                            <i class="fas fa-tachometer-alt"></i> Dashboard
                        </a>
                    <?php endif; ?>
                    <a href="logout.php" class="px-4 py-2 rounded-xl bg-red-500/20 hover:bg-red-500/30 transition">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            <?php else: ?>
                <a href="login.php" class="px-5 py-2 rounded-xl border border-white/30 hover:bg-white/10 transition">
                    <i class="fas fa-sign-in-alt mr-2"></i>Login
                </a>
                <a href="register.php" class="btn-primary px-5 py-2 rounded-xl font-semibold">
                    <i class="fas fa-user-plus mr-2"></i>Daftar
                </a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<!-- Hero Section -->
<section id="home" class="min-h-screen flex items-center justify-center px-6">
    <div class="text-center max-w-4xl mx-auto" data-aos="fade-up">
        <div class="inline-block px-4 py-2 rounded-full bg-white/10 backdrop-blur-sm mb-6">
            <span class="text-sm">✨ Solusi Cerdas untuk Sekolah ✨</span>
        </div>
        <h1 class="text-5xl md:text-7xl font-bold mb-6">
            Sampaikan <span class="gradient-text">Pengaduan</span><br>
            Sarana Sekolah dengan Mudah
        </h1>
        <p class="text-xl text-gray-300 mb-8 max-w-2xl mx-auto">
            Platform pengaduan sarana dan prasarana sekolah yang cepat, transparan, dan responsif.
        </p>
        <div class="flex flex-col sm:flex-row gap-4 justify-center">
            <?php if ($isLoggedIn): ?>
                <a href="<?= $userRole === 'admin' ? 'dashboard_admin.php' : 'dashboard_siswa.php' ?>" class="btn-primary px-8 py-4 rounded-xl font-semibold text-lg inline-flex items-center gap-2">
                    <i class="fas fa-tachometer-alt"></i> Buka Dashboard
                </a>
            <?php else: ?>
                <a href="register.php" class="btn-primary px-8 py-4 rounded-xl font-semibold text-lg inline-flex items-center gap-2">
                    <i class="fas fa-paper-plane"></i> Mulai Laporkan
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Stats Section -->
<section id="stats" class="py-16 px-6">
    <div class="container mx-auto">
        <div class="grid md:grid-cols-4 gap-6 mb-8">
            <div class="glass-card p-6 text-center" data-aos="zoom-in">
                <i class="fas fa-clipboard-list text-4xl text-blue-400 mb-3"></i>
                <div class="stat-number"><?= number_format($total_pengaduan) ?></div>
                <div class="text-gray-300 mt-2">Total Pengaduan</div>
            </div>
            <div class="glass-card p-6 text-center" data-aos="zoom-in" data-aos-delay="100">
                <i class="fas fa-check-circle text-4xl text-green-400 mb-3"></i>
                <div class="stat-number"><?= number_format($total_selesai) ?></div>
                <div class="text-gray-300 mt-2">Selesai Ditangani</div>
            </div>
            <div class="glass-card p-6 text-center" data-aos="zoom-in" data-aos-delay="200">
                <i class="fas fa-users text-4xl text-purple-400 mb-3"></i>
                <div class="stat-number"><?= number_format($total_siswa) ?></div>
                <div class="text-gray-300 mt-2">Siswa Aktif</div>
            </div>
            <div class="glass-card p-6" data-aos="zoom-in" data-aos-delay="300">
                <div class="text-center mb-2">
                    <i class="fas fa-chart-line text-4xl text-orange-400"></i>
                </div>
                <div class="text-2xl font-bold text-center mb-2"><?= $progress_percent ?>%</div>
                <div class="text-gray-300 text-center text-sm mb-2">Progres Penyelesaian</div>
                <div class="progress-bar">
                    <div class="progress-fill" style="width: <?= $progress_percent ?>%"></div>
                </div>
                <div class="flex justify-between text-xs text-gray-400 mt-2">
                    <span>Belum: <?= $total_pengaduan - $total_selesai ?></span>
                    <span>Selesai: <?= $total_selesai ?></span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ============================================== -->
<!-- LAYANAN & INFORMASI SECTION (TENTANG KAMI) -->
<!-- ============================================== -->
<section id="layanan" class="py-20 px-6">
    <div class="container mx-auto">
        <div class="glass-card p-8 md:p-12" data-aos="fade-up">
            <div class="flex flex-col md:flex-row gap-10 items-center">
                
                <!-- Gambar/Ilustrasi di kiri -->
                <div class="md:w-1/2 flex justify-center" data-aos="fade-right" data-aos-duration="1000">
                    <div class="relative w-full max-w-md aspect-square bg-gradient-to-br from-blue-500/10 to-purple-600/10 rounded-3xl flex items-center justify-center">
                        <div class="text-center">
                            <i class="fas fa-headset text-7xl text-blue-400 mb-4"></i>
                            <i class="fas fa-chalkboard-user text-5xl text-purple-400 block"></i>
                            <i class="fas fa-school text-3xl text-green-400 mt-4"></i>
                        </div>
                    </div>
                </div>
                
                <!-- Teks di kanan -->
                <div class="md:w-1/2" data-aos="fade-left" data-aos-duration="1000">
                    <div class="inline-block px-4 py-1 rounded-full bg-blue-500/20 text-blue-400 text-sm mb-4">
                        <i class="fas fa-info-circle mr-1"></i> Tentang Kami
                    </div>
                    <h2 class="text-3xl md:text-4xl font-bold mb-4">
                        Apa Saja Layanan Yang Tersedia di <span class="gradient-text">Waduh!</span>?
                    </h2>
                    <p class="text-gray-300 mb-4 leading-relaxed">
                        Waduh! menyediakan platform pengaduan sarana dan prasarana sekolah yang cepat, transparan, dan responsif. 
                        Kami hadir untuk memastikan setiap keluhan siswa didengar dan ditindaklanjuti dengan baik.
                    </p>
                    <p class="text-gray-300 mb-4 leading-relaxed">
                        Selain sebagai pusat pengaduan, Waduh! juga merupakan pusat informasi bagi:
                    </p>
                    <ul class="space-y-3 mb-6">
                        <li class="flex items-center gap-3">
                            <div class="w-8 h-8 bg-gradient-to-r from-blue-500 to-purple-600 rounded-lg flex items-center justify-center">
                                <i class="fas fa-user-graduate text-white text-sm"></i>
                            </div>
                            <span class="text-gray-300">Siswa Aktif</span>
                        </li>
                        <li class="flex items-center gap-3">
                            <div class="w-8 h-8 bg-gradient-to-r from-green-500 to-teal-600 rounded-lg flex items-center justify-center">
                                <i class="fas fa-users text-white text-sm"></i>
                            </div>
                            <span class="text-gray-300">Alumni</span>
                        </li>
                        <li class="flex items-center gap-3">
                            <div class="w-8 h-8 bg-gradient-to-r from-orange-500 to-red-600 rounded-lg flex items-center justify-center">
                                <i class="fas fa-building text-white text-sm"></i>
                            </div>
                            <span class="text-gray-300">Masyarakat Umum</span>
                        </li>
                    </ul>
                    <div class="bg-white/5 p-4 rounded-xl border-l-4 border-blue-500">
                        <p class="text-gray-300 text-sm italic">
                            <i class="fas fa-quote-left text-blue-400 mr-2"></i>
                            Kami akan berusaha memberikan pelayanan dan informasi yang tepat sesuai dengan permintaan dan kebutuhan. 
                            Hal-hal lain yang tidak dapat diselesaikan langsung akan kami arahkan ke unit terkait yang ada di sekolah.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Features Section -->
<section id="features" class="py-20 px-6">
    <div class="container mx-auto">
        <div class="text-center mb-16" data-aos="fade-up">
            <h2 class="text-4xl md:text-5xl font-bold mb-4">Fitur <span class="gradient-text">Unggulan</span></h2>
            <p class="text-gray-300 text-lg">Kami menyediakan berbagai fitur modern untuk memudahkan proses pengaduan</p>
        </div>
        <div class="grid md:grid-cols-3 gap-8">
            <div class="glass-card p-8 text-center">
                <div class="w-20 h-20 bg-gradient-to-r from-blue-500 to-purple-600 rounded-2xl flex items-center justify-center mx-auto mb-5">
                    <i class="fas fa-pen-alt text-3xl"></i>
                </div>
                <h3 class="text-xl font-bold mb-3">Pengaduan Real-time</h3>
                <p class="text-gray-300">Laporkan masalah kapan saja dan dimana saja</p>
            </div>
            <div class="glass-card p-8 text-center">
                <div class="w-20 h-20 bg-gradient-to-r from-green-500 to-teal-600 rounded-2xl flex items-center justify-center mx-auto mb-5">
                    <i class="fas fa-chart-line text-3xl"></i>
                </div>
                <h3 class="text-xl font-bold mb-3">Tracking Status</h3>
                <p class="text-gray-300">Pantau progress pengaduan secara real-time</p>
            </div>
            <div class="glass-card p-8 text-center">
                <div class="w-20 h-20 bg-gradient-to-r from-orange-500 to-red-600 rounded-2xl flex items-center justify-center mx-auto mb-5">
                    <i class="fas fa-image text-3xl"></i>
                </div>
                <h3 class="text-xl font-bold mb-3">Upload Bukti</h3>
                <p class="text-gray-300">Lampirkan foto sebagai bukti pendukung</p>
            </div>
        </div>
    </div>
</section>

<!-- Recent Reports Section dengan Pagination -->
<section id="reports" class="py-20 px-6">
    <div class="container mx-auto">
        <div class="glass-card p-8" data-aos="fade-up">
            <div class="flex items-center gap-3 mb-6">
                <i class="fas fa-check-circle text-2xl text-green-400"></i>
                <h2 class="text-2xl font-bold">Pengaduan Yang Selesai</h2>
                <span class="text-sm text-gray-400">(Total: <?= $total_data ?> pengaduan)</span>
            </div>
            
            <?php if (empty($pengaduan_selesai)): ?>
                <div class="text-center py-12 text-gray-400">
                    <i class="fas fa-inbox text-5xl mb-3"></i>
                    <p>Belum ada pengaduan yang selesai</p>
                </div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($pengaduan_selesai as $p): ?>
                        <div class="border-b border-white/10 pb-4 last:border-0 hover:bg-white/5 transition p-3 rounded-xl">
                            <div class="flex flex-wrap justify-between items-start gap-3">
                                <div class="flex-1">
                                    <div class="flex flex-wrap items-center gap-2 mb-2">
                                        <span class="px-2 py-1 rounded-lg text-xs bg-white/10">
                                            <i class="fas fa-tag mr-1"></i> <?= Security::escape($p['ket_kategori']) ?>
                                        </span>
                                        <span class="text-xs text-gray-400">
                                            <i class="fas fa-calendar mr-1"></i> <?= date('d/m/Y', strtotime($p['created_at'])) ?>
                                        </span>
                                        <span class="text-xs text-green-400">
                                            <i class="fas fa-check-circle"></i> Selesai
                                        </span>
                                    </div>
                                    <h3 class="font-semibold text-lg"><?= Security::escape($p['ket']) ?></h3>
                                    <?php if ($p['lokasi']): ?>
                                        <div class="text-xs text-gray-400 mt-1">
                                            <i class="fas fa-location-dot"></i> <?= Security::escape($p['lokasi']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <button onclick="showDetail(<?= $p['id_aspirasi'] ?>)" 
                                            class="text-blue-400 text-sm mt-2 hover:underline inline-flex items-center gap-1">
                                        <i class="fas fa-eye"></i> Lihat Detail
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="flex justify-center gap-2 mt-8 flex-wrap">
                    <a href="?page=1" class="px-3 py-2 rounded-lg glass-card hover:bg-white/10 transition <?= $page == 1 ? 'opacity-50 cursor-not-allowed' : '' ?>">
                        <i class="fas fa-chevron-left"></i> First
                    </a>
                    
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    ?>
                    
                    <?php if ($start_page > 1): ?>
                        <span class="px-3 py-2">...</span>
                    <?php endif; ?>
                    
                    <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <a href="?page=<?= $i ?>" class="px-4 py-2 rounded-lg <?= $i == $page ? 'btn-primary' : 'glass-card hover:bg-white/10' ?> transition">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                    
                    <?php if ($end_page < $total_pages): ?>
                        <span class="px-3 py-2">...</span>
                    <?php endif; ?>
                    
                    <a href="?page=<?= $total_pages ?>" class="px-3 py-2 rounded-lg glass-card hover:bg-white/10 transition <?= $page == $total_pages ? 'opacity-50 cursor-not-allowed' : '' ?>">
                        Last <i class="fas fa-chevron-right"></i>
                    </a>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Modal Detail Pengaduan -->
<div id="detailModal" class="modal">
    <div class="glass-card w-full max-w-2xl mx-4 p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-xl font-bold flex items-center gap-2">
                <i class="fas fa-file-alt text-blue-400"></i> Detail Pengaduan
            </h2>
            <button onclick="closeModal()" class="text-gray-400 hover:text-white text-2xl">&times;</button>
        </div>
        <div id="detailContent">
            <div class="text-center py-8">
                <i class="fas fa-spinner fa-spin text-2xl"></i>
                <p class="mt-2">Memuat data...</p>
            </div>
        </div>
    </div>
</div>

<!-- Footer -->
<footer class="py-10 px-6 border-t border-white/10">
    <div class="container mx-auto text-center">
        <div class="flex justify-center gap-6 mb-4">
            <a href="https://www.instagram.com/syarl.id" target="_blank" class="social-link text-gray-400 hover:text-pink-400">
                <i class="fab fa-instagram text-xl"></i> Instagram
            </a>
            <a href="https://github.com/ChickenMonsta" target="_blank" class="social-link text-gray-400 hover:text-gray-300">
                <i class="fab fa-github text-xl"></i> GitHub
            </a>
        </div>
        <p class="text-gray-400">&copy; 2026 Waduh! - Sistem Pengaduan Sarana Sekolah</p>
        <p class="text-gray-500 text-sm mt-2">Created with <i class="fas fa-heart text-red-400"></i> by ChickenMonsta</p>
    </div>
</footer>

<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script type="module">
    import * as THREE from 'three';
    import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
    
    AOS.init({ once: true, duration: 800 });
    
    const USE_GLB_MODEL = true;
    const GLB_MODEL_PATH = 'models/LogoSMK7syarel.glb';
    
    const container = document.getElementById('canvas-container');
    const scene = new THREE.Scene();
    scene.background = new THREE.Color(0x0a0a2a);
    
    const camera = new THREE.PerspectiveCamera(75, window.innerWidth / window.innerHeight, 0.1, 1000);
    camera.position.z = 30;
    
    const renderer = new THREE.WebGLRenderer({ antialias: true });
    renderer.setSize(window.innerWidth, window.innerHeight);
    renderer.setPixelRatio(window.devicePixelRatio);
    renderer.setClearColor(0x0a0a2a, 1);
    container.appendChild(renderer.domElement);
    
    // Particle System
    const particlesGeometry = new THREE.BufferGeometry();
    const particlesCount = 2000;
    const posArray = new Float32Array(particlesCount * 3);
    for (let i = 0; i < particlesCount * 3; i += 3) {
        posArray[i] = (Math.random() - 0.5) * 200;
        posArray[i+1] = (Math.random() - 0.5) * 100;
        posArray[i+2] = (Math.random() - 0.5) * 100 - 50;
    }
    particlesGeometry.setAttribute('position', new THREE.BufferAttribute(posArray, 3));
    const particlesMaterial = new THREE.PointsMaterial({ size: 0.2, color: 0x667eea, transparent: true, opacity: 0.6, blending: THREE.AdditiveBlending });
    const particlesMesh = new THREE.Points(particlesGeometry, particlesMaterial);
    scene.add(particlesMesh);
    
    // Main Model
    let mainModel = null;
    
    if (USE_GLB_MODEL) {
        const loader = new GLTFLoader();
        loader.load(GLB_MODEL_PATH, 
            (gltf) => {
                mainModel = gltf.scene;
                mainModel.scale.set(12, 12, 12);
                mainModel.position.set(0, -2, 0);
                scene.add(mainModel);
            },
            (xhr) => {
                console.log((xhr.loaded / xhr.total * 100) + '% loaded');
            },
            (error) => {
                console.error('Error loading GLB model:', error);
                createDefaultModel();
            }
        );
    } else {
        createDefaultModel();
    }
    
    function createDefaultModel() {
        const geometry = new THREE.TorusKnotGeometry(3, 0.8, 200, 32, 3, 4);
        const material = new THREE.MeshStandardMaterial({ color: 0x764ba2, roughness: 0.3, metalness: 0.7, emissive: 0x1a0a3a });
        mainModel = new THREE.Mesh(geometry, material);
        scene.add(mainModel);
    }
    
    // Lights
    const ambientLight = new THREE.AmbientLight(0x404060);
    scene.add(ambientLight);
    const pointLight = new THREE.PointLight(0xffffff, 1);
    pointLight.position.set(10, 10, 10);
    scene.add(pointLight);
    const pointLight2 = new THREE.PointLight(0x667eea, 0.5);
    pointLight2.position.set(-5, 5, 10);
    scene.add(pointLight2);
    const pointLight3 = new THREE.PointLight(0x764ba2, 0.5);
    pointLight3.position.set(5, -5, 10);
    scene.add(pointLight3);
    
    let time = 0;
    function animate() {
        requestAnimationFrame(animate);
        time += 0.005;
        
        if (mainModel) {
            mainModel.rotation.x = time * 0.5;
            mainModel.rotation.y = time * 0.3;
            mainModel.rotation.z = time * 0.2;
        }
        
        particlesMesh.rotation.y = time * 0.05;
        particlesMesh.rotation.x = time * 0.03;
        
        camera.position.z = 30 + Math.sin(time * 0.3) * 1;
        
        renderer.render(scene, camera);
    }
    animate();
    
    window.addEventListener('resize', () => {
        camera.aspect = window.innerWidth / window.innerHeight;
        camera.updateProjectionMatrix();
        renderer.setSize(window.innerWidth, window.innerHeight);
    });
</script>

<script>
    function openModal() {
        document.getElementById('detailModal').classList.add('active');
        document.body.style.overflow = 'hidden';
    }
    
    function closeModal() {
        document.getElementById('detailModal').classList.remove('active');
        document.body.style.overflow = 'auto';
    }
    
    function extractFeedbackText(feedback) {
        if (!feedback) return '';
        const photoMatch = feedback.match(/\n\n\[Bukti Foto:.*?\]/);
        if (photoMatch) {
            return feedback.replace(photoMatch[0], '');
        }
        return feedback;
    }
    
    function extractFeedbackPhoto(feedback) {
        if (!feedback) return null;
        const match = feedback.match(/\[Bukti Foto: (.*?)\]/);
        return match ? match[1] : null;
    }
    
    async function showDetail(id) {
        openModal();
        document.getElementById('detailContent').innerHTML = `
            <div class="text-center py-8">
                <i class="fas fa-spinner fa-spin text-2xl"></i>
                <p class="mt-2">Memuat data...</p>
            </div>
        `;
        
        try {
            <?php if ($isLoggedIn): ?>
                const response = await fetch(`get_aspirasi_detail.php?id=${id}`);
            <?php else: ?>
                const response = await fetch(`get_publik_detail.php?id=${id}`);
            <?php endif; ?>
            const data = await response.json();
            
            if (data.success) {
                const statusClass = 'status-' + data.aspirasi.status;
                let statusIcon = '';
                if (data.aspirasi.status === 'Menunggu') statusIcon = '⏳';
                else if (data.aspirasi.status === 'Proses') statusIcon = '🔄';
                else if (data.aspirasi.status === 'Selesai') statusIcon = '✅';
                
                const feedbackText = extractFeedbackText(data.aspirasi.feedback);
                const feedbackPhoto = extractFeedbackPhoto(data.aspirasi.feedback);
                
                let html = `
                    <div class="space-y-4">
                        <div class="grid md:grid-cols-2 gap-4">
                            <div>
                                <label class="text-gray-400 text-sm">ID Laporan</label>
                                <div class="font-semibold">#${data.aspirasi.id_aspirasi}</div>
                            </div>
                            <div>
                                <label class="text-gray-400 text-sm">Status</label>
                                <div><span class="status-badge ${statusClass}">${statusIcon} ${data.aspirasi.status}</span></div>
                            </div>
                `;
                
                <?php if ($isLoggedIn): ?>
                    html += `
                            <div>
                                <label class="text-gray-400 text-sm">NIS Siswa</label>
                                <div>${data.aspirasi.nis}</div>
                            </div>
                            <div>
                                <label class="text-gray-400 text-sm">Nama Siswa</label>
                                <div class="font-semibold">${data.aspirasi.siswa_nama}</div>
                            </div>
                            <div>
                                <label class="text-gray-400 text-sm">Kelas</label>
                                <div>${data.aspirasi.kelas}</div>
                            </div>
                    `;
                <?php else: ?>
                    html += `
                            <div>
                                <label class="text-gray-400 text-sm">Pelapor</label>
                                <div class="font-semibold">Siswa Anonim</div>
                            </div>
                    `;
                <?php endif; ?>
                
                html += `
                            <div>
                                <label class="text-gray-400 text-sm">Kategori</label>
                                <div>${data.aspirasi.ket_kategori}</div>
                            </div>
                            <div>
                                <label class="text-gray-400 text-sm">Lokasi</label>
                                <div>${data.aspirasi.lokasi || '-'}</div>
                            </div>
                            <div>
                                <label class="text-gray-400 text-sm">Tanggal Pengaduan</label>
                                <div>${new Date(data.aspirasi.created_at).toLocaleString('id-ID')}</div>
                            </div>
                        </div>
                        
                        <div>
                            <label class="text-gray-400 text-sm">Deskripsi Pengaduan</label>
                            <div class="bg-white/5 p-3 rounded-xl mt-1">${data.aspirasi.ket}</div>
                        </div>
                `;
                
                if (data.aspirasi.foto) {
                    html += `
                        <div>
                            <label class="text-gray-400 text-sm">Foto Bukti</label>
                            <div class="mt-1">
                                <img src="../${data.aspirasi.foto}" class="max-w-full rounded-xl max-h-64 object-cover cursor-pointer" onclick="window.open('../${data.aspirasi.foto}', '_blank')">
                            </div>
                        </div>
                    `;
                }
                
                html += `
                        <div>
                            <label class="text-gray-400 text-sm">Feedback Admin</label>
                            <div class="bg-purple-500/10 p-3 rounded-xl mt-1">
                                ${feedbackText ? feedbackText.replace(/\n/g, '<br>') : '<span class="text-gray-500">Belum ada feedback</span>'}
                            </div>
                `;
                
                if (feedbackPhoto) {
                    html += `
                            <div class="mt-2">
                                <img src="../${feedbackPhoto}" class="max-w-32 max-h-32 rounded-lg cursor-pointer" onclick="window.open('../${feedbackPhoto}', '_blank')">
                            </div>
                    `;
                }
                
                html += `
                        </div>
                    </div>
                `;
                
                document.getElementById('detailContent').innerHTML = html;
            } else {
                document.getElementById('detailContent').innerHTML = `
                    <div class="text-center py-8 text-red-400">
                        <i class="fas fa-exclamation-triangle text-4xl mb-2"></i>
                        <p>${data.error || 'Gagal memuat detail pengaduan'}</p>
                    </div>
                `;
            }
        } catch (err) {
            document.getElementById('detailContent').innerHTML = `
                <div class="text-center py-8 text-red-400">
                    <i class="fas fa-exclamation-triangle text-4xl mb-2"></i>
                    <p>Terjadi kesalahan: ${err.message}</p>
                </div>
            `;
        }
    }
    
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeModal();
    });
    
    document.getElementById('detailModal').addEventListener('click', (e) => {
        if (e.target === document.getElementById('detailModal')) closeModal();
    });
</script>
</body>
</html>