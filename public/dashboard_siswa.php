<?php
/**
 * dashboard_siswa.php - Dashboard Siswa PREMIUM
 * Dengan PRG Pattern untuk mencegah duplikasi saat refresh
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

Security::requireSiswa();

$db = getDB();
$nis = $_SESSION['user_id'];
$security = new Security($db);

$success = '';
$error = '';

// ==============================================
// PROSES TAMBAH PENGADUAN - DENGAN PRG PATTERN
// ==============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah_pengaduan') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        $security->checkRateLimit($nis);
        
        $id_kategori = (int)$_POST['id_kategori'];
        $lokasi = Security::sanitize($_POST['lokasi']);
        $ket = Security::sanitize($_POST['ket']);
        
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
        
        // Insert ke database
        $stmt = $db->prepare("
            INSERT INTO aspirasi (nis, id_kategori, lokasi, ket, foto, status, created_at) 
            VALUES (?, ?, ?, ?, ?, 'Menunggu', NOW())
        ");
        $stmt->execute([$nis, $id_kategori, $lokasi, $ket, $foto_path]);
        
        $last_id = $db->lastInsertId();
        $security->logActivity('siswa', $nis, 'TAMBAH_ASPIRASI', "ID: $last_id");
        
        // ==============================================
        // PRG PATTERN: Set session success & redirect
        // ==============================================
        $_SESSION['form_success'] = 'Pengaduan berhasil dikirim!';
        $_SESSION['form_success_id'] = $last_id;
        
        // Redirect ke halaman yang sama untuk mencegah duplikasi saat refresh
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();
        
    } catch (Exception $e) {
        $_SESSION['form_error'] = $e->getMessage();
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();
    }
}

// ==============================================
// TAMPILKAN PESAN DARI SESSION (PRG Pattern)
// ==============================================
if (isset($_SESSION['form_success'])) {
    $success = $_SESSION['form_success'];
    unset($_SESSION['form_success']);
    unset($_SESSION['form_success_id']);
}
if (isset($_SESSION['form_error'])) {
    $error = $_SESSION['form_error'];
    unset($_SESSION['form_error']);
}

// Get siswa info
$stmt = $db->prepare("SELECT * FROM siswa WHERE nis = ?");
$stmt->execute([$nis]);
$siswa = $stmt->fetch();

// Get kategori list
$kategori_list = $db->query("SELECT * FROM kategori ORDER BY id_kategori")->fetchAll();

// Ambil data aspirasi user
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
    <title>Dashboard Siswa - SIPADU</title>
    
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
            padding: 12px 16px;
            color: white;
            width: 100%;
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
        }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fadeUp {
            animation: fadeUp 0.5s ease-out forwards;
        }
        /* Toast notification */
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
        .toast-success {
            background: linear-gradient(135deg, #10b981, #059669);
        }
        .toast-error {
            background: linear-gradient(135deg, #ef4444, #dc2626);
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
                        <i class="fas fa-shield-alt text-white"></i>
                    </div>
                    <div>
                        <span class="font-bold text-lg">SIPADU</span>
                        <span class="text-xs text-gray-400 ml-2">Siswa Panel</span>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="text-right hidden md:block">
                        <div class="font-semibold"><?= Security::escape($siswa['nama']) ?></div>
                        <div class="text-xs text-gray-400">NIS: <?= $nis ?> | Kelas: <?= Security::escape($siswa['kelas']) ?></div>
                    </div>
                    <a href="logout.php" class="px-4 py-2 rounded-xl bg-red-500/20 hover:bg-red-500/30 transition flex items-center gap-2">
                        <i class="fas fa-sign-out-alt"></i> <span class="hidden sm:inline">Logout</span>
                    </a>
                </div>
            </div>
        </nav>
        
        <main class="container mx-auto px-4 py-8">
            <!-- Welcome Section -->
            <div class="mb-8 text-center animate-fadeUp">
                <h1 class="text-3xl md:text-4xl font-bold mb-2">
                    Halo, <span class="bg-gradient-to-r from-blue-400 to-purple-400 bg-clip-text text-transparent"><?= Security::escape($siswa['nama']) ?></span>
                </h1>
                <p class="text-gray-400">Sampaikan aspirasi dan pantau status pengaduanmu</p>
            </div>
            
            <!-- Stats Cards -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
                <div class="glass-card p-4 text-center stat-card">
                    <i class="fas fa-clipboard-list text-2xl text-blue-400 mb-2"></i>
                    <div class="text-2xl font-bold"><?= $total_aspirasi ?></div>
                    <div class="text-gray-400 text-sm">Total Pengaduan</div>
                </div>
                <div class="glass-card p-4 text-center stat-card">
                    <i class="fas fa-clock text-2xl text-yellow-400 mb-2"></i>
                    <div class="text-2xl font-bold"><?= $menunggu ?></div>
                    <div class="text-gray-400 text-sm">Menunggu</div>
                </div>
                <div class="glass-card p-4 text-center stat-card">
                    <i class="fas fa-spinner fa-spin text-2xl text-blue-400 mb-2"></i>
                    <div class="text-2xl font-bold"><?= $proses ?></div>
                    <div class="text-gray-400 text-sm">Diproses</div>
                </div>
                <div class="glass-card p-4 text-center stat-card">
                    <i class="fas fa-check-circle text-2xl text-green-400 mb-2"></i>
                    <div class="text-2xl font-bold"><?= $selesai ?></div>
                    <div class="text-gray-400 text-sm">Selesai</div>
                </div>
            </div>
            
            <!-- Tombol Buat Pengaduan -->
            <div class="mb-8">
                <button onclick="openModal('tambahModal')" class="btn-primary px-6 py-3 rounded-xl font-semibold flex items-center gap-2">
                    <i class="fas fa-plus"></i> Buat Pengaduan Baru
                </button>
            </div>
            
            <!-- Riwayat Pengaduan -->
            <div class="glass-card p-6">
                <h2 class="text-xl font-bold mb-4 flex items-center gap-2">
                    <i class="fas fa-history text-blue-400"></i> Riwayat Pengaduan
                </h2>
                
                <?php if (empty($aspirasi_list)): ?>
                    <div class="text-center py-12 text-gray-400">
                        <i class="fas fa-inbox text-5xl mb-3"></i>
                        <p>Belum ada pengaduan. Buat pengaduan pertama Anda!</p>
                    </div>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach ($aspirasi_list as $aspirasi): ?>
                            <div class="glass-card p-4 transition hover:bg-white/5">
                                <div class="flex flex-wrap justify-between items-start gap-3">
                                    <div class="flex-1">
                                        <div class="flex flex-wrap items-center gap-2 mb-2">
                                            <span class="px-2 py-1 rounded-lg text-xs bg-white/10">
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
                                        <p class="text-gray-300 text-sm mt-2"><?= nl2br(Security::escape($aspirasi['ket'])) ?></p>
                                        
                                        <?php if ($aspirasi['foto']): ?>
                                            <button onclick="showImage('<?= $aspirasi['foto'] ?>')" class="text-blue-400 text-sm mt-2 hover:underline">
                                                <i class="fas fa-image"></i> Lihat Bukti Foto
                                            </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($aspirasi['feedback']): ?>
                                            <div class="mt-3 p-3 rounded-xl bg-purple-500/10 border border-purple-500/30">
                                                <div class="text-xs text-purple-400 mb-1">
                                                    <i class="fas fa-reply"></i> Feedback Admin:
                                                </div>
                                                <p class="text-sm"><?= nl2br(Security::escape($aspirasi['feedback'])) ?></p>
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
    
    <!-- Modal Tambah Pengaduan -->
    <div id="tambahModal" class="modal">
        <div class="glass-card w-full max-w-2xl mx-4 p-6 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-xl font-bold flex items-center gap-2">
                    <i class="fas fa-pen-alt text-blue-400"></i> Buat Pengaduan Baru
                </h2>
                <button onclick="closeModal('tambahModal')" class="text-gray-400 hover:text-white text-2xl">&times;</button>
            </div>
            
            <form method="POST" enctype="multipart/form-data" onsubmit="return validateForm()">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="tambah_pengaduan">
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-2 text-sm">Kategori Pengaduan</label>
                    <select name="id_kategori" class="input-field" required>
                        <option value="">Pilih Kategori</option>
                        <?php foreach ($kategori_list as $k): ?>
                            <option value="<?= $k['id_kategori'] ?>"><?= Security::escape($k['ket_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-2 text-sm">Lokasi (Opsional)</label>
                    <input type="text" name="lokasi" class="input-field" placeholder="Contoh: Ruang Kelas XII RPL 1, Lab Komputer, Lapangan">
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-2 text-sm">Deskripsi Pengaduan</label>
                    <textarea name="ket" class="input-field" placeholder="Jelaskan secara detail masalah yang ditemukan..." required></textarea>
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-2 text-sm">Foto Bukti (Opsional, maks 2MB)</label>
                    <input type="file" name="foto" id="foto" accept="image/*" class="input-field">
                    <p class="text-xs text-gray-500 mt-1">Format: JPG, PNG, GIF, WEBP (Maks 2MB)</p>
                </div>
                
                <div class="flex gap-3">
                    <button type="submit" id="submitBtn" class="btn-primary px-6 py-2 rounded-xl font-semibold flex items-center gap-2">
                        <i class="fas fa-paper-plane"></i> Kirim Pengaduan
                    </button>
                    <button type="button" onclick="closeModal('tambahModal')" class="px-6 py-2 rounded-xl bg-gray-600/50 hover:bg-gray-600/70 transition">
                        Batal
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Lihat Gambar -->
    <div id="imageModal" class="modal">
        <div class="relative max-w-3xl mx-4">
            <button onclick="closeModal('imageModal')" class="absolute -top-10 right-0 text-white text-3xl hover:text-gray-300">&times;</button>
            <img id="modalImage" src="" alt="Bukti Foto" class="w-full rounded-2xl">
        </div>
    </div>
    
    <!-- Toast Notifications -->
    <?php if ($success): ?>
    <div id="successToast" class="toast toast-success glass-card px-6 py-3 rounded-xl shadow-lg">
        <div class="flex items-center gap-3">
            <i class="fas fa-check-circle text-green-300"></i>
            <span><?= htmlspecialchars($success) ?></span>
        </div>
    </div>
    <script>
        setTimeout(() => {
            const toast = document.getElementById('successToast');
            if (toast) toast.style.display = 'none';
        }, 4000);
    </script>
    <?php endif; ?>
    
    <?php if ($error): ?>
    <div id="errorToast" class="toast toast-error glass-card px-6 py-3 rounded-xl shadow-lg">
        <div class="flex items-center gap-3">
            <i class="fas fa-exclamation-circle text-red-300"></i>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
    </div>
    <script>
        setTimeout(() => {
            const toast = document.getElementById('errorToast');
            if (toast) toast.style.display = 'none';
        }, 4000);
    </script>
    <?php endif; ?>
    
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
        
        // Particles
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
        
        // Floating shape
        const geometry = new THREE.IcosahedronGeometry(2, 0);
        const material = new THREE.MeshStandardMaterial({ color: 0x764ba2, roughness: 0.3, metalness: 0.7, emissive: 0x1a0a3a });
        const shape = new THREE.Mesh(geometry, material);
        scene.add(shape);
        
        // Lights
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
            shape.rotation.x = time * 0.5;
            shape.rotation.y = time * 0.3;
            particlesMesh.rotation.y = time * 0.05;
            camera.position.z = 30 + Math.sin(time * 0.3) * 0.5;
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
            
            // Cek ukuran file
            if (foto.files.length > 0) {
                const fileSize = foto.files[0].size / 1024 / 1024;
                if (fileSize > 2) {
                    alert('Ukuran file maksimal 2MB');
                    return false;
                }
            }
            
            // Disable button untuk mencegah double submit
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengirim...';
            
            return true;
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