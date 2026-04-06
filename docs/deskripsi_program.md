# Deskripsi Program - SIPADU

## Nama Aplikasi
SIPADU (Sistem Informasi Pengaduan Sarana Sekolah)

## Fitur Utama

### 1. Authentication System
- Login dengan username/email + password (bcrypt hash)
- Registrasi siswa
- Session management dengan timeout 30 menit
- CSRF Protection di semua form
- XSS Protection dengan htmlspecialchars
- SQL Injection Prevention dengan PDO Prepared Statement

### 2. Dashboard Siswa
- Form pengaduan dengan upload foto (max 2MB)
- Tracking status pengaduan (Menunggu, Diproses, Selesai)
- Lihat riwayat pengaduan
- Lihat umpan balik dari admin
- Rate limiting (max 5 pengaduan per jam)

### 3. Dashboard Admin
- Statistik pengaduan (chart pie & line)
- Filter berdasarkan kategori, status, tanggal, search
- Update status pengaduan
- Beri umpan balik ke siswa
- Hapus pengaduan
- Export ke Excel (via PhpSpreadsheet)
- Export ke PDF (via mPDF)
- Sync ke Google Spreadsheet

### 4. Keamanan Berlapis
- Password hashing bcrypt (cost 12)
- Prepared Statement PDO
- CSRF Token per session
- Session timeout 30 menit
- Input sanitization
- Log semua aktivitas penting
- Rate limiting

## Teknologi
- Backend: PHP 8.x Native OOP
- Database: MySQL
- Frontend: Tailwind CSS + Three.js + Chart.js
- Library: PhpSpreadsheet, mPDF, Google API Client

## Cara Install
1. Import database pengaduan_sekolah.sql ke phpMyAdmin
2. Letakkan folder di htdocs XAMPP
3. Akses via browser: http://localhost/pengaduan_sekolah/public/
4. Login default: admin / admin123

## Struktur Database
- users: menyimpan data user (siswa & admin)
- aspirasi: menyimpan data pengaduan
- umpan_balik: menyimpan feedback admin
- log_aktivitas: menyimpan log keamanan
- user_sessions: menyimpan session token