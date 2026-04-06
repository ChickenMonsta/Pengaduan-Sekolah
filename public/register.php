<?php
/**
 * register.php - Halaman Registrasi Siswa PREMIUM
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

if (Security::isLoggedIn()) {
    header('Location: index.php');
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        $nis = Security::sanitize($_POST['nis']);
        $nama = Security::sanitize($_POST['nama']);
        $kelas = Security::sanitize($_POST['kelas']);
        $email = Security::sanitize($_POST['email']);
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validations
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
        
        $db = getDB();
        
        // Check existing NIS
        $stmt = $db->prepare("SELECT nis FROM siswa WHERE nis = ? OR email = ?");
        $stmt->execute([$nis, $email]);
        if ($stmt->fetch()) {
            throw new Exception('NIS atau email sudah terdaftar');
        }
        
        // Create siswa
        $hashedPassword = Security::hashPassword($password);
        $stmt = $db->prepare("INSERT INTO siswa (nis, nama, kelas, email, password) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$nis, $nama, $kelas, $email, $hashedPassword]);
        
        $security = new Security($db);
        $security->logActivity('siswa', $nis, 'REGISTRASI_BERHASIL');
        
        $success = 'Registrasi berhasil! Silakan login.';
        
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
    <title>Daftar - SIPADU</title>
    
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
            border-radius: 32px;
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
    </style>
</head>
<body class="flex items-center justify-center p-4 relative">
    <div id="canvas-container"></div>
    
    <div class="relative z-10 w-full max-w-md">
        <div class="text-center mb-6">
            <div class="w-16 h-16 bg-gradient-to-r from-blue-500 to-purple-600 rounded-2xl flex items-center justify-center mx-auto mb-3">
                <i class="fas fa-user-plus text-white text-2xl"></i>
            </div>
            <h1 class="text-2xl font-bold text-white">Daftar Akun Siswa</h1>
            <p class="text-gray-400 text-sm mt-1">Bergabung untuk melaporkan pengaduan</p>
        </div>
        
        <div class="glass-card p-6">
            <?php if ($error): ?>
                <div class="mb-4 p-3 rounded-lg bg-red-500/20 border border-red-500/50 text-red-300 text-sm">
                    <i class="fas fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="mb-4 p-3 rounded-lg bg-green-500/20 border border-green-500/50 text-green-300 text-sm">
                    <i class="fas fa-check-circle mr-2"></i> <?= htmlspecialchars($success) ?>
                    <br><a href="login.php" class="underline mt-1 inline-block">Klik di sini untuk login</a>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">NIS (10 digit)</label>
                    <input type="number" name="nis" required class="input-field w-full px-4 py-2 rounded-xl text-white" placeholder="Contoh: 1234567890">
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Nama Lengkap</label>
                    <input type="text" name="nama" required class="input-field w-full px-4 py-2 rounded-xl text-white" placeholder="Nama sesuai ijazah">
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Kelas</label>
                    <select name="kelas" required class="input-field w-full px-4 py-2 rounded-xl text-white">
                        <option value="">Pilih Kelas</option>
                        <option value="X RPL 1">X RPL 1</option>
                        <option value="X RPL 2">X RPL 2</option>
                        <option value="XI RPL 1">XI RPL 1</option>
                        <option value="XI RPL 2">XI RPL 2</option>
                        <option value="XII RPL 1">XII RPL 1</option>
                        <option value="XII RPL 2">XII RPL 2</option>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Email</label>
                    <input type="email" name="email" required class="input-field w-full px-4 py-2 rounded-xl text-white" placeholder="email@contoh.com">
                </div>
                
                <div class="mb-3">
                    <label class="block text-gray-300 mb-1 text-sm">Password</label>
                    <input type="password" name="password" required class="input-field w-full px-4 py-2 rounded-xl text-white" placeholder="Minimal 6 karakter">
                </div>
                
                <div class="mb-4">
                    <label class="block text-gray-300 mb-1 text-sm">Konfirmasi Password</label>
                    <input type="password" name="confirm_password" required class="input-field w-full px-4 py-2 rounded-xl text-white" placeholder="Ulangi password">
                </div>
                
                <button type="submit" class="btn-gradient w-full py-2 rounded-xl font-semibold text-white">
                    <i class="fas fa-check-circle mr-2"></i> Daftar
                </button>
            </form>
            
            <div class="mt-5 text-center text-gray-400 text-sm">
                Sudah punya akun? 
                <a href="login.php" class="text-blue-400 hover:text-blue-300">Login di sini</a>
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
        const particlesMaterial = new THREE.PointsMaterial({ size: 0.15, color: 0x667eea, transparent: true, opacity: 0.5 });
        const particlesMesh = new THREE.Points(particlesGeometry, particlesMaterial);
        scene.add(particlesMesh);
        
        const ambientLight = new THREE.AmbientLight(0x404060);
        scene.add(ambientLight);
        const pointLight = new THREE.PointLight(0xffffff, 1);
        pointLight.position.set(10, 10, 10);
        scene.add(pointLight);
        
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
</body>
</html>