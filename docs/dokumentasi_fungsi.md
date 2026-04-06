# Dokumentasi Fungsi dan Prosedur

## Security Class (config/security.php)

| Fungsi | Parameter | Return | Deskripsi |
|--------|-----------|--------|------------|
| generateCSRFToken() | - | string | Generate token CSRF unik per session |
| verifyCSRFToken($token) | string token | bool | Verifikasi validitas CSRF token |
| sanitize($input) | string/array | string/array | Sanitasi input dari XSS |
| hashPassword($password) | string password | string hash | Hash password dengan bcrypt |
| verifyPassword($password, $hash) | string, string | bool | Verifikasi password |
| checkRateLimit($user_id) | int user_id | bool | Cek limit pengaduan per jam |
| logActivity($user_id, $aksi, $detail) | int, string, string|null | bool | Catat log aktivitas |
| validateSession() | - | bool | Cek session timeout |
| isAdmin() | - | bool | Cek apakah user admin |
| isLoggedIn() | - | bool | Cek apakah user login |
| requireLogin() | - | void | Redirect jika belum login |
| requireAdmin() | - | void | Redirect jika bukan admin |

## Database Class (config/database.php)

| Fungsi | Return | Deskripsi |
|--------|--------|------------|
| getConnection() | PDO | Membuka koneksi database |
| getDB() | PDO | Singleton pattern untuk koneksi |

## ExportHelper Class (src/helpers/ExportHelper.php)

| Fungsi | Parameter | Deskripsi |
|--------|-----------|------------|
| exportToCSV($data, $filename) | array, string | Export data ke CSV |
| arrayToTable($data, $headers) | array, array|null | Konversi array ke HTML table |

## Prosedur Database (Stored Procedure)

```sql
-- Untuk report bulanan
CREATE PROCEDURE GetMonthlyReport(IN year INT, IN month INT)
BEGIN
    SELECT 
        DATE(created_at) as tanggal,
        COUNT(*) as total,
        SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) as selesai
    FROM aspirasi 
    WHERE YEAR(created_at) = year AND MONTH(created_at) = month
    GROUP BY DATE(created_at);
END;