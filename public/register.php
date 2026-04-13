<?php
/**
 * register.php - Halaman Registrasi Siswa
 * Versi Final - Dengan perbaikan upload file
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

if (Security::isLoggedIn()) {
    header('Location: index.php');
    exit();
}

$error = '';
$success = '';

// Ambil data kelas dari database
$db = getDB();
$stmt_kelas_x = $db->query("SELECT id_kelas, nama_kelas, jurusan FROM kelas WHERE tingkat = 'X' ORDER BY nama_kelas ASC");
$kelas_x = $stmt_kelas_x->fetchAll();

$stmt_kelas_xi = $db->query("SELECT id_kelas, nama_kelas, jurusan FROM kelas WHERE tingkat = 'XI' ORDER BY nama_kelas ASC");
$kelas_xi = $stmt_kelas_xi->fetchAll();

$stmt_kelas_xii = $db->query("SELECT id_kelas, nama_kelas, jurusan FROM kelas WHERE tingkat = 'XII' ORDER BY nama_kelas ASC");
$kelas_xii = $stmt_kelas_xii->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        $nis = Security::sanitize($_POST['nis']);
        $nama = Security::sanitize($_POST['nama']);
        $kelas = Security::sanitize($_POST['kelas']);
        $email = Security::sanitize($_POST['email']);
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];
        
        // ==============================================
        // VALIDASI INPUT
        // ==============================================
        if (empty($nis) || empty($nama) || empty($kelas) || empty($password)) {
            throw new Exception('Semua field wajib diisi');
        }
        
        // Validasi NIS (harus 10 digit angka)
        if (!preg_match('/^[0-9]{10}$/', $nis)) {
            throw new Exception('NIS harus 10 digit angka (contoh: 1234567890)');
        }
        
        // Validasi email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Format email tidak valid');
        }
        
        // Validasi password
        if (strlen($password) < 6) {
            throw new Exception('Password minimal 6 karakter');
        }
        if (!preg_match('/[A-Z]/', $password)) {
            throw new Exception('Password harus mengandung minimal 1 huruf besar');
        }
        if (!preg_match('/[0-9]/', $password)) {
            throw new Exception('Password harus mengandung minimal 1 angka');
        }
        
        if ($password !== $confirm_password) {
            throw new Exception('Konfirmasi password tidak cocok');
        }
        
        // Validasi kelas
        $stmt = $db->prepare("SELECT id_kelas FROM kelas WHERE nama_kelas = ?");
        $stmt->execute([$kelas]);
        if (!$stmt->fetch()) {
            throw new Exception('Kelas tidak valid');
        }
        
        // ==============================================
        // UPLOAD FOTO PROFIL
        // ==============================================
        $foto_profil = null;
        
        // Cek apakah ada file yang diupload
        if (!isset($_FILES['foto_profil']) || $_FILES['foto_profil']['error'] === UPLOAD_ERR_NO_FILE) {
            throw new Exception('Foto profil wajib diupload untuk verifikasi');
        }
        
        // Cek error upload
        if ($_FILES['foto_profil']['error'] !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                1 => 'File terlalu besar (max ' . ini_get('upload_max_filesize') . ')',
                2 => 'File terlalu besar',
                3 => 'File hanya terupload sebagian',
                4 => 'Tidak ada file yang diupload',
                6 => 'Folder temporary tidak ditemukan',
                7 => 'Gagal menulis file',
                8 => 'Upload diblokir ekstensi PHP'
            ];
            $errorCode = $_FILES['foto_profil']['error'];
            $errorMsg = $uploadErrors[$errorCode] ?? 'Unknown error (code: ' . $errorCode . ')';
            throw new Exception('Upload gagal: ' . $errorMsg);
        }
        
        // Cek tipe file
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo($_FILES['foto_profil']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) {
            throw new Exception('Format foto harus JPG, PNG, GIF, atau WEBP');
        }
        
        // Cek ukuran file
        $maxSize = 2 * 1024 * 1024; // 2MB
        if ($_FILES['foto_profil']['size'] > $maxSize) {
            $sizeKB = round($_FILES['foto_profil']['size'] / 1024);
            throw new Exception('Ukuran foto maksimal 2MB (ukuran file: ' . $sizeKB . ' KB)');
        }
        
        // Buat folder jika belum ada
        $upload_dir = __DIR__ . '/../uploads/foto_profil/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        // Generate nama file unik
        $foto_profil = 'uploads/foto_profil/' . time() . '_' . $nis . '.' . $ext;
        $target_path = __DIR__ . '/../' . $foto_profil;
        
        // Upload file
        if (!move_uploaded_file($_FILES['foto_profil']['tmp_name'], $target_path)) {
            throw new Exception('Gagal menyimpan file. Cek folder permissions: ' . $upload_dir);
        }
        
        // ==============================================
        // CEK DUPLIKAT NIS ATAU EMAIL
        // ==============================================
        $stmt = $db->prepare("SELECT nis FROM siswa WHERE nis = ? OR email = ?");
        $stmt->execute([$nis, $email]);
        if ($stmt->fetch()) {
            // Hapus file yang sudah diupload
            if (file_exists($target_path)) {
                unlink($target_path);
            }
            throw new Exception('NIS atau email sudah terdaftar');
        }
        
        // ==============================================
        // INSERT KE DATABASE
        // ==============================================
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("
            INSERT INTO siswa (nis, nama, kelas, email, password, foto_profil, status_verifikasi, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, 'menunggu', NOW())
        ");
        $stmt->execute([$nis, $nama, $kelas, $email, $hashedPassword, $foto_profil]);
        
        $security = new Security($db);
        $security->logActivity('siswa', $nis, 'REGISTRASI_BERHASIL', 'Menunggu verifikasi admin');
        
        $success = 'Registrasi berhasil! Akun Anda akan diverifikasi oleh admin. Silakan tunggu notifikasi.';
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun - Waduh!</title>
    <script src="https://cdn.tailwindcss.com"></script>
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
    <style>
        * { font-family: 'Inter', sans-serif; }
        body {
            background: linear-gradient(135deg, #0a0a2a 0%, #1a1a3a 100%);
            min-height: 100vh;
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(12px);
            border-radius: 28px;
            border: 1px solid rgba(255, 255, 255, 0.15);
        }
        .input-field {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.3s ease;
        }
        .input-field:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.2);
        }
        .btn-gradient {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            transition: all 0.3s ease;
        }
        .btn-gradient:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(102, 126, 234, 0.4);
        }
        .custom-logo {
            width: 55px;
            height: 55px;
            object-fit: contain;
            border-radius: 15px;
        }
        .preview-img {
            width: 140px;
            height: 140px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #667eea;
        }
        select.input-field option {
            background: #1a1a3a;
        }
        #canvas-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
        }
    </style>
</head>
<body class="flex items-center justify-center p-4 relative">
    <div id="canvas-container"></div>
    
    <div class="relative z-10 w-full max-w-4xl">
        <!-- Header -->
        <div class="text-center mb-6">
            <img src="assets/logo.png" alt="Logo" class="custom-logo mx-auto mb-3" onerror="this.src='https://placehold.co/55x55/667eea/white?text=W'">
            <h1 class="text-3xl font-bold text-white">Daftar Akun Siswa</h1>
            <p class="text-gray-400 text-sm">Bergabung untuk melaporkan pengaduan</p>
        </div>
        
        <!-- Alert -->
        <?php if ($error): ?>
            <div class="mb-4 p-3 rounded-xl bg-red-500/20 border border-red-500/50 text-red-300 text-sm text-center">
                <i class="fas fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="mb-4 p-3 rounded-xl bg-green-500/20 border border-green-500/50 text-green-300 text-sm text-center">
                <i class="fas fa-check-circle mr-2"></i> <?= htmlspecialchars($success) ?>
                <br><a href="login.php" class="underline mt-1 inline-block">Klik di sini untuk login</a>
            </div>
        <?php endif; ?>
        
        <!-- Form Card -->
        <div class="glass-card p-6 md:p-8">
            <form method="POST" enctype="multipart/form-data" id="registerForm">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                
                <div class="flex flex-col lg:flex-row gap-8">
                    
                    <!-- LEFT COLUMN: Form Fields -->
                    <div class="flex-1">
                        <!-- NIS -->
                        <div class="mb-4">
                            <label class="block text-gray-300 mb-1 text-sm">NIS (10 digit) <span class="text-red-400">*</span></label>
                            <input type="text" name="nis" id="nis" required 
                                   class="input-field w-full px-4 py-3 rounded-xl text-white" 
                                   placeholder="1234567890"
                                   maxlength="10"
                                   pattern="[0-9]{10}"
                                   oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,10)">
                            <p class="text-gray-500 text-xs mt-1">Contoh: 1234567890 (10 digit angka)</p>
                        </div>
                        
                        <!-- Nama Lengkap -->
                        <div class="mb-4">
                            <label class="block text-gray-300 mb-1 text-sm">Nama Lengkap <span class="text-red-400">*</span></label>
                            <input type="text" name="nama" required 
                                   class="input-field w-full px-4 py-3 rounded-xl text-white" 
                                   placeholder="Nama sesuai ijazah">
                        </div>
                        
                        <!-- Kelas -->
                        <div class="mb-4">
                            <label class="block text-gray-300 mb-1 text-sm">Kelas <span class="text-red-400">*</span></label>
                            <select name="kelas" required class="input-field w-full px-4 py-3 rounded-xl text-white">
                                <option value="">Pilih Kelas</option>
                                <optgroup label="📚 Kelas X (Sepuluh)">
                                    <?php foreach ($kelas_x as $k): ?>
                                        <option value="<?= htmlspecialchars($k['nama_kelas']) ?>"><?= htmlspecialchars($k['nama_kelas']) ?> (<?= htmlspecialchars($k['jurusan'] ?: 'Umum') ?>)</option>
                                    <?php endforeach; ?>
                                </optgroup>
                                <optgroup label="📖 Kelas XI (Sebelas)">
                                    <?php foreach ($kelas_xi as $k): ?>
                                        <option value="<?= htmlspecialchars($k['nama_kelas']) ?>"><?= htmlspecialchars($k['nama_kelas']) ?> (<?= htmlspecialchars($k['jurusan'] ?: 'Umum') ?>)</option>
                                    <?php endforeach; ?>
                                </optgroup>
                                <optgroup label="🎓 Kelas XII (Dua Belas)">
                                    <?php foreach ($kelas_xii as $k): ?>
                                        <option value="<?= htmlspecialchars($k['nama_kelas']) ?>"><?= htmlspecialchars($k['nama_kelas']) ?> (<?= htmlspecialchars($k['jurusan'] ?: 'Umum') ?>)</option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>
                        
                        <!-- Email -->
                        <div class="mb-4">
                            <label class="block text-gray-300 mb-1 text-sm">Email <span class="text-red-400">*</span></label>
                            <input type="email" name="email" required 
                                   class="input-field w-full px-4 py-3 rounded-xl text-white" 
                                   placeholder="email@contoh.com">
                        </div>
                        
                        <!-- Password -->
                        <div class="mb-4">
                            <label class="block text-gray-300 mb-1 text-sm">Password <span class="text-red-400">*</span></label>
                            <input type="password" name="password" id="password" required 
                                   class="input-field w-full px-4 py-3 rounded-xl text-white" 
                                   placeholder="Minimal 6 karakter, 1 huruf besar, 1 angka">
                            <div id="passwordHint" class="text-xs mt-1"></div>
                        </div>
                        
                        <!-- Konfirmasi Password -->
                        <div class="mb-4">
                            <label class="block text-gray-300 mb-1 text-sm">Konfirmasi Password <span class="text-red-400">*</span></label>
                            <input type="password" name="confirm_password" id="confirm_password" required 
                                   class="input-field w-full px-4 py-3 rounded-xl text-white" 
                                   placeholder="Ulangi password">
                            <div id="matchHint" class="text-xs mt-1"></div>
                        </div>
                    </div>
                    
                    <!-- RIGHT COLUMN: Photo Upload -->
                    <div class="lg:w-80">
                        <div class="glass-card p-6 text-center">
                            <label class="block text-gray-300 mb-2 text-sm">Foto Profil (Verifikasi) <span class="text-red-400">*</span></label>
                            <img id="previewImg" src="assets/default-avatar.png" class="preview-img mx-auto mb-3" onerror="this.src='https://placehold.co/140x140/667eea/white?text=📷'">
                            <input type="file" name="foto_profil" id="foto_profil" accept="image/*" required 
                                   class="input-field w-full px-4 py-2 rounded-xl text-white" 
                                   onchange="previewImage(event)">
                            <p class="text-gray-500 text-xs mt-2">Format: JPG, PNG, GIF, WEBP (Maks 2MB)</p>
                            <div id="fotoStatus" class="text-xs mt-1"></div>
                        </div>
                        
                        <div class="glass-card p-4 mt-4 text-center">
                            <i class="fas fa-shield-alt text-3xl text-blue-400 mb-2"></i>
                            <h3 class="text-white font-semibold text-sm">Verifikasi Identitas</h3>
                            <p class="text-gray-400 text-xs mt-1">Foto profil akan diverifikasi oleh admin sebelum akun Anda aktif.</p>
                        </div>
                    </div>
                </div>
                
                <button type="submit" id="submitBtn" class="btn-gradient w-full py-3 rounded-xl font-semibold text-white text-lg mt-6">
                    <i class="fas fa-user-check mr-2"></i> Daftar & Verifikasi
                </button>
            </form>
            
            <div class="mt-5 text-center text-gray-400 text-sm">
                Sudah punya akun? <a href="login.php" class="text-blue-400 hover:text-blue-300">Login di sini</a>
            </div>
        </div>
    </div>
    
    <script>
        // Preview foto setelah upload
        function previewImage(event) {
            const file = event.target.files[0];
            const preview = document.getElementById('previewImg');
            const fotoStatus = document.getElementById('fotoStatus');
            
            if (file) {
                const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                if (!allowedTypes.includes(file.type)) {
                    alert('Format foto harus JPG, PNG, GIF, atau WEBP');
                    event.target.value = '';
                    fotoStatus.innerHTML = '❌ Format tidak didukung';
                    fotoStatus.className = 'text-xs text-red-400 mt-1';
                    return;
                }
                if (file.size > 2 * 1024 * 1024) {
                    alert('Ukuran foto maksimal 2MB');
                    event.target.value = '';
                    fotoStatus.innerHTML = '❌ Ukuran terlalu besar (max 2MB)';
                    fotoStatus.className = 'text-xs text-red-400 mt-1';
                    return;
                }
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    fotoStatus.innerHTML = '✅ Foto siap diupload';
                    fotoStatus.className = 'text-xs text-green-400 mt-1';
                }
                reader.readAsDataURL(file);
            } else {
                preview.src = 'assets/default-avatar.png';
                fotoStatus.innerHTML = '';
            }
        }
        
        // Password strength checker
        const passwordInput = document.getElementById('password');
        const confirmInput = document.getElementById('confirm_password');
        const passwordHint = document.getElementById('passwordHint');
        const matchHint = document.getElementById('matchHint');
        
        function checkPassword() {
            const password = passwordInput.value;
            if (password.length === 0) {
                passwordHint.innerHTML = '';
                return;
            }
            if (password.length < 6) {
                passwordHint.innerHTML = '❌ Password minimal 6 karakter';
                passwordHint.className = 'text-xs text-yellow-400 mt-1';
            } else if (!/[A-Z]/.test(password)) {
                passwordHint.innerHTML = '❌ Password harus mengandung huruf besar';
                passwordHint.className = 'text-xs text-yellow-400 mt-1';
            } else if (!/[0-9]/.test(password)) {
                passwordHint.innerHTML = '❌ Password harus mengandung angka';
                passwordHint.className = 'text-xs text-yellow-400 mt-1';
            } else {
                passwordHint.innerHTML = '✅ Password kuat';
                passwordHint.className = 'text-xs text-green-400 mt-1';
            }
            checkMatch();
        }
        
        function checkMatch() {
            const password = passwordInput.value;
            const confirm = confirmInput.value;
            if (confirm.length === 0) {
                matchHint.innerHTML = '';
                return;
            }
            if (password === confirm) {
                matchHint.innerHTML = '✅ Password cocok';
                matchHint.className = 'text-xs text-green-400 mt-1';
            } else {
                matchHint.innerHTML = '❌ Password tidak cocok';
                matchHint.className = 'text-xs text-red-400 mt-1';
            }
        }
        
        passwordInput.addEventListener('input', checkPassword);
        confirmInput.addEventListener('input', checkMatch);
        
        // Form validation before submit
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const nis = document.getElementById('nis').value;
            const foto = document.getElementById('foto_profil').files[0];
            const password = passwordInput.value;
            const confirm = confirmInput.value;
            
            // Validasi NIS
            if (!/^[0-9]{10}$/.test(nis)) {
                alert('NIS harus 10 digit angka!');
                e.preventDefault();
                return false;
            }
            
            // Validasi password
            if (password.length < 6 || !/[A-Z]/.test(password) || !/[0-9]/.test(password)) {
                alert('Password harus memenuhi semua persyaratan!');
                e.preventDefault();
                return false;
            }
            
            // Validasi konfirmasi password
            if (password !== confirm) {
                alert('Konfirmasi password tidak cocok!');
                e.preventDefault();
                return false;
            }
            
            // Validasi foto
            if (!foto) {
                alert('Foto profil wajib diupload untuk verifikasi!');
                e.preventDefault();
                return false;
            }
            
            // Disable button to prevent double submit
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Memproses...';
        });
        
        // Limit NIS to 10 digits
        document.getElementById('nis').addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '').slice(0,10);
        });
    </script>
    
    <script type="module">
        import * as THREE from 'three';
        import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
        
        const USE_GLB_MODEL = true;
        const GLB_MODEL_PATH = 'models/logoSMK7syarel.glb';
        
        const container = document.getElementById('canvas-container');
        const scene = new THREE.Scene();
        scene.background = new THREE.Color(0x0a0a2a);
        
        const camera = new THREE.PerspectiveCamera(75, window.innerWidth / window.innerHeight, 0.1, 1000);
        camera.position.z = 30;
        
        const renderer = new THREE.WebGLRenderer({ antialias: true });
        renderer.setSize(window.innerWidth, window.innerHeight);
        renderer.setPixelRatio(window.devicePixelRatio);
        container.appendChild(renderer.domElement);
        
        // Particle System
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
        
        // Main 3D Model
        let mainModel = null;
        
        if (USE_GLB_MODEL) {
            const loader = new GLTFLoader();
            loader.load(GLB_MODEL_PATH, (gltf) => {
                mainModel = gltf.scene;
                mainModel.scale.set(12, 12, 12);
                mainModel.position.set(0, 0, 0);
                scene.add(mainModel);
            }, undefined, (error) => { 
                console.error('Error loading GLB:', error); 
                createDefaultModel(); 
            });
        } else {
            createDefaultModel();
        }
        
        function createDefaultModel() {
            const geometry = new THREE.IcosahedronGeometry(2.5, 0);
            const material = new THREE.MeshStandardMaterial({ color: 0x764ba2, roughness: 0.3, metalness: 0.7, emissive: 0x1a0a3a });
            mainModel = new THREE.Mesh(geometry, material);
            mainModel.scale.set(1.2, 1.2, 1.2);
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
        
        let time = 0;
        function animate() {
            requestAnimationFrame(animate);
            time += 0.005;
            if (mainModel) { 
                mainModel.rotation.x = time * 0.5; 
                mainModel.rotation.y = time * 0.3; 
            }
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
</body>
</html>