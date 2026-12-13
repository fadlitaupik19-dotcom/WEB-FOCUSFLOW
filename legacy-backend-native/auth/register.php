<?php
// register.php - Mendaftarkan pengguna baru (POST dari form register.html)
//
// Alur: terima data form -> validasi di server -> cek email belum dipakai ->
// kata sandi di-hash dengan password_hash() -> simpan ke tabel users ->
// langsung login (session dibuat).
//
// Endpoint ini mendukung dua cara pemakaian:
//   1. Fetch API dari JavaScript (header Accept: application/json)
//      -> jawaban JSON {success, message/error, data: pengguna baru}
//   2. Submit form biasa tanpa JavaScript -> diarahkan (redirect) ke halaman.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('Registrasi');

// Pemanggil memakai JSON bila meminta Accept: application/json (Fetch API).
$wantsJson = strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;

// Menolak registrasi: JSON untuk Fetch API, redirect untuk submit form biasa.
function failRegister($status, $message)
{
    global $wantsJson;
    if ($wantsJson) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => $message]);
        exit;
    }
    header('Location: ../../frontend/register.html?error=' . urlencode($message));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    failRegister(400, 'Silakan isi formulir pendaftaran terlebih dahulu.');
}

$nameRaw = $_POST['name'] ?? '';
$emailRaw = $_POST['email'] ?? '';
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';
$category = $_POST['category'] ?? 'Pelajar';

// Semua field wajib berupa teks (input array/object ditolak).
if (!is_string($nameRaw) || !is_string($emailRaw) || !is_string($password)
    || !is_string($confirmPassword) || !is_string($category)) {
    failRegister(400, 'Data yang dikirim tidak valid.');
}

$name = trim($nameRaw);
$email = strtolower(trim($emailRaw));

// Validasi di sisi server (tidak hanya mengandalkan required/minlength di HTML).
if ($name === '') {
    failRegister(400, 'Nama wajib diisi.');
}
if (mb_strlen($name) > 100) {
    failRegister(400, 'Nama maksimal 100 karakter.');
}
if (!isValidEmail($email)) {
    failRegister(400, 'Format email tidak valid.');
}
if (!isValidNewPassword($password)) {
    failRegister(400, strlen($password) < 6
        ? 'Kata sandi minimal 6 karakter.'
        : 'Kata sandi maksimal 72 karakter.');
}
if ($password !== $confirmPassword) {
    failRegister(400, 'Konfirmasi kata sandi tidak sama.');
}
if (!in_array($category, ['Pelajar', 'Mahasiswa', 'Adult'], true)) {
    failRegister(400, 'Kategori pengguna tidak valid.');
}

$pdo = getConnection();

try {
    // Setiap email hanya boleh dipakai satu akun.
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email');
    $stmt->execute(['email' => $email]);
    if ($stmt->fetch()) {
        failRegister(409, 'Email sudah terdaftar. Silakan login.');
    }

    // Kata sandi TIDAK disimpan asli: disimpan sebagai hash dengan password_hash().
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, category)
         VALUES (:name, :email, :password_hash, :category)'
    );
    $stmt->execute([
        'name' => $name,
        'email' => $email,
        'password_hash' => $hash,
        'category' => $category,
    ]);

    $newUser = [
        'id' => (int) $pdo->lastInsertId(),
        'name' => $name,
        'email' => $email,
        'category' => $category,
    ];

    // Langsung login setelah berhasil daftar.
    loginUser($newUser);
} catch (PDOException $e) {
    logError('Registrasi', $e);
    failRegister(500, 'Registrasi gagal. Silakan coba lagi.');
}

if ($wantsJson) {
    http_response_code(201);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'message' => 'Registrasi berhasil.',
        'data' => $newUser,
    ]);
    exit;
}

header('Location: ../../frontend/index.html');
exit;
