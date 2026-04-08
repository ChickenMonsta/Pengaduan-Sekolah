<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

// Redirect jika sudah login
if (Security::isLoggedIn()) {
    if (Security::isAdmin()) {
        header('Location: dashboard_admin.php');
    } else {
        header('Location: dashboard_siswa.php');
    }
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::verifyCSRFToken($_POST['csrf_token'] ?? '');
        
        $username = Security::sanitize($_POST['username']);
        $password = $_POST['password'];
        
        if (empty($username) || empty($password)) {
            throw new Exception('Username/NIS dan password wajib diisi');
        }
        
        $db = getDB();
        $security = new Security($db);
        
        // Cek di tabel admin
        $stmt = $db->prepare("SELECT id_admin as id, username, password, 'admin' as role, username as fullname FROM admin WHERE username = ?");
        $stmt->execute([$username]);
        $admin = $stmt->fetch();
        
        if ($admin && Security::verifyPassword($password, $admin['password'])) {
            $_SESSION['user_id'] = $admin['id'];
            $_SESSION['username'] = $admin['username'];
            $_SESSION['fullname'] = $admin['username'];
            $_SESSION['role'] = 'admin';
            $_SESSION['last_activity'] = time();
            
            $security->logActivity('admin', $admin['id'], 'LOGIN_BERHASIL');
            $success = 'Login berhasil! Mengalihkan...';
            echo "<script>setTimeout(() => { window.location.href = 'dashboard_admin.php'; }, 1000);</script>";
        } else {
            // Cek di tabel siswa
            $stmt = $db->prepare("SELECT nis as id, nis as username, nama as fullname, kelas, password, 'siswa' as role FROM siswa WHERE nis = ? OR email = ?");
            $stmt->execute([$username, $username]);
            $siswa = $stmt->fetch();
            
            if ($siswa && Security::verifyPassword($password, $siswa['password'])) {
                $_SESSION['user_id'] = $siswa['id'];
                $_SESSION['username'] = $siswa['username'];
                $_SESSION['fullname'] = $siswa['fullname'];
                $_SESSION['kelas'] = $siswa['kelas'];
                $_SESSION['role'] = 'siswa';
                $_SESSION['last_activity'] = time();
                
                $security->logActivity('siswa', $siswa['id'], 'LOGIN_BERHASIL');
                $success = 'Login berhasil! Mengalihkan...';
                echo "<script>setTimeout(() => { window.location.href = 'dashboard_siswa.php'; }, 1000);</script>";
            } else {
                $security->logActivity('unknown', $username, 'LOGIN_GAGAL');
                throw new Exception('NIS/Username atau password salah');
            }
        }
        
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
    <title>Login - Waduh!</title>
    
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
            backdrop-filter: blur(0px);
            border-radius: 32px;
            border: 1px solid rgba(255, 255, 255, 0.15);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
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
        .logo-icon {
            background: linear-gradient(135deg, #667eea, #764ba2);
            animation: pulse 2s infinite;
        }
        .custom-logo {
            width: 150px;
            height: 100px;
            object-fit: flex;
            border-radius: 16px;
        }
        @keyframes pulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(102, 126, 234, 0.4); }
            50% { box-shadow: 0 0 0 15px rgba(102, 126, 234, 0); }
        }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fadeUp {
            animation: fadeUp 0.5s ease-out forwards;
        }
    </style>
</head>
<body class="flex items-center justify-center p-4 relative">
    <div id="canvas-container"></div>
    
    <div class="relative z-10 w-full max-w-md">
        <div class="text-center mb-8 animate-fadeUp">
            <img src="assets/logo.png" 
                 alt="Logo Waduh!" 
                 class="custom-logo mx-auto mb-4"
                 onerror="this.src='https://placehold.co/60x60/667eea/white?text=S';this.onerror=null;">
            <h1 class="text-3xl font-bold text-white mb-2">Waduh!</h1>
            <p class="text-gray-400">Sistem Pengaduan Sarana Sekolah</p>
        </div>
        
        <div class="glass-card p-8 animate-fadeUp" style="animation-delay: 0.1s; opacity: 0; animation-fill-mode: forwards;">
            <?php if ($error): ?>
                <div class="mb-4 p-3 rounded-lg bg-red-500/20 border border-red-500/50 text-red-300 text-sm flex items-center gap-2">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="mb-4 p-3 rounded-lg bg-green-500/20 border border-green-500/50 text-green-300 text-sm flex items-center gap-2">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                
                <div class="mb-5">
                    <label class="block text-gray-300 mb-2 text-sm">
                        <i class="fas fa-user mr-2"></i> NIS / Username
                    </label>
                    <input type="text" name="username" required 
                           class="input-field w-full px-4 py-3 rounded-xl text-white placeholder-gray-500"
                           placeholder="Masukkan NIS (siswa) atau Username (admin)">
                </div>
                
                <div class="mb-6">
                    <label class="block text-gray-300 mb-2 text-sm">
                        <i class="fas fa-lock mr-2"></i> Password
                    </label>
                    <div class="relative">
                        <input type="password" name="password" id="password" required 
                               class="input-field w-full px-4 py-3 rounded-xl text-white placeholder-gray-500"
                               placeholder="Masukkan password">
                        <i class="fas fa-eye absolute right-4 top-1/2 transform -translate-y-1/2 text-gray-400 cursor-pointer hover:text-blue-400 transition"
                           onclick="togglePassword()"></i>
                    </div>
                </div>
                
                <button type="submit" class="btn-gradient w-full py-3 rounded-xl font-semibold text-white text-lg">
                    <i class="fas fa-sign-in-alt mr-2"></i> Login
                </button>
            </form>
            
            <div class="mt-6 p-3 rounded-xl bg-white/5 text-center text-sm">
                <p class="text-gray-400">
                    <i class="fas fa-info-circle mr-1 text-blue-400"></i> 
                    Sistem otomatis mendeteksi role Anda
                </p>
                <p class="text-gray-500 text-xs mt-2">
                    Demo: <strong class="text-blue-400">admin</strong> / admin123 &nbsp;|&nbsp; 
                    <strong class="text-green-400">1234567890</strong> / Siswa123
                </p>
            </div>
            
            <div class="mt-6 text-center text-gray-500 text-sm">
                Belum punya akun? 
                <a href="register.php" class="text-blue-400 hover:text-blue-300 transition">Daftar sekarang</a>
            </div>
        </div>
    </div>
    
    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const icon = document.querySelector('.fa-eye');
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }
    </script>
    
    <script type="module">
        import * as THREE from 'three';
        import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
    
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
        
        // Main Model
        let mainModel = null;
        
        if (USE_GLB_MODEL) {
            const loader = new GLTFLoader();
            loader.load(GLB_MODEL_PATH, (gltf) => {
                mainModel = gltf.scene;
                mainModel.scale.set(15, 15, 15);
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
            time += 0.008;
            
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