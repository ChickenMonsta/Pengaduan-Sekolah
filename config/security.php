<?php
/**
 * config/security.php
 * Modul keamanan lengkap: CSRF, XSS, SQL Injection, Session, Rate Limiting
 */

// Start session jika belum dimulai
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

class Security {
    private $db;
    private $max_requests_per_hour = 5;
    private static $session_timeout = 1800; // 30 menit - PERBAIKAN: tambah static
    
    public function __construct($db = null) {
        $this->db = $db;
    }
    
    // ==============================================
    // CSRF PROTECTION
    // ==============================================
    
    public static function generateCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    public static function csrfField() {
        return '<input type="hidden" name="csrf_token" value="' . self::generateCSRFToken() . '">';
    }
    
    public static function verifyCSRFToken($token) {
        if (!isset($_SESSION['csrf_token'])) {
            throw new Exception('CSRF token tidak ditemukan. Silakan refresh halaman.');
        }
        
        if (!hash_equals($_SESSION['csrf_token'], $token)) {
            throw new Exception('Validasi keamanan gagal. Silakan coba lagi.');
        }
        
        return true;
    }
    
    // ==============================================
    // INPUT SANITIZATION
    // ==============================================
    
    public static function sanitize($input) {
        if (is_array($input)) {
            return array_map([self::class, 'sanitize'], $input);
        }
        
        $input = trim($input);
        $input = htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        return $input;
    }
    
    public static function escape($text) {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    
    public static function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    public static function validateNIS($nis) {
        return preg_match('/^[0-9]{10}$/', $nis);
    }
    
    // ==============================================
    // PASSWORD HASHING
    // ==============================================
    
    public static function hashPassword($password) {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
    
    public static function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    public static function needsRehash($hash) {
        return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]);
    }
    
    // ==============================================
    // RATE LIMITING
    // ==============================================
    
    public function checkRateLimit($nis) {
        if (!$this->db) {
            return true;
        }
        
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as total 
            FROM aspirasi 
            WHERE nis = ? 
            AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");
        $stmt->execute([$nis]);
        $result = $stmt->fetch();
        
        if ($result['total'] >= $this->max_requests_per_hour) {
            throw new Exception("Anda sudah mencapai batas maksimal pengaduan per jam. Silakan coba lagi nanti.");
        }
        
        return true;
    }
    
    // ==============================================
    // ACTIVITY LOGGING
    // ==============================================
    
    public function logActivity($user_type, $user_id, $aksi, $detail = null) {
        if (!$this->db) {
            return false;
        }
        
        $ip = $this->getClientIP();
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        
        $stmt = $this->db->prepare("
            INSERT INTO log_aktivitas (user_type, user_id, aksi, detail, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        return $stmt->execute([$user_type, $user_id, $aksi, $detail, $ip, $user_agent]);
    }
    
    private function getClientIP() {
        $ip = '0.0.0.0';
        
        if (isset($_SERVER['HTTP_CLIENT_IP']) && !empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip = trim($ips[0]);
        } elseif (isset($_SERVER['REMOTE_ADDR']) && !empty($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }
        
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = '0.0.0.0';
        }
        
        return $ip;
    }
    
    // ==============================================
    // SESSION MANAGEMENT
    // ==============================================
    
    public static function validateSession() {
        // PERBAIKAN: gunakan self::$session_timeout
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > self::$session_timeout)) {
            self::destroySession();
            return false;
        }
        
        $_SESSION['last_activity'] = time();
        return isset($_SESSION['user_id']) && isset($_SESSION['role']);
    }
    
    public static function regenerateSession() {
        session_regenerate_id(true);
        $_SESSION['last_activity'] = time();
    }
    
    public static function destroySession() {
        $_SESSION = array();
        
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        session_destroy();
    }
    
    // ==============================================
    // ROLE CHECK
    // ==============================================
    
    public static function isAdmin() {
        return self::validateSession() && isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
    }
    
    public static function isSiswa() {
        return self::validateSession() && isset($_SESSION['role']) && $_SESSION['role'] === 'siswa';
    }
    
    public static function isLoggedIn() {
        return self::validateSession();
    }
    
    public static function requireLogin() {
        if (!self::isLoggedIn()) {
            header('Location: login.php');
            exit();
        }
    }
    
    public static function requireAdmin() {
        self::requireLogin();
        if (!self::isAdmin()) {
            header('Location: dashboard_siswa.php');
            exit();
        }
    }
    
    public static function requireSiswa() {
        self::requireLogin();
        if (!self::isSiswa()) {
            header('Location: dashboard_admin.php');
            exit();
        }
    }
    
    // ==============================================
    // PASSWORD VALIDATION
    // ==============================================
    
    public static function validatePasswordStrength($password) {
        if (strlen($password) < 6) {
            return ['valid' => false, 'message' => 'Password minimal 6 karakter'];
        }
        
        if (!preg_match('/[A-Z]/', $password)) {
            return ['valid' => false, 'message' => 'Password harus mengandung minimal 1 huruf besar'];
        }
        
        if (!preg_match('/[0-9]/', $password)) {
            return ['valid' => false, 'message' => 'Password harus mengandung minimal 1 angka'];
        }
        
        return ['valid' => true, 'message' => 'Password kuat'];
    }
}
?>