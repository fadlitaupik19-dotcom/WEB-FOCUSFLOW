<?php
// focus.php - API sesi Mode Fokus milik pengguna yang sedang login
//
// Alamat: backend/api/focus.php
//   POST -> mencatat satu sesi fokus selesai (body JSON: minutes, date)
//   GET  -> menampilkan sesi fokus milik pengguna (terbaru dulu)
// Dipakai halaman Mode Fokus untuk menyimpan durasi ke tabel
// focus_sessions, lalu laporan mingguan menghitung totalnya dari database.
// Bila pengguna belum login, endpoint menjawab 401 seperti API lain.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('API Fokus');

header('Content-Type: application/json; charset=utf-8');

// Mengirim jawaban JSON dengan kode status tertentu.
function sendJson($status, $data)
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Harus login dulu (status login ada di PHP Session).
$user = currentUser();
if ($user === null) {
    sendJson(401, ['success' => false, 'error' => 'Anda harus login terlebih dahulu.']);
}

$method = $_SERVER['REQUEST_METHOD'];
$pdo = getConnection();

try {
    if ($method === 'POST') {
        // CREATE: simpan satu sesi fokus yang baru selesai.
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) $data = [];

        // Durasi sesi harus bilangan bulat 1-1440 menit (maksimal sehari).
        $minutes = $data['minutes'] ?? null;
        if (is_string($minutes) && preg_match('/^\d+$/', $minutes)) $minutes = (int) $minutes;
        if (!is_int($minutes) || $minutes < 1 || $minutes > 1440) {
            sendJson(400, ['success' => false, 'error' => 'Durasi sesi fokus tidak valid (1-1440 menit).']);
        }

        // Tanggal sesi: bila dikirim harus valid, bila tidak dipakai hari ini.
        $date = $data['date'] ?? date('Y-m-d');
        if (!isValidDate($date)) {
            sendJson(400, ['success' => false, 'error' => 'Tanggal sesi tidak valid (format YYYY-MM-DD).']);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO focus_sessions (user_id, minutes, session_date)
             VALUES (:user_id, :minutes, :session_date)'
        );
        $stmt->execute(['user_id' => $user['id'], 'minutes' => $minutes, 'session_date' => $date]);

        sendJson(201, ['success' => true, 'data' => [
            'id' => (int) $pdo->lastInsertId(),
            'minutes' => $minutes,
            'date' => $date,
        ]]);

    } elseif ($method === 'GET') {
        // READ: tampilkan sesi fokus milik pengguna ini saja.
        $stmt = $pdo->prepare(
            'SELECT id, minutes, session_date FROM focus_sessions
             WHERE user_id = :user_id ORDER BY session_date DESC, id DESC LIMIT 100'
        );
        $stmt->execute(['user_id' => $user['id']]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = [
                'id' => (int) $row['id'],
                'minutes' => (int) $row['minutes'],
                'date' => $row['session_date'],
            ];
        }
        sendJson(200, ['success' => true, 'data' => $result]);

    } else {
        sendJson(405, ['success' => false, 'error' => 'Metode tidak digunakan.']);
    }
} catch (PDOException $e) {
    logError('API Fokus', $e);
    sendJson(500, ['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
}
