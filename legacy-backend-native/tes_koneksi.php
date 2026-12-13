<?php
// tes_koneksi.php - Cara cepat mengecek koneksi PDO dan isi database.
//
// Jalankan dari terminal:
//   C:\xampp\php\php.exe backend\tes_koneksi.php
// atau buka di browser (XAMPP Apache menyala):
//   http://localhost/FOCUSFLOW_v3/backend/tes_koneksi.php

require_once __DIR__ . '/config/database.php';

$pdo = getConnection();
echo "Koneksi PDO ke database '" . $dbName . "' berhasil!\n\n";

try {
    // Menampilkan jumlah tugas dan jadwal milik setiap pengguna.
    // Query ini menunjukkan bahwa data tiap pengguna terpisah lewat user_id.
    $sql = "SELECT u.id, u.name, u.category,
                   COUNT(DISTINCT t.id) AS jumlah_tasks,
                   COUNT(DISTINCT s.id) AS jumlah_schedules
            FROM users u
            LEFT JOIN tasks t ON t.user_id = u.id
            LEFT JOIN schedules s ON s.user_id = u.id
            GROUP BY u.id, u.name, u.category
            ORDER BY u.id";

    $users = $pdo->query($sql)->fetchAll();

    foreach ($users as $user) {
        echo sprintf(
            "User #%s %s (%s): %d tasks, %d schedules\n",
            $user['id'],
            $user['name'],
            $user['category'],
            $user['jumlah_tasks'],
            $user['jumlah_schedules']
        );
    }
} catch (PDOException $e) {
    error_log('Query gagal: ' . $e->getMessage());
    echo "Query gagal. Periksa log error server.\n";
    exit(1);
}
