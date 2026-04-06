<?php
/**
 * config/database.php
 * Koneksi database menggunakan PDO dengan keamanan tingkat lanjut
 * 
 * @package SIPADU
 * @author Development Team
 * @version 2.0
 */

class Database {
    // Konfigurasi database
    private $host = "localhost";
    private $db_name = "pengaduan_sekolah";
    private $username = "root";
    private $password = "";
    private $conn;
    
    // Opsi PDO untuk keamanan maksimal
    private $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4",
        PDO::ATTR_STRINGIFY_FETCHES => false,
        PDO::ATTR_TIMEOUT => 30
    ];
    
    /**
     * Mendapatkan koneksi database (Singleton pattern)
     * @return PDO
     * @throws Exception
     */
    public function getConnection() {
        if ($this->conn === null) {
            try {
                $dsn = "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8mb4";
                $this->conn = new PDO($dsn, $this->username, $this->password, $this->options);
            } catch (PDOException $e) {
                error_log("Database Connection Error: " . $e->getMessage() . " at " . date('Y-m-d H:i:s'));
                throw new Exception("Koneksi database gagal. Silakan cek konfigurasi database Anda.");
            }
        }
        return $this->conn;
    }
    
    /**
     * Mendapatkan koneksi (static method untuk kemudahan)
     * @return PDO
     */
    public static function getDB() {
        static $db = null;
        if ($db === null) {
            $database = new Database();
            $db = $database->getConnection();
        }
        return $db;
    }
    
    /**
     * Test koneksi database
     * @return bool
     */
    public static function testConnection() {
        try {
            $db = self::getDB();
            $stmt = $db->query("SELECT 1");
            return true;
        } catch (Exception $e) {
            return false;
        }
    }
}

// Fungsi global untuk akses cepat
function getDB() {
    return Database::getDB();
}
?>