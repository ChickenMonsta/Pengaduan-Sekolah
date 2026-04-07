<?php
/**
 * index.php - Halaman Beranda PREMIUM
 * Dengan deteksi login untuk menampilkan tombol logout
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
    SELECT a.*, k.ket_kategori 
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIPADU - Sistem Pengaduan Sarana Sekolah</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script type="importmap">
        {
            "imports": {
                "three": "https://unpkg.com/three@0.128.0/build/three.module.js"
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
        .btn-outline {
            border: 1px solid rgba(255, 255, 255, 0.3);
            background: rgba(255, 255, 255, 0.05);
            transition: all 0.3s ease;
        }
        .btn-outline:hover {
            border-color: #667eea;
            background: rgba(102, 126, 234, 0.2);
            transform: translateY(-3px);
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
    </style>
</head>
<body class="text-white">

<div id="canvas-container"></div>

<!-- Navigation -->
<nav class="glass-card mx-6 mt-6 px-6 py-4 sticky top-0 z-50">
    <div class="container mx-auto flex justify-between items-center flex-wrap gap-4">
        <div class="flex items-center space-x-3">
            <div class="w-12 h-12 bg-gradient-to-r from-blue-500 to-purple-600 rounded-xl flex items-center justify-center">
                <span class="text-white font-bold text-xl">S</span>
            </div>
            <div>
                <span class="font-bold text-2xl">SIPADU</span>
                <span class="text-sm text-gray-300 ml-2 hidden md:inline">| Sistem Pengaduan Sarana</span>
            </div>
        </div>
        
        <div class="hidden md:flex space-x-8">
            <a href="#home" class="hover:text-blue-400 transition">Beranda</a>
            <a href="#features" class="hover:text-blue-400 transition">Fitur</a>
            <a href="#stats" class="hover:text-blue-400 transition">Statistik</a>
            <a href="#reports" class="hover:text-blue-400 transition">Pengaduan</a>
        </div>
        
        <div class="flex space-x-3">
            <?php if ($isLoggedIn): ?>
                <!-- Tampilan ketika sudah login -->
                <div class="flex items-center gap-3">
                    <div class="user-avatar">
                        <?= strtoupper(substr($userName, 0, 1)) ?>
                    </div>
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
                <!-- Tampilan belum login -->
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
        <div class="grid md:grid-cols-4 gap-6">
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
            <div class="glass-card p-6 text-center" data-aos="zoom-in" data-aos-delay="300">
                <i class="fas fa-chart-line text-4xl text-orange-400 mb-3"></i>
                <div class="stat-number">98%</div>
                <div class="text-gray-300 mt-2">Tingkat Kepuasan</div>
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
            <div class="glass-card p-8 feature-card text-center">
                <div class="w-20 h-20 bg-gradient-to-r from-blue-500 to-purple-600 rounded-2xl flex items-center justify-center mx-auto mb-5">
                    <i class="fas fa-pen-alt text-3xl"></i>
                </div>
                <h3 class="text-xl font-bold mb-3">Pengaduan Real-time</h3>
                <p class="text-gray-300">Laporkan masalah kapan saja dan dimana saja</p>
            </div>
            <div class="glass-card p-8 feature-card text-center">
                <div class="w-20 h-20 bg-gradient-to-r from-green-500 to-teal-600 rounded-2xl flex items-center justify-center mx-auto mb-5">
                    <i class="fas fa-chart-line text-3xl"></i>
                </div>
                <h3 class="text-xl font-bold mb-3">Tracking Status</h3>
                <p class="text-gray-300">Pantau progress pengaduan secara real-time</p>
            </div>
            <div class="glass-card p-8 feature-card text-center">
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
            </div>
            
            <?php if (empty($pengaduan_selesai)): ?>
                <div class="text-center py-12 text-gray-400">
                    <i class="fas fa-inbox text-5xl mb-3"></i>
                    <p>Belum ada pengaduan yang selesai</p>
                </div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($pengaduan_selesai as $p): ?>
                        <div class="border-b border-white/10 pb-4 last:border-0">
                            <div class="flex flex-wrap justify-between items-start gap-3">
                                <div class="flex-1">
                                    <h3 class="font-semibold text-lg"><?= Security::escape($p['ket']) ?></h3>
                                    <div class="flex flex-wrap gap-3 mt-2 text-sm text-gray-400">
                                        <span><i class="fas fa-tag mr-1"></i> <?= Security::escape($p['ket_kategori']) ?></span>
                                        <span><i class="fas fa-calendar mr-1"></i> <?= date('d/m/Y', strtotime($p['created_at'])) ?></span>
                                        <span class="text-green-400"><i class="fas fa-check-circle mr-1"></i> Selesai</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="flex justify-center gap-2 mt-8">
                    <a href="?page=1" class="px-3 py-2 rounded-lg glass-card hover:bg-white/10 transition <?= $page == 1 ? 'opacity-50 cursor-not-allowed' : '' ?>">
                        <i class="fas fa-chevron-left"></i> First
                    </a>
                    
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?page=<?= $i ?>" class="px-4 py-2 rounded-lg <?= $i == $page ? 'btn-primary' : 'glass-card hover:bg-white/10' ?> transition">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                    
                    <a href="?page=<?= $total_pages ?>" class="px-3 py-2 rounded-lg glass-card hover:bg-white/10 transition <?= $page == $total_pages ? 'opacity-50 cursor-not-allowed' : '' ?>">
                        Last <i class="fas fa-chevron-right"></i>
                    </a>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="py-10 px-6 border-t border-white/10">
    <div class="container mx-auto text-center text-gray-400">
        <p>&copy; 2025 SIPADU - Sistem Pengaduan Sarana Sekolah</p>
    </div>
</footer>

<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script type="module">
    import * as THREE from 'three';
    
    AOS.init({ once: true, duration: 800 });
    
    const MODEL_TYPE = 'torusKnot'; 
    
    const container = document.getElementById('canvas-container');
    const scene = new THREE.Scene();
    scene.background = new THREE.Color(0x0a0a2a);
    
    const camera = new THREE.PerspectiveCamera(75, window.innerWidth / window.innerHeight, 0.1, 1000);
    camera.position.z = 30;
    
    const renderer = new THREE.WebGLRenderer({ antialias: true });
    renderer.setSize(window.innerWidth, window.innerHeight);
    renderer.setPixelRatio(window.devicePixelRatio);
    container.appendChild(renderer.domElement);
    
    // Particle System (tetap)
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
    
    // Pilih model 3D
    let mainModel;
    
    if (MODEL_TYPE === 'torusKnot') {
        const geometry = new THREE.TorusKnotGeometry(3, 0.8, 200, 32, 3, 4);
        const material = new THREE.MeshStandardMaterial({ color: 0x764ba2, roughness: 0.3, metalness: 0.7, emissive: 0x1a0a3a });
        mainModel = new THREE.Mesh(geometry, material);
    } 
    else if (MODEL_TYPE === 'sphere') {
        const geometry = new THREE.SphereGeometry(2.5, 64, 64);
        const material = new THREE.MeshStandardMaterial({ color: 0x667eea, roughness: 0.2, metalness: 0.8, emissive: 0x1a0a3a });
        mainModel = new THREE.Mesh(geometry, material);
    }
    else if (MODEL_TYPE === 'cube') {
        const geometry = new THREE.BoxGeometry(4, 4, 4);
        const material = new THREE.MeshStandardMaterial({ color: 0x764ba2, roughness: 0.3, metalness: 0.5 });
        mainModel = new THREE.Mesh(geometry, material);
    }
    else if (MODEL_TYPE === 'icosahedron') {
        const geometry = new THREE.IcosahedronGeometry(2.5, 0);
        const material = new THREE.MeshStandardMaterial({ color: 0x667eea, roughness: 0.2, metalness: 0.7, emissive: 0x1a0a3a });
        mainModel = new THREE.Mesh(geometry, material);
    }
    else if (MODEL_TYPE === 'torus') {
        const geometry = new THREE.TorusGeometry(3, 0.8, 64, 100);
        const material = new THREE.MeshStandardMaterial({ color: 0x764ba2, roughness: 0.3, metalness: 0.6 });
        mainModel = new THREE.Mesh(geometry, material);
    }
    else {
        // Default: torusKnot
        const geometry = new THREE.TorusKnotGeometry(3, 0.8, 200, 32, 3, 4);
        const material = new THREE.MeshStandardMaterial({ color: 0x764ba2, roughness: 0.3, metalness: 0.7 });
        mainModel = new THREE.Mesh(geometry, material);
    }
    
    scene.add(mainModel);
    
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
</body>
</html>