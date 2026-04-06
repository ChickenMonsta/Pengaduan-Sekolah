<?php
// generate_hash.php - Hapus file ini setelah selesai!

echo "<h1>Password Hash Generator</h1>";
echo "<hr>";

// Generate hash untuk admin
$admin_password = 'admin123';
$admin_hash = password_hash($admin_password, PASSWORD_BCRYPT, ['cost' => 12]);

echo "<h3>Untuk Admin:</h3>";
echo "<p>Password: <strong style='color:green'>" . $admin_password . "</strong></p>";
echo "<p>Hash: <code style='background:#f0f0f0;padding:10px;display:block;word-break:break-all;'>" . $admin_hash . "</code></p>";
echo "<hr>";

// Generate hash untuk siswa
$siswa_password = 'Siswa123';
$siswa_hash = password_hash($siswa_password, PASSWORD_BCRYPT, ['cost' => 12]);

echo "<h3>Untuk Siswa:</h3>";
echo "<p>Password: <strong style='color:green'>" . $siswa_password . "</strong></p>";
echo "<p>Hash: <code style='background:#f0f0f0;padding:10px;display:block;word-break:break-all;'>" . $siswa_hash . "</code></p>";
echo "<hr>";

echo "<h2>Copy paste query SQL ini ke phpMyAdmin:</h2>";
echo "<div style='background:#1e1e1e;color:#d4d4d4;padding:15px;border-radius:8px;font-family:monospace;'>";
echo "-- HAPUS DATA LAMA<br>";
echo "DELETE FROM admin;<br>";
echo "DELETE FROM siswa;<br>";
echo "<br>";
echo "-- BUAT ADMIN BARU<br>";
echo "INSERT INTO admin (username, password, email) VALUES <br>";
echo "('admin', '" . $admin_hash . "', 'admin@sekolah.sch.id');<br>";
echo "<br>";
echo "-- BUAT SISWA BARU<br>";
echo "INSERT INTO siswa (nis, nama, kelas, password, email) VALUES <br>";
echo "(1234567890, 'Budi Santoso', 'XII RPL 1', '" . $siswa_hash . "', 'budi@siswa.sch.id');<br>";
echo "</div>";

echo "<hr>";
echo "<p><strong>⚠️ Setelah selesai, HAPUS file ini untuk keamanan!</strong></p>";
?>