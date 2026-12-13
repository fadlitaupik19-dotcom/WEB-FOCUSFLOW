<?php
// schedules.php - API CRUD jadwal milik pengguna yang sedang login
//
// Alamat: backend/api/schedules.php
//   GET    -> menampilkan semua jadwal milik pengguna (urut tanggal & jam)
//   POST   -> menambah jadwal baru            (body JSON: title, category, description, date, time)
//   PUT    -> mengubah jadwal                 (body JSON: id, title, category, description, date, time)
//   DELETE -> menghapus jadwal                (?id=...)
// Setiap query selalu dibatasi user_id dari session, jadi pengguna hanya
// bisa mengelola jadwal miliknya sendiri.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('API Jadwal');

header('Content-Type: application/json; charset=utf-8');

$CATEGORIES = ['Pelajaran', 'Kegiatan', 'Tugas', 'Pribadi', 'Lainnya'];

// Mengirim jawaban JSON dengan kode status tertentu.
function sendJson($status, $data)
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Membaca body request sebagai JSON (dipakai POST dan PUT).
function readJsonBody()
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

// isValidDate(), isValidTime(), dan pembantu validasi lain ada di config/validation.php.

// Mengubah baris database menjadi format yang dipakai JavaScript frontend.
function scheduleToArray($row)
{
    return [
        'id' => (int) $row['id'],
        'title' => $row['title'],
        'category' => $row['category'] ?? '',
        'description' => $row['description'] ?? '',
        'date' => $row['schedule_date'],
        'time' => $row['schedule_time'] ? substr($row['schedule_time'], 0, 5) : '',
        'reminder_minutes' => isset($row['reminder_minutes']) && $row['reminder_minutes'] !== null ? (int) $row['reminder_minutes'] : null,
    ];
}

// Mengambil satu jadwal, hanya bila jadwal itu milik pengguna ini.
function findOwnedSchedule($pdo, $id, $userId)
{
    $stmt = $pdo->prepare('SELECT * FROM schedules WHERE id = :id AND user_id = :user_id');
    $stmt->execute(['id' => $id, 'user_id' => $userId]);
    return $stmt->fetch();
}

// Memvalidasi data jadwal dari body JSON; mengembalikan pesan error atau null.
// Semua aturan dicek di server: nama tidak kosong, kategori dari daftar yang
// diizinkan, tanggal dan jam berformat valid, tipe data harus string.
function validateSchedule($data)
{
    global $CATEGORIES;

    $title = cleanTextValue($data, 'title', 255);
    if ($title === null) return 'Nama kegiatan tidak valid (maksimal 255 karakter).';
    if ($title === '') return 'Nama kegiatan wajib diisi.';

    if (!isValidDate($data['date'] ?? '')) return 'Tanggal tidak valid (format YYYY-MM-DD).';

    $time = $data['time'] ?? '';
    if ($time === null) $time = '';
    if (!is_string($time) || ($time !== '' && !isValidTime($time))) {
        return 'Jam tidak valid (format JJ:MM).';
    }

    $category = cleanTextValue($data, 'category', 100);
    if ($category === null || ($category !== '' && !in_array($category, $CATEGORIES, true))) {
        return 'Kategori jadwal tidak valid.';
    }

    if (cleanTextValue($data, 'description', 1000) === null) {
        return 'Deskripsi tidak valid (maksimal 1000 karakter).';
    }

    // Waktu pengingat harus salah satu pilihan yang diizinkan.
    list(, $reminderOk) = cleanReminderMinutes($data);
    if (!$reminderOk) return 'Waktu pengingat tidak valid.';
    return null;
}

// Mengambil nilai jadwal yang sudah tervalidasi dari body JSON.
function scheduleValues($data)
{
    $time = $data['time'] ?? '';
    list($reminderMinutes) = cleanReminderMinutes($data);
    return [
        'title' => cleanTextValue($data, 'title', 255) ?? '',
        'category' => cleanTextValue($data, 'category', 100) ?? '',
        'description' => cleanTextValue($data, 'description', 1000) ?? '',
        'date' => $data['date'],
        'time' => ($time !== '' && $time !== null) ? $time : null,
        'reminder_minutes' => $reminderMinutes,
    ];
}

// Harus login dulu (status login ada di PHP Session).
$user = currentUser();
if ($user === null) {
    sendJson(401, ['success' => false, 'error' => 'Anda harus login terlebih dahulu.']);
}

$method = $_SERVER['REQUEST_METHOD'];
$pdo = getConnection();

try {
    if ($method === 'GET') {
        // READ: tampilkan jadwal milik pengguna ini saja.
        $stmt = $pdo->prepare(
            'SELECT * FROM schedules WHERE user_id = :user_id
             ORDER BY schedule_date ASC, schedule_time ASC'
        );
        $stmt->execute(['user_id' => $user['id']]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = scheduleToArray($row);
        }
        sendJson(200, ['success' => true, 'data' => $result]);

    } elseif ($method === 'POST') {
        // CREATE: tambah jadwal baru milik pengguna ini.
        $data = readJsonBody();
        if ($error = validateSchedule($data)) {
            sendJson(400, ['success' => false, 'error' => $error]);
        }
        $stmt = $pdo->prepare(
            'INSERT INTO schedules (user_id, title, category, description, schedule_date, schedule_time, reminder_minutes)
             VALUES (:user_id, :title, :category, :description, :date, :time, :reminder_minutes)'
        );
        $stmt->execute(['user_id' => $user['id']] + scheduleValues($data));
        sendJson(201, ['success' => true, 'data' => scheduleToArray(findOwnedSchedule($pdo, $pdo->lastInsertId(), $user['id']))]);

    } elseif ($method === 'PUT') {
        // UPDATE: ubah jadwal, hanya bila jadwal itu milik pengguna ini.
        $data = readJsonBody();
        $id = requestId($data);
        if ($id <= 0 || !findOwnedSchedule($pdo, $id, $user['id'])) {
            sendJson(404, ['success' => false, 'error' => 'Jadwal tidak ditemukan.']);
        }
        if ($error = validateSchedule($data)) {
            sendJson(400, ['success' => false, 'error' => $error]);
        }
        $stmt = $pdo->prepare(
            'UPDATE schedules
             SET title = :title, category = :category, description = :description,
                 schedule_date = :date, schedule_time = :time, reminder_minutes = :reminder_minutes
             WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute(scheduleValues($data) + ['id' => $id, 'user_id' => $user['id']]);
        sendJson(200, ['success' => true, 'data' => scheduleToArray(findOwnedSchedule($pdo, $id, $user['id']))]);

    } elseif ($method === 'DELETE') {
        // DELETE: hapus jadwal, hanya milik pengguna ini.
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0 || !findOwnedSchedule($pdo, $id, $user['id'])) {
            sendJson(404, ['success' => false, 'error' => 'Jadwal tidak ditemukan.']);
        }
        $stmt = $pdo->prepare('DELETE FROM schedules WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
        sendJson(200, ['success' => true, 'message' => 'Jadwal berhasil dihapus.']);

    } else {
        sendJson(405, ['success' => false, 'error' => 'Metode tidak digunakan.']);
    }
} catch (PDOException $e) {
    logError('API Jadwal', $e);
    sendJson(500, ['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
}
