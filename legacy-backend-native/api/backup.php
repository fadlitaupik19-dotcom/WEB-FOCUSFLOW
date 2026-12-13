<?php
// backup.php - Backup & restore data milik pengguna yang sedang login
//
// Alamat: backend/api/backup.php
//   GET                       -> mengunduh berkas JSON backup pengguna ini
//                                (tugas, jadwal, catatan, sesi fokus).
//                                Kata sandi TIDAK ikut di dalam berkas.
//   POST ?action=restore      -> memulihkan dari berkas backup yang diunggah
//                                (multipart, field "backup_file").
//
// Restore aman: berkas dicek dulu semuanya (JSON valid, struktur FocusFlow,
// batas ukuran & jumlah, tiap baris divalidasi dengan aturan yang sama seperti
// API biasa) sebelum database disentuh. Penggantian data dilakukan dalam satu
// transaksi, jadi berkas rusak tidak bisa merusak data yang ada. Nilai
// user_id di dalam berkas selalu diabaikan; data pasti masuk ke akun session.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('API Backup');

header('Content-Type: application/json; charset=utf-8');

// Mengirim jawaban JSON dengan kode status tertentu.
function sendJson($status, $data)
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Menolak berkas backup dengan pesan yang jelas (HTTP 400).
function invalidBackup($message)
{
    sendJson(400, ['success' => false, 'error' => 'Berkas backup tidak valid: ' . $message]);
}

// Bilangan bulat positif dari nilai JSON (int atau string angka), null bila bukan.
function positiveIntOrNull($value)
{
    if (is_int($value)) return $value > 0 ? $value : null;
    if (is_string($value) && preg_match('/^\d+$/', $value)) {
        $number = (int) $value;
        return $number > 0 ? $number : null;
    }
    return null;
}

// Teks opsional dari baris backup: '' bila kosong, gagal bila bukan teks / terlalu panjang.
function backupText($row, $key, $maxLength, $label)
{
    $value = cleanTextValue($row, $key, $maxLength);
    if ($value === null) invalidBackup($label . ' tidak valid atau terlalu panjang.');
    return $value;
}

// Kategori dari daftar yang diizinkan (validation.php); kosong menjadi null.
function backupCategory($row, $label)
{
    $value = $row['category'] ?? '';
    if ($value === null) return null;
    if (!is_string($value)) invalidBackup($label . ' kategorinya tidak valid.');
    $value = trim($value);
    if ($value === '') return null;
    if (!in_array($value, ALLOWED_CATEGORIES, true)) invalidBackup($label . ' kategorinya tidak dikenal.');
    return $value;
}

// Tanggal opsional YYYY-MM-DD; kosong menjadi null, format rusak ditolak.
function backupDate($row, $key, $label)
{
    $value = $row[$key] ?? '';
    if ($value === null || $value === '') return null;
    if (!is_string($value) || !isValidDate($value)) invalidBackup($label . ' tanggalnya tidak valid.');
    return $value;
}

// Memvalidasi & membersihkan semua baris backup menjadi data siap simpan.
// Berkas yang tidak lolos ditolak di sini, sebelum database diubah sama sekali.
function sanitizeBackupData($data)
{
    foreach (['tasks', 'schedules', 'notes', 'focus_sessions'] as $key) {
        if (!isset($data[$key]) || !is_array($data[$key])) invalidBackup('bagian ' . $key . ' tidak ditemukan.');
    }
    if (count($data['tasks']) > 1000 || count($data['schedules']) > 1000 || count($data['notes']) > 1000 || count($data['focus_sessions']) > 5000) {
        invalidBackup('jumlah data terlalu banyak.');
    }

    // ---- Tugas ----
    $tasks = [];
    $seenOldIds = [];
    foreach ($data['tasks'] as $index => $row) {
        $label = 'tugas ke-' . ($index + 1);
        if (!is_array($row)) invalidBackup($label . ' bukan objek data.');
        $name = backupText($row, 'name', 255, $label);
        if ($name === '') invalidBackup($label . ' tidak punya nama.');
        $description = backupText($row, 'description', 10000, $label);

        $priority = $row['priority'] ?? 'Sedang';
        if (!in_array($priority, ['Santai', 'Sedang', 'Penting'], true)) invalidBackup($label . ' prioritasnya tidak valid.');
        $status = $row['status'] ?? 'Pending';
        if (!in_array($status, ['Pending', 'In Progress', 'Completed'], true)) invalidBackup($label . ' statusnya tidak valid.');

        $dueDate = backupDate($row, 'due_date', $label);
        list($reminder, $reminderValid) = cleanReminderMinutes($row);
        if (!$reminderValid) invalidBackup($label . ' waktu pengingatnya tidak valid.');

        $recurrenceType = $row['recurrence_type'] ?? 'none';
        if (!in_array($recurrenceType, ['none', 'daily', 'weekly', 'monthly', 'custom'], true)) invalidBackup($label . ' pengulangannya tidak valid.');
        $recurrenceInterval = null;
        $recurrenceEnd = null;
        if ($recurrenceType !== 'none') {
            if ($dueDate === null) invalidBackup($label . ' berulang tetapi tidak punya tanggal mulai.');
            $recurrenceEnd = backupDate($row, 'recurrence_end_date', $label);
            if ($recurrenceEnd === null) invalidBackup($label . ' berulang tetapi tidak punya tanggal berakhir.');
            if ($recurrenceEnd < $dueDate) invalidBackup($label . ' tanggal berakhir pengulangan lebih awal dari tanggal mulai.');
            if ($recurrenceType === 'custom') {
                $recurrenceInterval = positiveIntOrNull($row['recurrence_interval'] ?? null);
                if ($recurrenceInterval === null || $recurrenceInterval > 365) invalidBackup($label . ' interval kustom harus 1-365 hari.');
            }
        }

        $oldId = isset($row['id']) ? positiveIntOrNull($row['id']) : null;
        if (isset($row['id']) && $oldId === null) invalidBackup($label . ' id lamanya tidak valid.');
        if ($oldId !== null && isset($seenOldIds[$oldId])) invalidBackup($label . ' id lamanya ganda.');
        if ($oldId !== null) $seenOldIds[$oldId] = true;

        $seriesOld = null;
        if (isset($row['series_id']) && $row['series_id'] !== null && $row['series_id'] !== '') {
            $seriesOld = positiveIntOrNull($row['series_id']);
            if ($seriesOld === null) invalidBackup($label . ' series_id lamanya tidak valid.');
        }

        $tasks[] = [
            'old_id' => $oldId, 'series_old' => $seriesOld,
            'name' => $name, 'category' => backupCategory($row, $label), 'description' => $description,
            'priority' => $priority, 'due_date' => $dueDate, 'status' => $status,
            'reminder_minutes' => $reminder, 'recurrence_type' => $recurrenceType,
            'recurrence_interval' => $recurrenceInterval, 'recurrence_end_date' => $recurrenceEnd,
        ];
    }

    // ---- Jadwal ----
    $schedules = [];
    foreach ($data['schedules'] as $index => $row) {
        $label = 'jadwal ke-' . ($index + 1);
        if (!is_array($row)) invalidBackup($label . ' bukan objek data.');
        $title = backupText($row, 'title', 255, $label);
        if ($title === '') invalidBackup($label . ' tidak punya judul.');
        $scheduleDate = backupDate($row, 'schedule_date', $label);
        if ($scheduleDate === null) invalidBackup($label . ' tidak punya tanggal.');
        $time = $row['schedule_time'] ?? '';
        if ($time === null || $time === '') $time = null;
        elseif (!is_string($time) || !isValidTime($time)) invalidBackup($label . ' jamnya tidak valid.');
        else $time = substr($time, 0, 8);
        list($reminder, $reminderValid) = cleanReminderMinutes($row);
        if (!$reminderValid) invalidBackup($label . ' waktu pengingatnya tidak valid.');
        $schedules[] = [
            'title' => $title, 'category' => backupCategory($row, $label),
            'description' => backupText($row, 'description', 10000, $label),
            'schedule_date' => $scheduleDate, 'schedule_time' => $time, 'reminder_minutes' => $reminder,
        ];
    }

    // ---- Catatan ----
    $notes = [];
    foreach ($data['notes'] as $index => $row) {
        $label = 'catatan ke-' . ($index + 1);
        if (!is_array($row)) invalidBackup($label . ' bukan objek data.');
        $content = backupText($row, 'content', 10000, $label);
        if ($content === '') invalidBackup($label . ' tidak punya isi.');
        $notes[] = ['title' => backupText($row, 'title', 255, $label), 'content' => $content];
    }

    // ---- Sesi fokus ----
    $sessions = [];
    foreach ($data['focus_sessions'] as $index => $row) {
        $label = 'sesi fokus ke-' . ($index + 1);
        if (!is_array($row)) invalidBackup($label . ' bukan objek data.');
        $minutes = positiveIntOrNull($row['minutes'] ?? null);
        if ($minutes === null || $minutes > 1440) invalidBackup($label . ' durasinya tidak valid.');
        $sessionDate = backupDate($row, 'session_date', $label);
        if ($sessionDate === null) invalidBackup($label . ' tidak punya tanggal.');
        $sessions[] = ['minutes' => $minutes, 'session_date' => $sessionDate];
    }

    return ['tasks' => $tasks, 'schedules' => $schedules, 'notes' => $notes, 'focus_sessions' => $sessions];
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
        // Unduh backup JSON milik pengguna ini saja (tanpa kata sandi).
        $stmt = $pdo->prepare('SELECT id, name, email, category, created_at FROM users WHERE id = :id');
        $stmt->execute(['id' => $user['id']]);
        $owner = $stmt->fetch();

        $collect = function ($sql) use ($pdo, $user) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['user_id' => $user['id']]);
            return $stmt->fetchAll();
        };

        $payload = [
            'app' => 'FocusFlow',
            'version' => 1,
            'exported_at' => date('c'),
            'user' => $owner,
            'data' => [
                'tasks' => $collect('SELECT id, name, category, description, priority, due_date, status, reminder_minutes, recurrence_type, recurrence_interval, recurrence_end_date, series_id, created_at, updated_at FROM tasks WHERE user_id = :user_id ORDER BY id ASC'),
                'schedules' => $collect('SELECT id, title, category, description, schedule_date, schedule_time, reminder_minutes, created_at, updated_at FROM schedules WHERE user_id = :user_id ORDER BY id ASC'),
                'notes' => $collect('SELECT id, title, content, created_at, updated_at FROM notes WHERE user_id = :user_id ORDER BY id ASC'),
                'focus_sessions' => $collect('SELECT id, minutes, session_date, created_at FROM focus_sessions WHERE user_id = :user_id ORDER BY id ASC'),
            ],
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) sendJson(500, ['success' => false, 'error' => 'Backup gagal dibuat. Silakan coba lagi nanti.']);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="focusflow-backup-' . date('Ymd-His') . '.json"');
        header('Content-Length: ' . strlen($json));
        echo $json;
        exit;
    }

    if ($method === 'POST' && $action === 'restore') {
        // Unggahan berkas backup: wajib ada, <= 5 MB, dan terbaca sebagai JSON.
        $file = $_FILES['backup_file'] ?? ($_FILES['file'] ?? null);
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            invalidBackup('berkas backup belum diunggah atau gagal diunggah.');
        }
        if (($file['size'] ?? 0) <= 0 || $file['size'] > 5242880) {
            invalidBackup('ukuran berkas harus 1 byte - 5 MB.');
        }
        if (!is_uploaded_file($file['tmp_name'])) invalidBackup('berkas unggahan tidak valid.');

        $raw = file_get_contents($file['tmp_name']);
        $payload = $raw === false ? null : json_decode($raw, true);
        if (!is_array($payload)) invalidBackup('isi berkas bukan JSON yang valid.');
        if (($payload['app'] ?? '') !== 'FocusFlow' || (int) ($payload['version'] ?? 0) !== 1) {
            invalidBackup('berkas bukan backup FocusFlow versi 1.');
        }
        if (!isset($payload['data']) || !is_array($payload['data'])) invalidBackup('bagian data tidak ditemukan.');

        // Semua baris divalidasi dulu; database belum disentuh sama sekali.
        $clean = sanitizeBackupData($payload['data']);

        // Ganti seluruh data pengguna ini dalam satu transaksi.
        $pdo->beginTransaction();

        $pdo->prepare('DELETE FROM notifications WHERE user_id = :user_id')->execute(['user_id' => $user['id']]);
        $pdo->prepare('DELETE FROM tasks WHERE user_id = :user_id')->execute(['user_id' => $user['id']]);
        $pdo->prepare('DELETE FROM schedules WHERE user_id = :user_id')->execute(['user_id' => $user['id']]);
        $pdo->prepare('DELETE FROM notes WHERE user_id = :user_id')->execute(['user_id' => $user['id']]);
        $pdo->prepare('DELETE FROM focus_sessions WHERE user_id = :user_id')->execute(['user_id' => $user['id']]);

        $insertTask = $pdo->prepare(
            'INSERT INTO tasks (user_id, name, category, description, priority, due_date, status, reminder_minutes, recurrence_type, recurrence_interval, recurrence_end_date, series_id)
             VALUES (:user_id, :name, :category, :description, :priority, :due_date, :status, :reminder_minutes, :recurrence_type, :recurrence_interval, :recurrence_end_date, NULL)'
        );
        $idMap = [];
        foreach ($clean['tasks'] as $task) {
            $insertTask->execute([
                'user_id' => $user['id'], 'name' => $task['name'], 'category' => $task['category'],
                'description' => $task['description'], 'priority' => $task['priority'], 'due_date' => $task['due_date'],
                'status' => $task['status'], 'reminder_minutes' => $task['reminder_minutes'],
                'recurrence_type' => $task['recurrence_type'], 'recurrence_interval' => $task['recurrence_interval'],
                'recurrence_end_date' => $task['recurrence_end_date'],
            ]);
            if ($task['old_id'] !== null) $idMap[$task['old_id']] = (int) $pdo->lastInsertId();
        }
        // Hubungkan kembali rangkaian berulang memakai id baru.
        $updateSeries = $pdo->prepare('UPDATE tasks SET series_id = :new_series WHERE id = :id AND user_id = :user_id');
        foreach ($clean['tasks'] as $task) {
            if ($task['series_old'] !== null && isset($idMap[$task['series_old']]) && $task['old_id'] !== null) {
                $updateSeries->execute(['new_series' => $idMap[$task['series_old']], 'id' => $idMap[$task['old_id']], 'user_id' => $user['id']]);
            }
        }

        $insertSchedule = $pdo->prepare(
            'INSERT INTO schedules (user_id, title, category, description, schedule_date, schedule_time, reminder_minutes)
             VALUES (:user_id, :title, :category, :description, :schedule_date, :schedule_time, :reminder_minutes)'
        );
        foreach ($clean['schedules'] as $schedule) {
            $insertSchedule->execute([
                'user_id' => $user['id'], 'title' => $schedule['title'], 'category' => $schedule['category'],
                'description' => $schedule['description'], 'schedule_date' => $schedule['schedule_date'],
                'schedule_time' => $schedule['schedule_time'], 'reminder_minutes' => $schedule['reminder_minutes'],
            ]);
        }

        $insertNote = $pdo->prepare('INSERT INTO notes (user_id, title, content) VALUES (:user_id, :title, :content)');
        foreach ($clean['notes'] as $note) {
            $insertNote->execute(['user_id' => $user['id'], 'title' => $note['title'], 'content' => $note['content']]);
        }

        $insertSession = $pdo->prepare('INSERT INTO focus_sessions (user_id, minutes, session_date) VALUES (:user_id, :minutes, :session_date)');
        foreach ($clean['focus_sessions'] as $session) {
            $insertSession->execute(['user_id' => $user['id'], 'minutes' => $session['minutes'], 'session_date' => $session['session_date']]);
        }

        $pdo->commit();
        sendJson(200, [
            'success' => true,
            'message' => 'Backup berhasil dipulihkan.',
            'data' => [
                'tasks' => count($clean['tasks']),
                'schedules' => count($clean['schedules']),
                'notes' => count($clean['notes']),
                'focus_sessions' => count($clean['focus_sessions']),
            ],
        ]);
    }

    sendJson(405, ['success' => false, 'error' => 'Metode atau aksi tidak digunakan.']);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    logError('API Backup', $e);
    sendJson(500, ['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
}
