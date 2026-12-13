<?php
// notifications.php - API Notification Center milik pengguna yang login
//
// Alamat: backend/api/notifications.php
//   POST ?action=sync       -> membuat/menyinkronkan notifikasi dari tugas & jadwal
//   GET                     -> daftar notifikasi (terbaru dulu) + jumlah belum dibaca
//   PUT  (JSON id, is_read) -> menandai satu notifikasi dibaca / belum dibaca
//   POST ?action=read_all   -> menandai semua notifikasi sebagai dibaca
//   DELETE ?id=...          -> menghapus (soft delete) satu notifikasi
//
// Pembuatan notifikasi dilakukan di server dengan dedupe_key unik per
// pengguna, jadi Smart Reminder (reminder.js) tidak membuat salinan ganda.
// Hapus memakai is_deleted agar sinkron berikutnya tidak menghidupkan lagi
// notifikasi yang sudah dihapus. Semua query dibatasi user_id dari session.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('API Notifikasi');

header('Content-Type: application/json; charset=utf-8');

// Mengirim jawaban JSON dengan kode status tertentu.
function sendJson($status, $data)
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Membaca body request sebagai JSON (dipakai PUT).
function readJsonBody()
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

// Label waktu pengingat (sama dengan pilihan di formulir tugas/jadwal).
function reminderText($minutes)
{
    $labels = [0 => 'tepat saat mulai/deadline', 15 => '15 menit sebelumnya', 30 => '30 menit sebelumnya', 60 => '1 jam sebelumnya', 1440 => '1 hari sebelumnya'];
    return $labels[(int) $minutes] ?? 'sebelumnya';
}

// Menyisipkan satu notifikasi (dilewati bila dedupe_key sudah ada).
// Mengembalikan 1 bila baris baru dibuat, 0 bila sudah pernah dibuat.
function addNotification($pdo, $userId, $type, $title, $message, $relatedType, $relatedId, $scheduledFor, $dedupeKey)
{
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO notifications
            (user_id, type, title, message, related_type, related_id, scheduled_for, dedupe_key)
         VALUES (:user_id, :type, :title, :message, :related_type, :related_id, :scheduled_for, :dedupe_key)'
    );
    $stmt->execute([
        'user_id' => $userId, 'type' => $type, 'title' => $title, 'message' => $message,
        'related_type' => $relatedType, 'related_id' => $relatedId,
        'scheduled_for' => $scheduledFor, 'dedupe_key' => $dedupeKey,
    ]);
    return $stmt->rowCount();
}

// Menyelaraskan notifikasi dari tugas & jadwal pengguna ini.
// Tugas: pengingat sebelum deadline (pukul 09:00 dikurangi reminder) dan
// notifikasi terlambat. Jadwal: pengingat sebelum mulai. Jadwal tugas tidak
// dibuat dari tugas berulang secara terpisah karena setiap kemunculan
// adalah baris tasks sendiri. Mengembalikan jumlah notifikasi baru.
function syncNotifications($pdo, $userId)
{
    $generated = 0;
    $today = date('Y-m-d');

    $stmt = $pdo->prepare("SELECT id, name, due_date, reminder_minutes FROM tasks WHERE user_id = :user_id AND status <> 'Completed' AND due_date IS NOT NULL");
    $stmt->execute(['user_id' => $userId]);
    foreach ($stmt->fetchAll() as $task) {
        $deadline = new DateTime($task['due_date'] . ' 09:00:00');
        if ($task['reminder_minutes'] !== null) {
            $when = (clone $deadline)->modify('-' . (int) $task['reminder_minutes'] . ' minutes');
            $generated += addNotification($pdo, $userId, 'deadline', $task['name'],
                'Tugas "' . $task['name'] . '" mendekati deadline pada ' . $task['due_date'] . '. Pengingat ' . reminderText($task['reminder_minutes']) . '.',
                'task', (int) $task['id'], $when->format('Y-m-d H:i:s'),
                'task-' . $task['id'] . '-' . $task['due_date'] . '-reminder');
        }
        if ($task['due_date'] < $today) {
            $generated += addNotification($pdo, $userId, 'overdue', $task['name'],
                'Tugas "' . $task['name'] . '" sudah melewati deadline ' . $task['due_date'] . '. Segera selesaikan ya.',
                'task', (int) $task['id'], $deadline->format('Y-m-d H:i:s'),
                'task-' . $task['id'] . '-' . $task['due_date'] . '-overdue');
        }
    }

    $stmt = $pdo->prepare('SELECT id, title, schedule_date, schedule_time, reminder_minutes FROM schedules WHERE user_id = :user_id AND reminder_minutes IS NOT NULL');
    $stmt->execute(['user_id' => $userId]);
    foreach ($stmt->fetchAll() as $schedule) {
        $time = $schedule['schedule_time'] ? substr($schedule['schedule_time'], 0, 8) : '09:00:00';
        $start = new DateTime($schedule['schedule_date'] . ' ' . $time);
        $when = (clone $start)->modify('-' . (int) $schedule['reminder_minutes'] . ' minutes');
        $generated += addNotification($pdo, $userId, 'schedule', $schedule['title'],
            'Jadwal "' . $schedule['title'] . '" akan berlangsung pada ' . $schedule['schedule_date'] . ' pukul ' . substr($time, 0, 5) . '. Pengingat ' . reminderText($schedule['reminder_minutes']) . '.',
            'schedule', (int) $schedule['id'], $when->format('Y-m-d H:i:s'),
            'schedule-' . $schedule['id'] . '-' . $schedule['schedule_date'] . '-' . $time);
    }

    // Notifikasi milik tugas yang sudah selesai / jadwal & tugas yang sudah
    // dihapus tidak perlu tampil lagi. Nama parameter dibuat berbeda-beda
    // karena PDO native prepare tidak mengizinkan placeholder dipakai ulang.
    $pdo->prepare(
        "DELETE n FROM notifications n
         LEFT JOIN tasks t ON n.related_type = 'task' AND t.id = n.related_id AND t.user_id = n.user_id
         WHERE n.user_id = :uid_tasks AND n.related_type = 'task' AND (t.id IS NULL OR t.status = 'Completed')"
    )->execute(['uid_tasks' => $userId]);

    $pdo->prepare(
        "DELETE n FROM notifications n
         LEFT JOIN schedules s ON n.related_type = 'schedule' AND s.id = n.related_id AND s.user_id = n.user_id
         WHERE n.user_id = :uid_schedules AND n.related_type = 'schedule' AND s.id IS NULL"
    )->execute(['uid_schedules' => $userId]);

    return $generated;
}

// Menghitung notifikasi yang belum dibaca dan belum dihapus.
function unreadCount($pdo, $userId)
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_deleted = 0 AND is_read = 0');
    $stmt->execute(['user_id' => $userId]);
    return (int) $stmt->fetchColumn();
}

// Mengubah baris notifikasi menjadi format yang dipakai JavaScript frontend.
function notificationToArray($row)
{
    return [
        'id' => (int) $row['id'],
        'type' => $row['type'],
        'title' => $row['title'],
        'message' => $row['message'],
        'related_type' => $row['related_type'],
        'related_id' => (int) $row['related_id'],
        'scheduled_for' => $row['scheduled_for'],
        'is_read' => (bool) $row['is_read'],
        'created_at' => $row['created_at'],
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
    if ($method === 'POST' && $action === 'sync') {
        $generated = syncNotifications($pdo, $user['id']);
        sendJson(200, ['success' => true, 'generated' => $generated, 'unread' => unreadCount($pdo, $user['id'])]);

    } elseif ($method === 'POST' && $action === 'read_all') {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :user_id AND is_deleted = 0 AND is_read = 0');
        $stmt->execute(['user_id' => $user['id']]);
        sendJson(200, ['success' => true, 'message' => 'Semua notifikasi ditandai sudah dibaca.', 'unread' => 0]);

    } elseif ($method === 'GET') {
        syncNotifications($pdo, $user['id']); // Pastikan daftar selalu mutakhir.
        $stmt = $pdo->prepare(
            'SELECT * FROM notifications
             WHERE user_id = :user_id AND is_deleted = 0
             ORDER BY scheduled_for DESC, id DESC LIMIT 100'
        );
        $stmt->execute(['user_id' => $user['id']]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) $result[] = notificationToArray($row);
        sendJson(200, ['success' => true, 'data' => $result, 'unread' => unreadCount($pdo, $user['id'])]);

    } elseif ($method === 'PUT') {
        // Menandai satu notifikasi. Body JSON: id, is_read (true/1 atau false/0).
        $data = readJsonBody();
        $id = requestId($data);
        $isRead = $data['is_read'] ?? null;
        if (!is_bool($isRead) && !is_int($isRead)) {
            sendJson(400, ['success' => false, 'error' => 'Status dibaca tidak valid.']);
        }
        $stmt = $pdo->prepare('SELECT id FROM notifications WHERE id = :id AND user_id = :user_id AND is_deleted = 0');
        $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
        if (!$stmt->fetch()) sendJson(404, ['success' => false, 'error' => 'Notifikasi tidak ditemukan.']);

        $stmt = $pdo->prepare('UPDATE notifications SET is_read = :is_read WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['is_read' => ($isRead === true || $isRead === 1) ? 1 : 0, 'id' => $id, 'user_id' => $user['id']]);
        sendJson(200, ['success' => true, 'unread' => unreadCount($pdo, $user['id'])]);

    } elseif ($method === 'DELETE') {
        // Soft delete: baris tetap ada (is_deleted=1) sebagai penanda dedupe.
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id FROM notifications WHERE id = :id AND user_id = :user_id AND is_deleted = 0');
        $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
        if ($id <= 0 || !$stmt->fetch()) sendJson(404, ['success' => false, 'error' => 'Notifikasi tidak ditemukan.']);

        $stmt = $pdo->prepare('UPDATE notifications SET is_deleted = 1 WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
        sendJson(200, ['success' => true, 'message' => 'Notifikasi berhasil dihapus.', 'unread' => unreadCount($pdo, $user['id'])]);

    } else {
        sendJson(405, ['success' => false, 'error' => 'Metode atau aksi tidak digunakan.']);
    }
} catch (PDOException $e) {
    logError('API Notifikasi', $e);
    sendJson(500, ['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
}
