<?php
// login.php - Memeriksa email dan kata sandi (POST dari form login.html)
//
// Alur: validasi input di server -> cari pengguna berdasarkan email ->
// periksa kata sandi dengan password_verify() -> bila cocok, buat session
// login di PHP Session.
//
// Endpoint ini mendukung dua cara pemakaian:
//   1. Fetch API dari JavaScript (header Accept: application/json)
//      -> jawaban JSON {success, message/error, data: pengguna}
//   2. Submit form biasa tanpa JavaScript -> diarahkan (redirect) ke halaman.
// Pesan gagal login dibuat umum agar tidak membocorkan apakah email
// atau kata sandinya yang salah.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('Login');

// Hash bcrypt palsu yang hanya dipakai menyamakan waktu proses saat email
// tidak ditemukan, supaya penyerang tidak bisa menebak email terdaftar dari
// perbedaan kecepatan jawaban login.
define('DUMMY_PASSWORD_HASH', '$2y$10$.5oQoT/w4r7DvGKth/uxDOjFjzW7ofyEORqcLpowUvPAXYhpu4WUy');

// Pemanggil memakai JSON bila meminta Accept: application/json (Fetch API).
$wantsJson = strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;

// Menolak login: JSON untuk Fetch API, redirect untuk submit form biasa.
function failLogin($status, $message)
{
    global $wantsJson;
    if ($wantsJson) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => $message]);
        exit;
    }
    header('Location: ../../frontend/login.html?error=' . urlencode($message));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    failLogin(400, 'Silakan isi formulir login terlebih dahulu.');
}

$emailRaw = $_POST['email'] ?? '';
$password = $_POST['password'] ?? '';

// Validasi backend: email dan kata sandi wajib berupa teks dan tidak kosong.
if (!is_string($emailRaw) || !is_string($password) || trim($emailRaw) === '' || $password === '') {
    failLogin(400, 'Email dan kata sandi wajib diisi.');
}
$email = strtolower(trim($emailRaw));

// Format email yang jelas-jelas salah diperlakukan sama seperti kredensial
// salah (401) supaya endpoint ini tidak bisa dipakai menebak akun terdaftar.
if (!isValidEmail($email)) {
    failLogin(401, 'Email atau kata sandi salah.');
}

$pdo = getConnection();

try {
    $stmt = $pdo->prepare('SELECT id, name, email, password_hash, category, photo_path FROM users WHERE email = :email');
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();
} catch (PDOException $e) {
    logError('Login', $e);
    failLogin(500, 'Login gagal. Silakan coba lagi nanti.');
}

// password_verify() membandingkan kata sandi asli dengan hash di database.
// Bila email tidak ada, verifikasi tetap dijalankan terhadap hash dummy.
$passwordOk = password_verify($password, $user['password_hash'] ?? DUMMY_PASSWORD_HASH);
if (!$user || !$passwordOk) {
    failLogin(401, 'Email atau kata sandi salah.');
}

// Berhasil: pertahankan status login di PHP Session.
loginUser($user);

if ($wantsJson) {
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'message' => 'Login berhasil.',
        'data' => [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'category' => $user['category'],
            'photo_path' => $user['photo_path'] ?? '',
        ],
    ]);
    exit;
}

header('Location: ../../frontend/index.html');
exit;
