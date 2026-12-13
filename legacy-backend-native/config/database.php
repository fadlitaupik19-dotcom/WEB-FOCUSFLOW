<?php
// database.php - Konfigurasi dan koneksi database FocusFlow (PDO)
//
// File ini SENGAJA terpisah dari file lain: semua pengaturan database
// (host, nama database, pengguna, kata sandi) cukup diubah di sini.
//
// Cara pakai di file PHP lain:
//   require_once __DIR__ . '/config/database.php';
//   $pdo = getConnection();
//   $stmt = $pdo->query('SELECT * FROM tasks');
//   $tasks = $stmt->fetchAll();

// Pengaturan koneksi database (sesuaikan dengan MySQL di komputermu).
// Nama variabel memakai awalan db supaya tidak bentrok dengan variabel
// lain di file pemanggil (misalnya $password dari formulir login).
$dbHost = 'localhost';
$dbPort = '3306';
$dbName = 'focusflow';
$dbUsername = 'root';   // bawaan XAMPP
$dbPassword = '';       // bawaan XAMPP: kosong
$dbCharset = 'utf8mb4'; // supaya emoji dan huruf Indonesia aman

// Membuat koneksi PDO ke MySQL.
// Bila koneksi gagal, pesan lengkap hanya ditulis ke log server (error_log),
// sedangkan pengguna hanya melihat pesan umum yang aman.
function getConnection()
{
    global $dbHost, $dbPort, $dbName, $dbUsername, $dbPassword, $dbCharset;

    $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset={$dbCharset}";

    try {
        $pdo = new PDO($dsn, $dbUsername, $dbPassword, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,        // error langsung dilempar sebagai exception
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, // hasil query berupa array asosiatif
            PDO::ATTR_EMULATE_PREPARES => false,                // gunakan prepared statement asli (lebih aman)
        ]);
        return $pdo;
    } catch (PDOException $e) {
        // Detail error dicatat di log server, tidak ditampilkan ke pengunjung.
        error_log('Koneksi database gagal: ' . $e->getMessage());

        if (php_sapi_name() === 'cli') {
            fwrite(STDERR, "Koneksi database gagal. Periksa apakah MySQL (XAMPP) sudah berjalan dan pengaturan di config/database.php sudah benar.\n");
            exit(1);
        }

        http_response_code(500);

        // Pemanggil API (Fetch/JSON) menerima JSON generik; pemanggil biasa teks generik.
        // Detail error database tidak pernah ditampilkan ke pengguna.
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        if (strpos($accept, 'application/json') !== false || strpos($script, '/api/') !== false) {
            header('Content-Type: application/json; charset=utf-8');
            die(json_encode(['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']));
        }
        die('Maaf, koneksi ke database gagal. Silakan coba lagi nanti.');
    }
}
