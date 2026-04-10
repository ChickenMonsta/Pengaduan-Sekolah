<?php
/**
 * register.php - Halaman Registrasi Siswa PREMIUM
 * Tampilan modern dengan efek glassmorphism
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
        
        if (empty($nis) || empty($nama) || empty($kelas) || empty($password)) {
            throw new Exception('Semua field wajib diisi');
        }
        
        if (!Security::validateNIS($nis)) {
            throw new Exception('NIS harus 10 digit angka');
        }
        
        if (!Security::validateEmail($email)) {
            throw new Exception('Format email tidak valid');
        }
        
        $passwordCheck = Security::validatePasswordStrength($password);
        if (!$passwordCheck['valid']) {
            throw new Exception($passwordCheck['message']);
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
        
        // Upload foto profil
        $foto_profil = null;
        
        if (!isset($_FILES['foto_profil']) || $_FILES['foto_profil']['error'] === UPLOAD_ERR_NO_FILE) {
            throw new Exception('Foto profil wajib diupload untuk verifikasi');
        }
        
        if ($_FILES['foto_profil']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Upload gagal: ' . $_FILES['foto_profil']['error']);
        }
        
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo($_FILES['foto_profil']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) {
            throw new Exception('Format foto harus JPG, PNG, GIF, atau WEBP');
        }
        
        if ($_FILES['foto_profil']['size'] > 2 * 1024 * 1024) {
            throw new Exception('Ukuran foto maksimal 2MB');
        }
        
        $upload_dir = __DIR__ . '/../uploads/foto_profil/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $foto_profil = 'uploads/foto_profil/' . time() . '_' . $nis . '.' . $ext;
        $target_path = __DIR__ . '/../' . $foto_profil;
        
        if (!move_uploaded_file($_FILES['foto_profil']['tmp_name'], $target_path)) {
            throw new Exception('Gagal menyimpan file. Cek folder permissions.');
        }
        
        // Cek existing
        $stmt = $db->prepare("SELECT nis FROM siswa WHERE nis = ? OR email = ?");
        $stmt->execute([$nis, $email]);
        if ($stmt->fetch()) {
            if (file_exists($target_path)) unlink($target_path);
            throw new Exception('NIS atau email sudah terdaftar');
        }
        
        // Insert
        $hashedPassword = Security::hashPassword($password);
        $stmt = $db->prepare("
            INSERT INTO siswa (nis, nama, kelas, email, password, foto_profil, status_verifikasi, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, 'menunggu', NOW())
        ");
        $stmt->execute([$nis, $nama, $kelas, $email, $hashedPassword, $foto_profil]);
        
        $security = new Security($db);
        $security->logActivity('siswa', $nis, 'REGISTRASI_BERHASIL', 'Menunggu verifikasi admin');
        
        $success = 'Registrasi berhasil! Akun Anda akan diverifikasi oleh admin.';
        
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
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
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    
    <style>
        * { font-family: 'Inter', sans-serif; }
        body {
            background: linear-gradient(135deg, #0a0a2a 0%, #1a1a3a 100%);
            min-height: 100vh;
            overflow-x: hidden;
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
        .preview-container {
            position: relative;
            width: 160px;
            height: 160px;
            margin: 0 auto;
        }
        .preview-img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #667eea;
            box-shadow: 0 10px 25px -5px rgba(0,0,0,0.3);
            transition: all 0.3s;
        }
        .preview-overlay {
            position: absolute;
            bottom: 5px;
            right: 5px;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: #10b981;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 18px;
            border: 2px solid white;
        }
        .dropdown-group {
            background: rgba(255,255,255,0.08);
            border-radius: 12px;
            margin-bottom: 6px;
        }
        .dropdown-group-title {
            padding: 10px 12px;
            font-weight: 600;
            font-size: 12px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            color: #a8b4ff;
        }
        .dropdown-group-option {
            padding: 8px 12px 8px 28px;
            cursor: pointer;
            transition: background 0.2s;
            font-size: 13px;
            color: #e5e7eb;
        }
        .dropdown-group-option:hover {
            background: rgba(102,126,234,0.2);
        }
        .dropdown-group-option.selected {
            background: rgba(102,126,234,0.3);
            color: #a8b4ff;
        }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fadeUp {
            animation: fadeUp 0.5s ease-out forwards;
        }
        @media (max-width: 768px) {
            .preview-container { width: 120px; height: 120px; }
            .glass-card { padding: 20px; }
        }
    </style>
</head>
<body>
    <div id="canvas-container"></div>
    
    <div class="relative z-10 min-h-screen flex items-center justify-center p-4">
        <div class="w-full max-w-6xl animate-fadeUp">
            
            <!-- Header -->
            <div class="text-center mb-6">
                <div class="inline-flex items-center justify-center w-20 h-20 rounded-2xl bg-gradient-to-br from-blue-500 to-purple-600 mb-3 shadow-lg">
                    <i class="fas fa-user-plus text-3xl text-white"></i>
                </div>
                <h1 class="text-3xl md:text-4xl font-bold text-white">Buat Akun Baru</h1>
                <p class="text-gray-400 text-sm mt-1">Bergabung dan laporkan masalah sarana sekolah</p>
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
            
            <!-- Main Card -->
            <div class="glass-card p-6 md:p-8">
                <div class="flex flex-col lg:flex-row gap-8">
                    
                    <!-- LEFT: Form -->
                    <div class="flex-1">
                        <form method="POST" enctype="multipart/form-data" id="registerForm">
                            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                            
                            <!-- NIS -->
                            <div class="mb-4">
                                <label class="block text-gray-300 mb-1 text-sm font-medium">
                                    <i class="fas fa-id-card mr-2 text-blue-400"></i>NIS <span class="text-red-400">*</span>
                                </label>
                                <input type="number" name="nis" id="nis" required 
                                       class="input-field w-full px-4 py-3 rounded-xl text-white" 
                                       placeholder="Masukkan 10 digit NIS">
                            </div>
                            
                            <!-- Nama -->
                            <div class="mb-4">
                                <label class="block text-gray-300 mb-1 text-sm font-medium">
                                    <i class="fas fa-user mr-2 text-blue-400"></i>Nama Lengkap <span class="text-red-400">*</span>
                                </label>
                                <input type="text" name="nama" required 
                                       class="input-field w-full px-4 py-3 rounded-xl text-white" 
                                       placeholder="Nama sesuai ijazah">
                            </div>
                            
                            <!-- Kelas -->
                            <div class="mb-4">
                                <label class="block text-gray-300 mb-1 text-sm font-medium">
                                    <i class="fas fa-building mr-2 text-blue-400"></i>Kelas <span class="text-red-400">*</span>
                                </label>
                                <div class="relative" id="kelasDropdown">
                                    <div class="input-field w-full px-4 py-3 rounded-xl text-white cursor-pointer flex justify-between items-center" onclick="toggleDropdown()">
                                        <span id="selectedKelasText" class="text-gray-400">Pilih Kelas</span>
                                        <i class="fas fa-chevron-down transition-transform text-gray-400" id="dropdownIcon"></i>
                                    </div>
                                    <div id="kelasDropdownMenu" class="absolute left-0 right-0 mt-2 glass-card rounded-xl overflow-hidden z-20 hidden max-h-60 overflow-y-auto">
                                        <div class="dropdown-group">
                                            <div class="dropdown-group-title"><i class="fas fa-chalkboard-user mr-2"></i>Kelas X (Sepuluh)</div>
                                            <?php foreach ($kelas_x as $k): ?>
                                                <div class="dropdown-group-option" data-value="<?= htmlspecialchars($k['nama_kelas']) ?>"><?= htmlspecialchars($k['nama_kelas']) ?> <span class="text-gray-500 text-xs">(<?= htmlspecialchars($k['jurusan'] ?: 'Umum') ?>)</span></div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="dropdown-group">
                                            <div class="dropdown-group-title"><i class="fas fa-laptop-code mr-2"></i>Kelas XI (Sebelas)</div>
                                            <?php foreach ($kelas_xi as $k): ?>
                                                <div class="dropdown-group-option" data-value="<?= htmlspecialchars($k['nama_kelas']) ?>"><?= htmlspecialchars($k['nama_kelas']) ?> <span class="text-gray-500 text-xs">(<?= htmlspecialchars($k['jurusan'] ?: 'Umum') ?>)</span></div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="dropdown-group">
                                            <div class="dropdown-group-title"><i class="fas fa-graduation-cap mr-2"></i>Kelas XII (Dua Belas)</div>
                                            <?php foreach ($kelas_xii as $k): ?>
                                                <div class="dropdown-group-option" data-value="<?= htmlspecialchars($k['nama_kelas']) ?>"><?= htmlspecialchars($k['nama_kelas']) ?> <span class="text-gray-500 text-xs">(<?= htmlspecialchars($k['jurusan'] ?: 'Umum') ?>)</span></div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <input type="hidden" name="kelas" id="kelasInput" required>
                                </div>
                            </div>
                            
                            <!-- Email -->
                            <div class="mb-4">
                                <label class="block text-gray-300 mb-1 text-sm font-medium">
                                    <i class="fas fa-envelope mr-2 text-blue-400"></i>Email <span class="text-red-400">*</span>
                                </label>
                                <input type="email" name="email" required 
                                       class="input-field w-full px-4 py-3 rounded-xl text-white" 
                                       placeholder="email@contoh.com">
                            </div>
                            
                            <!-- Password -->
                            <div class="mb-4">
                                <label class="block text-gray-300 mb-1 text-sm font-medium">
                                    <i class="fas fa-lock mr-2 text-blue-400"></i>Password <span class="text-red-400">*</span>
                                </label>
                                <div class="relative">
                                    <input type="password" name="password" id="password" required 
                                           class="input-field w-full px-4 py-3 rounded-xl text-white pr-12" 
                                           placeholder="Minimal 6 karakter, 1 huruf besar, 1 angka">
                                    <i class="fas fa-eye absolute right-4 top-1/2 transform -translate-y-1/2 text-gray-400 cursor-pointer hover:text-blue-400 transition" onclick="togglePassword('password')"></i>
                                </div>
                                <div class="text-xs mt-1" id="passwordHint"></div>
                            </div>
                            
                            <!-- Confirm Password -->
                            <div class="mb-5">
                                <label class="block text-gray-300 mb-1 text-sm font-medium">
                                    <i class="fas fa-check-circle mr-2 text-blue-400"></i>Konfirmasi Password <span class="text-red-400">*</span>
                                </label>
                                <div class="relative">
                                    <input type="password" name="confirm_password" id="confirm_password" required 
                                           class="input-field w-full px-4 py-3 rounded-xl text-white pr-12" 
                                           placeholder="Ulangi password">
                                    <i class="fas fa-eye absolute right-4 top-1/2 transform -translate-y-1/2 text-gray-400 cursor-pointer hover:text-blue-400 transition" onclick="togglePassword('confirm_password')"></i>
                                </div>
                            </div>
                            
                            <!-- Submit -->
                            <button type="submit" id="submitBtn" 
                                    class="btn-gradient w-full py-3 rounded-xl font-semibold text-white text-lg flex items-center justify-center gap-2 transition-all">
                                <i class="fas fa-user-check"></i> Daftar Sekarang
                            </button>
                        </form>
                    </div>
                    
                    <!-- RIGHT: Photo Upload & Info -->
                    <div class="lg:w-96">
                        <!-- Photo Upload Card -->
                        <div class="glass-card p-6 text-center mb-6">
                            <div class="preview-container">
                                <img id="previewImg" 
                                     src="assets/default-avatar.png" 
                                     alt="Preview Foto" 
                                     class="preview-img"
                                     onerror="this.src='https://placehold.co/160x160/667eea/white?text=📷'">
                                <div id="previewBadge" class="preview-overlay hidden">
                                    <i class="fas fa-check"></i>
                                </div>
                            </div>
                            <div class="mt-4">
                                <label class="cursor-pointer">
                                    <div class="btn-gradient px-5 py-2 rounded-xl text-sm text-white inline-flex items-center gap-2">
                                        <i class="fas fa-upload"></i> Upload Foto Profil
                                    </div>
                                    <input type="file" name="foto_profil" id="foto_profil" accept="image/*" 
                                           class="hidden" required onchange="previewImage(event)">
                                </label>
                                <p class="text-gray-500 text-xs mt-3">
                                    <i class="fas fa-info-circle mr-1"></i> Format: JPG, PNG, GIF, WEBP (Maks 2MB)
                                </p>
                                <p class="text-gray-500 text-xs mt-1">
                                    <i class="fas fa-shield-alt mr-1"></i> Foto akan digunakan untuk verifikasi identitas
                                </p>
                            </div>
                        </div>
                        
                        <!-- Info Card -->
                        <div class="glass-card p-5">
                            <div class="flex items-center gap-3 mb-3">
                                <div class="w-10 h-10 rounded-full bg-blue-500/20 flex items-center justify-center">
                                    <i class="fas fa-shield-alt text-blue-400"></i>
                                </div>
                                <h3 class="text-white font-semibold">Verifikasi Identitas</h3>
                            </div>
                            <p class="text-gray-400 text-xs mb-3">Foto profil akan diverifikasi oleh admin sebelum akun Anda aktif.</p>
                            <hr class="my-3 border-white/10">
                            <div class="space-y-2 text-xs text-gray-400">
                                <p><i class="fas fa-check-circle text-green-400 mr-2 w-4"></i> NIS 10 digit</p>
                                <p><i class="fas fa-check-circle text-green-400 mr-2 w-4"></i> Password minimal 6 karakter</p>
                                <p><i class="fas fa-check-circle text-green-400 mr-2 w-4"></i> Password harus mengandung huruf besar dan angka</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Login Link -->
                <div class="mt-6 text-center text-gray-400 text-sm border-t border-white/10 pt-4">
                    Sudah punya akun? 
                    <a href="login.php" class="text-blue-400 hover:text-blue-300 font-medium">Login di sini</a>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({ once: true, duration: 800 });
        
        function toggleDropdown() {
            const menu = document.getElementById('kelasDropdownMenu');
            const icon = document.getElementById('dropdownIcon');
            menu.classList.toggle('hidden');
            icon.classList.toggle('rotate-180');
        }
        
        document.querySelectorAll('.dropdown-group-option').forEach(option => {
            option.addEventListener('click', function() {
                const value = this.getAttribute('data-value');
                const text = this.textContent.trim();
                document.getElementById('selectedKelasText').innerHTML = text;
                document.getElementById('selectedKelasText').classList.remove('text-gray-400');
                document.getElementById('selectedKelasText').classList.add('text-white');
                document.getElementById('kelasInput').value = value;
                document.querySelectorAll('.dropdown-group-option').forEach(opt => opt.classList.remove('selected'));
                this.classList.add('selected');
                document.getElementById('kelasDropdownMenu').classList.add('hidden');
                document.getElementById('dropdownIcon').classList.remove('rotate-180');
            });
        });
        
        document.addEventListener('click', function(e) {
            const dropdown = document.getElementById('kelasDropdown');
            if (!dropdown.contains(e.target)) {
                document.getElementById('kelasDropdownMenu').classList.add('hidden');
                document.getElementById('dropdownIcon').classList.remove('rotate-180');
            }
        });
        
        function previewImage(event) {
            const file = event.target.files[0];
            const preview = document.getElementById('previewImg');
            const badge = document.getElementById('previewBadge');
            
            if (file) {
                const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                if (!allowedTypes.includes(file.type)) {
                    alert('Format foto harus JPG, PNG, GIF, atau WEBP');
                    event.target.value = '';
                    return;
                }
                if (file.size > 2 * 1024 * 1024) {
                    alert('Ukuran foto maksimal 2MB');
                    event.target.value = '';
                    return;
                }
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    badge.classList.remove('hidden');
                }
                reader.readAsDataURL(file);
            } else {
                preview.src = 'assets/default-avatar.png';
                badge.classList.add('hidden');
            }
        }
        
        function togglePassword(fieldId) {
            const input = document.getElementById(fieldId);
            const icon = input.nextElementSibling;
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }
        
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const kelas = document.getElementById('kelasInput').value;
            const foto = document.getElementById('foto_profil').files[0];
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            
            if (!kelas) {
                alert('Silakan pilih kelas');
                e.preventDefault();
                return false;
            }
            if (!foto) {
                alert('Foto profil wajib diupload untuk verifikasi');
                e.preventDefault();
                return false;
            }
            if (password !== confirm) {
                alert('Konfirmasi password tidak cocok');
                e.preventDefault();
                return false;
            }
        });
        
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const hint = document.getElementById('passwordHint');
            if (password.length >= 6 && /[A-Z]/.test(password) && /[0-9]/.test(password)) {
                hint.innerHTML = '<i class="fas fa-check-circle text-green-400"></i> Password kuat';
                hint.className = 'text-xs text-green-400 mt-1';
            } else if (password.length > 0) {
                hint.innerHTML = '<i class="fas fa-exclamation-circle text-yellow-400"></i> Minimal 6 karakter, 1 huruf besar, 1 angka';
                hint.className = 'text-xs text-yellow-400 mt-1';
            } else {
                hint.innerHTML = '';
            }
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
        
        let mainModel = null;
        
        if (USE_GLB_MODEL) {
            const loader = new GLTFLoader();
            loader.load(GLB_MODEL_PATH, (gltf) => {
                mainModel = gltf.scene;
                mainModel.scale.set(12, 12, 12);
                mainModel.position.set(0, 0, 0);
                scene.add(mainModel);
            }, undefined, (error) => { console.error('Error loading GLB:', error); createDefaultModel(); });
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
            if (mainModel) { mainModel.rotation.x = time * 0.5; mainModel.rotation.y = time * 0.3; }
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