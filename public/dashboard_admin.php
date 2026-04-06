<?php
/**
 * dashboard_admin.php - Dashboard Admin PREMIUM
 * Dengan Chart.js, Filter, Export, dan Manajemen Pengaduan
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

// Proses update status & feedback
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        if ($_POST['action'] === 'update_status') {
            $id_aspirasi = (int)$_POST['id_aspirasi'];
            $status = Security::sanitize($_POST['status']);
            $stmt = $db->prepare("UPDATE aspirasi SET status = ? WHERE id_aspirasi = ?");
            $stmt->execute([$status, $id_aspirasi]);
            $security->logActivity('admin', $_SESSION['user_id'], 'UPDATE_STATUS', "ID: $id_aspirasi -> $status");
            $success = 'Status berhasil diupdate';
        }
        
        if ($_POST['action'] === 'tambah_feedback') {
            $id_aspirasi = (int)$_POST['id_aspirasi'];
            $feedback = Security::sanitize($_POST['feedback']);
            $stmt = $db->prepare("UPDATE aspirasi SET feedback = ? WHERE id_aspirasi = ?");
            $stmt->execute([$feedback, $id_aspirasi]);
            $security->logActivity('admin', $_SESSION['user_id'], 'TAMBAH_FEEDBACK', "ID: $id_aspirasi");
            $success = 'Feedback berhasil dikirim';
        }
        
        if ($_POST['action'] === 'delete_aspirasi') {
            $id_aspirasi = (int)$_POST['id_aspirasi'];
            // Get foto path first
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

// Filter parameters
$filter_kategori = $_GET['kategori'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_tanggal = $_GET['tanggal'] ?? '';
$search = $_GET['search'] ?? '';

// Build query
$sql = "
    SELECT a.*, s.nama as siswa_nama, s.kelas, k.ket_kategori 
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
$aspirasi_list = $stmt->fetchAll();

// Get statistics for charts
$stmt = $db->query("
    SELECT 
        SUM(CASE WHEN status = 'Menunggu' THEN 1 ELSE 0 END) as menunggu,
        SUM(CASE WHEN status = 'Proses' THEN 1 ELSE 0 END) as proses,
        SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END) as selesai,
        COUNT(*) as total
    FROM aspirasi
");
$stats = $stmt->fetch();

// Statistik per kategori
$kategori_stats = $db->query("
    SELECT k.ket_kategori, COUNT(a.id_aspirasi) as total 
    FROM kategori k
    LEFT JOIN aspirasi a ON k.id_kategori = a.id_kategori
    GROUP BY k.id_kategori
")->fetchAll();

// Statistik per bulan (6 bulan terakhir)
$stmt = $db->query("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as bulan,
        COUNT(*) as total
    FROM aspirasi 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY bulan DESC
");
$monthly_stats = $stmt->fetchAll();

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - SIPADU</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script type="importmap">
        {
            "imports": {
                "three": "https://unpkg.com/three@0.128.0/build/three.module.js"
            }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * { font-family: 'Inter', sans-serif; }
        body {
            background: linear-gradient(135deg, #0a0a2a 0%, #1a1a3a 100%);
            min-height: 100vh;
        }
        #canvas-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(12px);
            border-radius: 24px;
            border: 1px solid rgba(255, 255, 255, 0.15);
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
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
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
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            backdrop-filter: blur(5px);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        .modal.active { display: flex; }
        .input-field {
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.1);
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
        .stat-card {
            transition: all 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fadeUp {
            animation: fadeUp 0.5s ease-out forwards;
        }
        .table-wrapper {
            overflow-x: auto;
        }
        table {
            min-width: 800px;
        }
    </style>
</head>
<body class="relative">
    <div id="canvas-container"></div>
    
    <div class="relative z-10">
        <!-- Navigation -->
        <nav class="glass-card mx-4 mt-4 px-6 py-3 sticky top-0 z-50">
            <div class="flex justify-between items-center flex-wrap gap-3">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 bg-gradient-to-r from-blue-500 to-purple-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-crown text-white"></i>
                    </div>
                    <div>
                        <span class="font-bold text-lg">SIPADU Admin</span>
                        <span class="text-xs text-gray-400 ml-2">Panel Administrator</span>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="text-right hidden md:block">
                        <div class="font-semibold"><?= Security::escape($_SESSION['username']) ?></div>
                        <div class="text-xs text-gray-400">Administrator</div>
                    </div>
                    <a href="logout.php" class="px-4 py-2 rounded-xl bg-red-500/20 hover:bg-red-500/30 transition flex items-center gap-2">
                        <i class="fas fa-sign-out-alt"></i> <span class="hidden sm:inline">Logout</span>
                    </a>
                </div>
            </div>
        </nav>
        
        <main class="container mx-auto px-4 py-8">
            <h1 class="text-3xl font-bold mb-8 animate-fadeUp">Dashboard Administrator</h1>
            
            <!-- Stats Cards -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
                <div class="glass-card p-5 text-center stat-card">
                    <i class="fas fa-clipboard-list text-3xl text-blue-400 mb-2"></i>
                    <div class="text-2xl font-bold"><?= $stats['total'] ?></div>
                    <div class="text-gray-400 text-sm">Total Pengaduan</div>
                </div>
                <div class="glass-card p-5 text-center stat-card">
                    <i class="fas fa-clock text-3xl text-yellow-400 mb-2"></i>
                    <div class="text-2xl font-bold"><?= $stats['menunggu'] ?></div>
                    <div class="text-gray-400 text-sm">Menunggu</div>
                </div>
                <div class="glass-card p-5 text-center stat-card">
                    <i class="fas fa-spinner fa-spin text-3xl text-blue-400 mb-2"></i>
                    <div class="text-2xl font-bold"><?= $stats['proses'] ?></div>
                    <div class="text-gray-400 text-sm">Diproses</div>
                </div>
                <div class="glass-card p-5 text-center stat-card">
                    <i class="fas fa-check-circle text-3xl text-green-400 mb-2"></i>
                    <div class="text-2xl font-bold"><?= $stats['selesai'] ?></div>
                    <div class="text-gray-400 text-sm">Selesai</div>
                </div>
            </div>
            
            <!-- Charts Row -->
            <div class="grid md:grid-cols-2 gap-6 mb-8">
                <div class="glass-card p-6">
                    <h3 class="font-semibold mb-4 flex items-center gap-2">
                        <i class="fas fa-chart-pie text-blue-400"></i> Statistik per Kategori
                    </h3>
                    <canvas id="kategoriChart" height="200"></canvas>
                </div>
                <div class="glass-card p-6">
                    <h3 class="font-semibold mb-4 flex items-center gap-2">
                        <i class="fas fa-chart-line text-blue-400"></i> Tren Pengaduan 6 Bulan Terakhir
                    </h3>
                    <canvas id="monthlyChart" height="200"></canvas>
                </div>
            </div>
            
            <!-- Export Buttons -->
            <div class="flex flex-wrap gap-3 mb-6">
                <button onclick="exportToExcel()" class="btn-primary px-5 py-2 rounded-xl flex items-center gap-2">
                    <i class="fas fa-file-excel"></i> Export ke Excel
                </button>
                <button onclick="window.location.href='export_pdf.php'" class="px-5 py-2 rounded-xl bg-red-600/30 hover:bg-red-600/50 flex items-center gap-2">
                    <i class="fas fa-file-pdf"></i> Export ke PDF
                </button>
            </div>
            
            <!-- Alert Messages -->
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
            <div class="glass-card p-5 mb-6">
                <form method="GET" class="grid md:grid-cols-5 gap-3">
                    <input type="text" name="search" placeholder="Cari siswa/lokasi/deskripsi..." value="<?= htmlspecialchars($search) ?>" class="input-field">
                    <select name="kategori" class="input-field">
                        <option value="all">Semua Kategori</option>
                        <?php foreach ($kategori_list as $k): ?>
                            <option value="<?= $k['id_kategori'] ?>" <?= $filter_kategori == $k['id_kategori'] ? 'selected' : '' ?>>
                                <?= Security::escape($k['ket_kategori']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select name="status" class="input-field">
                        <option value="all">Semua Status</option>
                        <option value="Menunggu" <?= $filter_status === 'Menunggu' ? 'selected' : '' ?>>Menunggu</option>
                        <option value="Proses" <?= $filter_status === 'Proses' ? 'selected' : '' ?>>Diproses</option>
                        <option value="Selesai" <?= $filter_status === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                    </select>
                    <input type="date" name="tanggal" value="<?= htmlspecialchars($filter_tanggal) ?>" class="input-field">
                    <button type="submit" class="btn-primary px-4 py-2 rounded-xl flex items-center justify-center gap-2">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                </form>
            </div>
            
            <!-- Tabel Aspirasi -->
            <div class="glass-card p-5 table-wrapper">
                <table class="w-full text-sm">
                    <thead class="border-b border-white/10">
                        <tr class="text-left">
                            <th class="pb-3">ID</th>
                            <th class="pb-3">NIS</th>
                            <th class="pb-3">Siswa</th>
                            <th class="pb-3">Kelas</th>
                            <th class="pb-3">Kategori</th>
                            <th class="pb-3">Lokasi</th>
                            <th class="pb-3">Deskripsi</th>
                            <th class="pb-3">Status</th>
                            <th class="pb-3">Tanggal</th>
                            <th class="pb-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($aspirasi_list)): ?>
                            <tr>
                                <td colspan="10" class="text-center py-8 text-gray-400">
                                    <i class="fas fa-inbox text-3xl mb-2 block"></i>
                                    Tidak ada data pengaduan
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($aspirasi_list as $a): ?>
                                <tr class="border-b border-white/5 hover:bg-white/5">
                                    <td class="py-3">#<?= $a['id_aspirasi'] ?></td>
                                    <td class="py-3"><?= $a['nis'] ?></td>
                                    <td class="py-3"><?= Security::escape($a['siswa_nama']) ?></td>
                                    <td class="py-3"><?= Security::escape($a['kelas']) ?></td>
                                    <td class="py-3"><?= Security::escape($a['ket_kategori']) ?></td>
                                    <td class="py-3"><?= Security::escape($a['lokasi'] ?: '-') ?></td>
                                    <td class="py-3 max-w-xs truncate" title="<?= Security::escape($a['ket']) ?>">
                                        <?= substr(Security::escape($a['ket']), 0, 50) ?>...
                                    </td>
                                    <td class="py-3">
                                        <form method="POST" class="inline-block">
                                            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="id_aspirasi" value="<?= $a['id_aspirasi'] ?>">
                                            <select name="status" onchange="this.form.submit()" class="status-badge status-<?= $a['status'] ?> border-0 text-xs cursor-pointer">
                                                <option value="Menunggu" <?= $a['status'] === 'Menunggu' ? 'selected' : '' ?>>Menunggu</option>
                                                <option value="Proses" <?= $a['status'] === 'Proses' ? 'selected' : '' ?>>Proses</option>
                                                <option value="Selesai" <?= $a['status'] === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                                            </select>
                                        </form>
                                    </td>
                                    <td class="py-3 text-xs"><?= date('d/m/Y', strtotime($a['created_at'])) ?></td>
                                    <td class="py-3">
                                        <button onclick="detailAspirasi(<?= $a['id_aspirasi'] ?>)" class="text-blue-400 mr-2 hover:text-blue-300">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <form method="POST" class="inline-block" onsubmit="return confirm('Yakin ingin menghapus pengaduan ini?')">
                                            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                            <input type="hidden" name="action" value="delete_aspirasi">
                                            <input type="hidden" name="id_aspirasi" value="<?= $a['id_aspirasi'] ?>">
                                            <button type="submit" class="text-red-400 hover:text-red-300">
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
    
    <!-- Modal Detail Aspirasi -->
    <div id="detailModal" class="modal">
        <div class="glass-card w-full max-w-3xl mx-4 p-6 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-xl font-bold flex items-center gap-2">
                    <i class="fas fa-file-alt text-blue-400"></i> Detail Pengaduan
                </h2>
                <button onclick="closeModal('detailModal')" class="text-gray-400 hover:text-white text-2xl">&times;</button>
            </div>
            <div id="detailContent">
                <div class="text-center py-8">
                    <i class="fas fa-spinner fa-spin text-2xl"></i>
                    <p class="mt-2">Memuat data...</p>
                </div>
            </div>
        </div>
    </div>
    
    <script type="module">
        import * as THREE from 'three';
        
        const container = document.getElementById('canvas-container');
        const scene = new THREE.Scene();
        scene.background = new THREE.Color(0x0a0a2a);
        
        const camera = new THREE.PerspectiveCamera(75, window.innerWidth / window.innerHeight, 0.1, 1000);
        camera.position.z = 30;
        
        const renderer = new THREE.WebGLRenderer({ antialias: true });
        renderer.setSize(window.innerWidth, window.innerHeight);
        renderer.setPixelRatio(window.devicePixelRatio);
        container.appendChild(renderer.domElement);
        
        const particlesGeometry = new THREE.BufferGeometry();
        const particlesCount = 1500;
        const posArray = new Float32Array(particlesCount * 3);
        for (let i = 0; i < particlesCount * 3; i += 3) {
            posArray[i] = (Math.random() - 0.5) * 200;
            posArray[i+1] = (Math.random() - 0.5) * 100;
            posArray[i+2] = (Math.random() - 0.5) * 100 - 50;
        }
        particlesGeometry.setAttribute('position', new THREE.BufferAttribute(posArray, 3));
        const particlesMaterial = new THREE.PointsMaterial({ size: 0.15, color: 0x667eea, transparent: true, opacity: 0.5, blending: THREE.AdditiveBlending });
        const particlesMesh = new THREE.Points(particlesGeometry, particlesMaterial);
        scene.add(particlesMesh);
        
        const ambientLight = new THREE.AmbientLight(0x404060);
        scene.add(ambientLight);
        const pointLight = new THREE.PointLight(0xffffff, 1);
        pointLight.position.set(10, 10, 10);
        scene.add(pointLight);
        const pointLight2 = new THREE.PointLight(0x667eea, 0.5);
        pointLight2.position.set(-5, 5, 10);
        scene.add(pointLight2);
        
        let time = 0;
        function animate() {
            requestAnimationFrame(animate);
            time += 0.005;
            particlesMesh.rotation.y = time * 0.05;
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
        // Charts
        const kategoriLabels = <?= json_encode(array_column($kategori_stats, 'ket_kategori')) ?>;
        const kategoriData = <?= json_encode(array_column($kategori_stats, 'total')) ?>;
        
        new Chart(document.getElementById('kategoriChart'), {
            type: 'doughnut',
            data: {
                labels: kategoriLabels,
                datasets: [{
                    data: kategoriData,
                    backgroundColor: ['#667eea', '#f59e0b', '#10b981', '#ef4444', '#8b5cf6', '#ec4899'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: { labels: { color: 'white', font: { size: 11 } } }
                }
            }
        });
        
        const monthlyLabels = <?= json_encode(array_column($monthly_stats, 'bulan')) ?>;
        const monthlyData = <?= json_encode(array_column($monthly_stats, 'total')) ?>;
        
        new Chart(document.getElementById('monthlyChart'), {
            type: 'line',
            data: {
                labels: monthlyLabels.reverse(),
                datasets: [{
                    label: 'Jumlah Pengaduan',
                    data: monthlyData.reverse(),
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#764ba2',
                    pointBorderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: { labels: { color: 'white' } }
                },
                scales: {
                    y: { ticks: { color: 'white', stepSize: 1 }, grid: { color: 'rgba(255,255,255,0.1)' } },
                    x: { ticks: { color: 'white' }, grid: { color: 'rgba(255,255,255,0.1)' } }
                }
            }
        });
        
        function openModal(id) {
            document.getElementById(id).classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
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
                    
                    document.getElementById('detailContent').innerHTML = `
                        <div class="space-y-4">
                            <div class="grid md:grid-cols-2 gap-4">
                                <div>
                                    <label class="text-gray-400 text-sm">ID Laporan</label>
                                    <div class="font-semibold">#${data.aspirasi.id_pelaporan}</div>
                                </div>
                                <div>
                                    <label class="text-gray-400 text-sm">Status</label>
                                    <div><span class="status-badge ${statusClass}">${statusIcon} ${data.aspirasi.status}</span></div>
                                </div>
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
                            ${data.aspirasi.foto ? `
                            <div>
                                <label class="text-gray-400 text-sm">Foto Bukti</label>
                                <div class="mt-1">
                                    <img src="../${data.aspirasi.foto}" class="max-w-full rounded-xl max-h-64 object-cover cursor-pointer" onclick="window.open('../${data.aspirasi.foto}', '_blank')">
                                </div>
                            </div>
                            ` : ''}
                            <div>
                                <label class="text-gray-400 text-sm">Feedback Admin</label>
                                <div class="bg-purple-500/10 p-3 rounded-xl mt-1">
                                    ${data.aspirasi.feedback ? data.aspirasi.feedback.replace(/\n/g, '<br>') : '<span class="text-gray-500">Belum ada feedback</span>'}
                                </div>
                            </div>
                            
                            <form method="POST" class="mt-4">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="action" value="tambah_feedback">
                                <input type="hidden" name="id_aspirasi" value="${id}">
                                <label class="block text-gray-400 text-sm mb-2">Tambah/Edit Feedback</label>
                                <textarea name="feedback" class="input-field mb-2" placeholder="Tulis feedback untuk siswa..." rows="3">${data.aspirasi.feedback || ''}</textarea>
                                <button type="submit" class="btn-primary px-4 py-2 rounded-xl">Kirim Feedback</button>
                            </form>
                        </div>
                    `;
                } else {
                    document.getElementById('detailContent').innerHTML = `
                        <div class="text-center py-8 text-red-400">
                            <i class="fas fa-exclamation-triangle text-4xl mb-2"></i>
                            <p>Gagal memuat detail pengaduan</p>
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
        
        function exportToExcel() {
            window.location.href = 'export_excel.php' + window.location.search;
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