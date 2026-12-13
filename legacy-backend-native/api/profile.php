<?php
// profile.php - API Pengelolaan Profil milik pengguna yang sedang login
//
// Alamat: backend/api/profile.php
//   GET                      -> menampilkan profil (nama, email, kategori, foto, tanggal daftar)
//   PUT  (JSON)              -> mengubah nama dan email (email harus unik)
//   POST ?action=password    -> mengubah kata sandi (wajib kata sandi lama)
//   POST ?action=photo       -> mengunggah foto profil (multipart: field "photo")
//   POST ?action=remove_photo-> menghapus foto profil
//
// Semua data hanya milik pengguna di session (user_id), query selalu dibatasi.
// Foto hanya boleh gambar JPG/PNG/WebP maksimal 2 MB, diperiksa dengan
// getimagesize() di server, lalu disimpan dengan nama acak.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('API Profil');

header('Content-Type: application/json; charset=utf-8');

// Mengirim jawaban JSON dengan kode status tertentu.
function sendJson($status, $data)
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Membaca body request sebagai JSON (dipakai PUT dan ganti kata sandi).
function readJsonBody()
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

// Folder tempat foto profil disimpan (bisa dibuka langsung oleh browser).
function photoDirectory()
{
    return __DIR__ . '/../../frontend/uploads/profiles';
}

// Mengambil profil dari database; null bila tidak ditemukan.
function findProfile($pdo, $userId)
{
    $stmt = $pdo->prepare('SELECT id, name, email, category, photo_path, created_at FROM users WHERE id = :id');
    $stmt->execute(['id' => $userId]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

// Mengubah baris profil menjadi format yang dipakai JavaScript frontend.
function profileToArray($row)
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'email' => $row['email'],
        'category' => $row['category'],
        'photo_path' => $row['photo_path'] ?? '',
        'created_at' => $row['created_at'] ?? '',
    ];
}

// Harus login dulu (status login ada di PHP Session).
$user = currentUser();
if ($user === null) {
    sendJson(401, ['success' => false, 'error' => 'Anda harus login terlebih dahulu.']);
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$pdo = getConnection();

try {
    if ($method === 'GET') {
        // Tampilkan profil pengguna yang sedang login.
        $profile = findProfile($pdo, $user['id']);
        if ($profile === null) sendJson(404, ['success' => false, 'error' => 'Profil tidak ditemukan.']);
        sendJson(200, ['success' => true, 'data' => profileToArray($profile)]);

    } elseif ($method === 'PUT') {
        // Ubah nama dan email. Body JSON: name, email.
        $data = readJsonBody();
        $name = cleanTextValue($data, 'name', 100);
        if ($name === null || $name === '') sendJson(400, ['success' => false, 'error' => 'Nama wajib diisi (maksimal 100 karakter).']);

        $emailRaw = $data['email'] ?? '';
        if (!is_string($emailRaw)) sendJson(400, ['success' => false, 'error' => 'Email tidak valid.']);
        $email = strtolower(trim($emailRaw));
        if (!isValidEmail($email)) sendJson(400, ['success' => false, 'error' => 'Format email tidak valid.']);

        // Email tidak boleh dipakai akun lain.
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id <> :id');
        $stmt->execute(['email' => $email, 'id' => $user['id']]);
        if ($stmt->fetch()) sendJson(409, ['success' => false, 'error' => 'Email sudah dipakai akun lain.']);

        $stmt = $pdo->prepare('UPDATE users SET name = :name, email = :email WHERE id = :id');
        $stmt->execute(['name' => $name, 'email' => $email, 'id' => $user['id']]);

        $profile = findProfile($pdo, $user['id']);
        updateCurrentUserSession($profile['name'], $profile['email'], $profile['category'], $profile['photo_path'] ?? '');
        sendJson(200, ['success' => true, 'message' => 'Profil berhasil diperbarui.', 'data' => profileToArray($profile)]);

    } elseif ($method === 'POST' && $action === 'password') {
        // Ganti kata sandi: wajib membuktikan kata sandi lama dulu.
        // Body JSON: old_password, new_password, confirm_password.
        $data = readJsonBody();
        $oldPassword = $data['old_password'] ?? '';
        $newPassword = $data['new_password'] ?? '';
        $confirmPassword = $data['confirm_password'] ?? '';
        if (!is_string($oldPassword) || !is_string($newPassword) || !is_string($confirmPassword)) {
            sendJson(400, ['success' => false, 'error' => 'Data yang dikirim tidak valid.']);
        }
        if ($oldPassword === '' || $newPassword === '') {
            sendJson(400, ['success' => false, 'error' => 'Kata sandi lama dan baru wajib diisi.']);
        }
        if (!isValidNewPassword($newPassword)) {
            sendJson(400, ['success' => false, 'error' => strlen($newPassword) < 6 ? 'Kata sandi baru minimal 6 karakter.' : 'Kata sandi baru maksimal 72 karakter.']);
        }
        if ($newPassword !== $confirmPassword) {
            sendJson(400, ['success' => false, 'error' => 'Konfirmasi kata sandi baru tidak sama.']);
        }

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
        $stmt->execute(['id' => $user['id']]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($oldPassword, $row['password_hash'])) {
            sendJson(401, ['success' => false, 'error' => 'Kata sandi lama salah.']);
        }
        if (password_verify($newPassword, $row['password_hash'])) {
            sendJson(400, ['success' => false, 'error' => 'Kata sandi baru tidak boleh sama dengan yang lama.']);
        }

        $stmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $stmt->execute(['hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $user['id']]);
        sendJson(200, ['success' => true, 'message' => 'Kata sandi berhasil diubah.']);

    } elseif ($method === 'POST' && $action === 'photo') {
        // Unggah foto profil (multipart/form-data, field bernama "photo").
        if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
            sendJson(400, ['success' => false, 'error' => 'Belum ada berkas foto yang dikirim.']);
        }
        $file = $_FILES['photo'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            sendJson(400, ['success' => false, 'error' => 'Berkas foto gagal diunggah.']);
        }
        // Batas ukuran 2 MB.
        if (($file['size'] ?? 0) <= 0 || $file['size'] > 2000000) {
            sendJson(400, ['success' => false, 'error' => 'Ukuran foto maksimal 2 MB.']);
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            sendJson(400, ['success' => false, 'error' => 'Berkas foto tidak valid.']);
        }
        // Jenis gambar diperiksa dari isi berkas (bukan nama/ekstensi kiriman).
        $imageInfo = @getimagesize($file['tmp_name']);
        $allowedTypes = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp'];
        if ($imageInfo === false || !isset($allowedTypes[$imageInfo['mime']])) {
            sendJson(400, ['success' => false, 'error' => 'Foto harus berformat JPG, PNG, atau WebP.']);
        }

        $directory = photoDirectory();
        if (!is_dir($directory)) mkdir($directory, 0775, true);

        // Nama berkas acak supaya tidak bentrok dan sulit ditebak pengguna lain.
        $newName = 'profile-' . $user['id'] . '-' . bin2hex(random_bytes(8)) . $allowedTypes[$imageInfo['mime']];
        if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $newName)) {
            sendJson(500, ['success' => false, 'error' => 'Foto gagal disimpan. Silakan coba lagi.']);
        }

        $profile = findProfile($pdo, $user['id']);
        $oldName = $profile['photo_path'] ?? '';
        $stmt = $pdo->prepare('UPDATE users SET photo_path = :photo WHERE id = :id');
        $stmt->execute(['photo' => $newName, 'id' => $user['id']]);

        // Foto lama (milik pengguna ini) dihapus agar folder tidak menumpuk.
        if ($oldName !== '' && $oldName !== $newName && is_file($directory . '/' . basename($oldName))) {
            unlink($directory . '/' . basename($oldName));
        }

        $profile = findProfile($pdo, $user['id']);
        updateCurrentUserSession($profile['name'], $profile['email'], $profile['category'], $newName);
        sendJson(200, ['success' => true, 'message' => 'Foto profil berhasil diperbarui.', 'data' => profileToArray($profile)]);

    } elseif ($method === 'POST' && $action === 'remove_photo') {
        // Hapus foto profil pengguna ini.
        $profile = findProfile($pdo, $user['id']);
        $oldName = $profile['photo_path'] ?? '';
        $stmt = $pdo->prepare('UPDATE users SET photo_path = NULL WHERE id = :id');
        $stmt->execute(['id' => $user['id']]);
        if ($oldName !== '' && is_file(photoDirectory() . '/' . basename($oldName))) {
            unlink(photoDirectory() . '/' . basename($oldName));
        }
        $profile = findProfile($pdo, $user['id']);
        updateCurrentUserSession($profile['name'], $profile['email'], $profile['category'], '');
        sendJson(200, ['success' => true, 'message' => 'Foto profil berhasil dihapus.', 'data' => profileToArray($profile)]);

    } else {
        sendJson(405, ['success' => false, 'error' => 'Metode atau aksi tidak digunakan.']);
    }
} catch (PDOException $e) {
    logError('API Profil', $e);
    sendJson(500, ['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
}
