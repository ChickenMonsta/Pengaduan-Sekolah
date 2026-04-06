-- ==============================================
-- DATABASE: pengaduan_sekolah
-- URUTAN YANG BENAR (tidak boleh terbalik)
-- ==============================================

DROP DATABASE IF EXISTS pengaduan_sekolah;
CREATE DATABASE pengaduan_sekolah;
USE pengaduan_sekolah;

-- ==============================================
-- 1. TABEL ADMIN (tidak punya foreign key)
-- ==============================================
CREATE TABLE admin (
    id_admin INT(5) AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100),
    last_login DATETIME,
    last_ip VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ==============================================
-- 2. TABEL KATEGORI (tidak punya foreign key)
-- ==============================================
CREATE TABLE kategori (
    id_kategori INT(5) AUTO_INCREMENT PRIMARY KEY,
    ket_kategori VARCHAR(30) NOT NULL,
    icon VARCHAR(50) DEFAULT 'fas fa-folder'
);

-- ==============================================
-- 3. TABEL SISWA (tidak punya foreign key)
-- ==============================================
CREATE TABLE siswa (
    nis INT(10) PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    kelas VARCHAR(10) NOT NULL,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100),
    no_hp VARCHAR(15),
    foto VARCHAR(255),
    is_active TINYINT DEFAULT 1,
    last_login DATETIME,
    last_ip VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ==============================================
-- 4. TABEL ASPIRASI (punya foreign key ke siswa & kategori)
-- ==============================================
CREATE TABLE aspirasi (
    id_aspirasi INT(5) AUTO_INCREMENT PRIMARY KEY,
    id_pelaporan INT(10) NOT NULL UNIQUE,
    nis INT(10) NOT NULL,
    id_kategori INT(5) NOT NULL,
    lokasi VARCHAR(100),
    ket TEXT NOT NULL,
    foto VARCHAR(255),
    status ENUM('Menunggu', 'Proses', 'Selesai') DEFAULT 'Menunggu',
    priority ENUM('Rendah', 'Sedang', 'Tinggi') DEFAULT 'Sedang',
    feedback TEXT,
    view_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (nis) REFERENCES siswa(nis) ON DELETE CASCADE,
    FOREIGN KEY (id_kategori) REFERENCES kategori(id_kategori) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_created (created_at),
    INDEX idx_nis (nis)
);

-- ==============================================
-- 5. TABEL LOG AKTIVITAS
-- ==============================================
CREATE TABLE log_aktivitas (
    id_log INT AUTO_INCREMENT PRIMARY KEY,
    user_type ENUM('admin', 'siswa') NOT NULL,
    user_id VARCHAR(50) NOT NULL,
    aksi VARCHAR(255) NOT NULL,
    detail TEXT,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_type, user_id),
    INDEX idx_created (created_at)
);

-- ==============================================
-- 6. TABEL SESSION
-- ==============================================
CREATE TABLE user_sessions (
    id_session INT AUTO_INCREMENT PRIMARY KEY,
    user_type ENUM('admin', 'siswa') NOT NULL,
    user_id VARCHAR(50) NOT NULL,
    session_token VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_token (session_token),
    INDEX idx_expires (expires_at)
);

-- ==============================================
-- 7. DATA AWAL
-- ==============================================

-- Admin (password: admin123)
INSERT INTO admin (username, password, email) VALUES 
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin@sekolah.sch.id');

-- Kategori
INSERT INTO kategori (id_kategori, ket_kategori, icon) VALUES
(1, 'Sarana Belajar', 'fas fa-chalkboard'),
(2, 'Prasarana Gedung', 'fas fa-building'),
(3, 'Fasilitas Umum', 'fas fa-utensils'),
(4, 'Kebersihan', 'fas fa-broom'),
(5, 'Keamanan', 'fas fa-shield-alt'),
(6, 'Lainnya', 'fas fa-ellipsis-h');

-- Siswa (password: siswa123)
INSERT INTO siswa (nis, nama, kelas, password, email) VALUES
(1234567890, 'Budi Santoso', 'XII RPL 1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'budi@siswa.sch.id'),
(1234567891, 'Siti Aisyah', 'XII RPL 2', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'siti@siswa.sch.id');

-- Sample Aspirasi
INSERT INTO aspirasi (id_pelaporan, nis, id_kategori, lokasi, ket, status) VALUES
(20241001, 1234567890, 1, 'Lab Komputer', 'Kursi di lab komputer banyak yang rusak kakinya, sangat mengganggu saat praktik', 'Menunggu'),
(20241002, 1234567890, 2, 'Toilet Lantai 2', 'Toilet jarang dibersihkan, bau tidak sedap dan airnya tidak mengalir', 'Proses'),
(20241003, 1234567891, 4, 'Halaman Sekolah', 'Sampah di halaman belakang tidak diangkut selama 3 hari', 'Selesai');

-- ==============================================
-- 8. STORED PROCEDURE
-- ==============================================

DELIMITER //
CREATE PROCEDURE GetMonthlyReport(IN p_tahun INT, IN p_bulan INT)
BEGIN
    SELECT 
        DATE(created_at) as tanggal,
        COUNT(*) as total_pengaduan,
        SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END) as selesai,
        SUM(CASE WHEN status = 'Proses' THEN 1 ELSE 0 END) as proses,
        SUM(CASE WHEN status = 'Menunggu' THEN 1 ELSE 0 END) as menunggu
    FROM aspirasi 
    WHERE YEAR(created_at) = p_tahun AND MONTH(created_at) = p_bulan
    GROUP BY DATE(created_at)
    ORDER BY tanggal DESC;
END //
DELIMITER ;

DELIMITER //
CREATE PROCEDURE GetStudentReport(IN p_nis INT)
BEGIN
    SELECT 
        a.*,
        k.ket_kategori
    FROM aspirasi a
    JOIN kategori k ON a.id_kategori = k.id_kategori
    WHERE a.nis = p_nis
    ORDER BY a.created_at DESC;
END //
DELIMITER ;

-- ==============================================
-- 9. TRIGGER
-- ==============================================

DELIMITER //
CREATE TRIGGER update_aspirasi_timestamp 
BEFORE UPDATE ON aspirasi 
FOR EACH ROW 
BEGIN
    SET NEW.updated_at = NOW();
END //
DELIMITER ;

-- ==============================================
-- 10. VIEW
-- ==============================================

CREATE VIEW vw_dashboard_stats AS
SELECT 
    (SELECT COUNT(*) FROM aspirasi) as total_aspirasi,
    (SELECT COUNT(*) FROM aspirasi WHERE status = 'Menunggu') as menunggu,
    (SELECT COUNT(*) FROM aspirasi WHERE status = 'Proses') as proses,
    (SELECT COUNT(*) FROM aspirasi WHERE status = 'Selesai') as selesai,
    (SELECT COUNT(*) FROM siswa) as total_siswa,
    (SELECT COUNT(*) FROM aspirasi WHERE DATE(created_at) = CURDATE()) as hari_ini;

-- ==============================================
-- SELESAI
-- ==============================================