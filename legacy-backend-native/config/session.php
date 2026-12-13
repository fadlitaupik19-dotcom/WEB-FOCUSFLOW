<?php
// session.php - Pengaturan dan bantuan PHP Session FocusFlow
//
// Semua file PHP yang butuh session cukup memanggil file ini:
//   require_once __DIR__ . '/../config/session.php';
//   startSession();
//
// Pengaturan keamanan session:
//   - cookie hanya untuk JavaScript tidak bisa membaca (HttpOnly)
//   - cookie hanya dikirim bersama SAME SITE (Lax) untuk mencegah CSRF dasar
//   - mode ketat: session id dari pengunjung yang tidak dikenal ditolak
//   - cookie memakai Secure bila situs dibuka lewat HTTPS

// Memulai session bila belum dimulai (aman dipanggil berkali-kali).
function startSession()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_name('FOCUSFLOWSESSID');
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => $isHttps,
        'use_only_cookies' => true,
        'use_strict_mode' => true,
    ]);
}

// Menyimpan data pengguna ke session setelah login berhasil.
// Session id dibuat baru (regenerate) agar tidak bisa dibajak dari sebelum login.
function loginUser($user)
{
    startSession();
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['name'] = $user['name'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['category'] = $user['category'];
    $_SESSION['photo_path'] = $user['photo_path'] ?? '';
}

// Menghapus seluruh data session saat logout:
// 1) kosongkan $_SESSION, 2) hapus cookie session di browser, 3) hancurkan session di server.
function logoutUser()
{
    startSession();

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    session_destroy();
}

// Mengambil data pengguna yang sedang login dari session (null bila belum login).
function currentUser()
{
    startSession();

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    return [
        'id' => $_SESSION['user_id'],
        'name' => $_SESSION['name'] ?? '',
        'email' => $_SESSION['email'] ?? '',
        'category' => $_SESSION['category'] ?? '',
        'photo_path' => $_SESSION['photo_path'] ?? '',
    ];
}

// Memperbarui data pengguna di session setelah profil diubah dari halaman Profil.
function updateCurrentUserSession($name, $email, $category, $photoPath)
{
    startSession();
    if (empty($_SESSION['user_id'])) return;
    $_SESSION['name'] = $name;
    $_SESSION['email'] = $email;
    $_SESSION['category'] = $category;
    $_SESSION['photo_path'] = $photoPath;
}

// Benar bila ada pengguna yang sedang login.
function isLoggedIn()
{
    return currentUser() !== null;
}

// Memaksa pengunjung login: bila belum login, alihkan ke halaman login.
// Dipakai halaman PHP yang hanya boleh dibuka pengguna yang sudah masuk.
function requireLogin($loginUrl = '../../frontend/login.html')
{
    if (!isLoggedIn()) {
        header('Location: ' . $loginUrl);
        exit;
    }
}
