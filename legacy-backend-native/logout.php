<?php
// logout.php - Keluar dari akun: hapus session lalu kembali ke halaman login.
//
// Dipanggil dari tautan "Keluar" di sidebar semua halaman:
//   <a href="../backend/auth/logout.php">Keluar</a>   (dari index.html)
//   <a href="../../backend/auth/logout.php">Keluar</a> (dari pages/*.html)
// Bila pemanggil meminta JSON (Fetch API), jawaban berupa JSON;
// selain itu pengunjung diarahkan kembali ke halaman login.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('Logout');

logoutUser();

if (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false) {
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'message' => 'Anda telah keluar. Sampai jumpa lagi!']);
    exit;
}

header('Location: ../../frontend/login.html?message=' . urlencode('Anda telah keluar. Sampai jumpa lagi!'));
exit;
