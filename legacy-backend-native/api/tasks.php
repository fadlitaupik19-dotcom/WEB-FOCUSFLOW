<?php
// tasks.php - API manajemen tugas milik pengguna yang sedang login
//
// Alamat: backend/api/tasks.php
//   GET    -> menampilkan daftar tugas milik pengguna (deadline terdekat dulu)
//   POST   -> menambah tugas baru   (body JSON: name, description, priority, date/deadline, status)
//   PUT    -> mengubah tugas        (body JSON: id, name, description, priority, date, status)
//   DELETE -> menghapus tugas       (?id=...)
// Tugas hanya bisa dikelola pemiliknya: setiap query dibatasi user_id dari session.
//
// Status tugas hanya boleh: Pending, In Progress, Completed.
// Prioritas hanya boleh: Santai, Sedang, Penting.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('API Tugas');

header('Content-Type: application/json; charset=utf-8');

$PRIORITIES = ['Santai', 'Sedang', 'Penting'];
$STATUSES = ['Pending', 'In Progress', 'Completed'];
$RECURRENCES = ['none', 'daily', 'weekly', 'monthly', 'custom'];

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

// isValidDate() dan pembantu validasi lain ada di config/validation.php.

// Mengubah baris database menjadi format yang dipakai JavaScript frontend.
// Kolom "done" ikut dikirim (true bila Completed) agar kode lama tetap jalan.
function taskToArray($row)
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'category' => $row['category'] ?? '',
        'description' => $row['description'] ?? '',
        'priority' => $row['priority'],
        'date' => $row['due_date'] ?? '',
        'due_date' => $row['due_date'] ?? '',
        'status' => $row['status'],
        'done' => $row['status'] === 'Completed',
        'reminder_minutes' => isset($row['reminder_minutes']) && $row['reminder_minutes'] !== null ? (int) $row['reminder_minutes'] : null,
        'recurrence_type' => $row['recurrence_type'] ?? 'none',
        'recurrence_interval' => isset($row['recurrence_interval']) && $row['recurrence_interval'] !== null ? (int) $row['recurrence_interval'] : null,
        'recurrence_end_date' => $row['recurrence_end_date'] ?? '',
        'series_id' => isset($row['series_id']) && $row['series_id'] !== null ? (int) $row['series_id'] : null,
    ];
}

// Mengambil satu tugas, hanya bila tugas itu milik pengguna ini.
function findOwnedTask($pdo, $id, $userId)
{
    $stmt = $pdo->prepare('SELECT * FROM tasks WHERE id = :id AND user_id = :user_id');
    $stmt->execute(['id' => $id, 'user_id' => $userId]);
    return $stmt->fetch();
}

// Memvalidasi data tugas dari body JSON; mengembalikan pesan error atau null.
// Semua aturan dicek di server: nama tidak kosong, prioritas/status dari daftar
// yang diizinkan, deadline berformat tanggal valid, tipe data harus string.
function validateTask($data)
{
    global $PRIORITIES, $STATUSES;

    $name = cleanTextValue($data, 'name', 255);
    if ($name === null) return 'Nama tugas tidak valid (maksimal 255 karakter).';
    if ($name === '') return 'Nama tugas wajib diisi.';

    if (cleanTextValue($data, 'description', 1000) === null) {
        return 'Deskripsi tidak valid (maksimal 1000 karakter).';
    }

    $priority = $data['priority'] ?? 'Sedang';
    if (!is_string($priority) || !in_array($priority, $PRIORITIES, true)) return 'Prioritas tidak valid.';

    $status = $data['status'] ?? 'Pending';
    if (!is_string($status) || !in_array($status, $STATUSES, true)) return 'Status tugas tidak valid.';

    $deadline = $data['date'] ?? ($data['due_date'] ?? '');
    if ($deadline === null) $deadline = '';
    if (!is_string($deadline) || ($deadline !== '' && !isValidDate($deadline))) {
        return 'Deadline tidak valid (format YYYY-MM-DD).';
    }

    // Kategori tugas memakai daftar yang sama dengan jadwal (boleh kosong).
    $category = cleanTextValue($data, 'category', 100);
    if ($category === null || ($category !== '' && !in_array($category, ALLOWED_CATEGORIES, true))) {
        return 'Kategori tugas tidak valid.';
    }

    // Waktu pengingat harus salah satu pilihan yang diizinkan.
    list(, $reminderOk) = cleanReminderMinutes($data);
    if (!$reminderOk) return 'Waktu pengingat tidak valid.';

    // Pengulangan: tipe, interval kustom, tanggal mulai, dan tanggal berakhir.
    global $RECURRENCES;
    $recurrence = $data['recurrence_type'] ?? 'none';
    if ($recurrence === null) $recurrence = 'none';
    if (!is_string($recurrence) || !in_array($recurrence, $RECURRENCES, true)) {
        return 'Pilihan pengulangan tidak valid.';
    }
    if ($recurrence !== 'none') {
        if ($deadline === '') return 'Tanggal mulai tugas berulang wajib diisi.';
        $endDate = $data['recurrence_end_date'] ?? '';
        if (!is_string($endDate) || !isValidDate($endDate)) {
            return 'Tanggal berakhir pengulangan wajib diisi (format YYYY-MM-DD).';
        }
        if ($endDate < $deadline) return 'Tanggal berakhir harus setelah tanggal mulai.';

        $interval = recurrenceIntervalValue($data);
        if ($recurrence === 'custom' && $interval === null) {
            return 'Interval pengulangan kustom harus 1-365 hari.';
        }
        if (count(occurrenceDates($deadline, $recurrence, $interval ?? 1, $endDate)) > 100) {
            return 'Jumlah pengulangan maksimal 100 kali.';
        }
    }
    return null;
}

// Mengambil interval pengulangan kustom (hari) sebagai int, null bila tidak valid.
function recurrenceIntervalValue($data)
{
    $value = $data['recurrence_interval'] ?? null;
    if (is_int($value) && $value >= 1 && $value <= 365) return $value;
    if (is_string($value) && preg_match('/^\d+$/', $value) && (int) $value >= 1 && (int) $value <= 365) {
        return (int) $value;
    }
    return null;
}

// Menghitung semua tanggal kemunculan tugas berulang dari tanggal mulai
// sampai tanggal berakhir (termasuk keduanya), sesuai pola pengulangannya.
function occurrenceDates($startDate, $type, $intervalDays, $endDate)
{
    $dates = [];
    $start = new DateTime($startDate);
    $end = new DateTime($endDate);
    for ($i = 0; $i <= 100; $i++) {
        $date = clone $start;
        if ($type === 'daily') $date->modify("+{$i} days");
        elseif ($type === 'weekly') $date->modify('+' . ($i * 7) . ' days');
        elseif ($type === 'monthly') $date->modify("+{$i} months");
        elseif ($type === 'custom') $date->modify('+' . ($i * $intervalDays) . ' days');
        else break;
        if ($date > $end) break;
        $dates[] = $date->format('Y-m-d');
    }
    return $dates;
}

// Mengambil nilai tugas yang sudah tervalidasi dari body JSON.
function taskValues($data)
{
    $deadline = $data['date'] ?? ($data['due_date'] ?? '');
    list($reminderMinutes) = cleanReminderMinutes($data);
    $recurrence = $data['recurrence_type'] ?? 'none';
    if ($recurrence === null) $recurrence = 'none';
    return [
        'name' => cleanTextValue($data, 'name', 255) ?? '',
        'category' => cleanTextValue($data, 'category', 100) ?? '',
        'description' => cleanTextValue($data, 'description', 1000) ?? '',
        'priority' => $data['priority'] ?? 'Sedang',
        'due_date' => ($deadline !== '' && $deadline !== null) ? $deadline : null,
        'status' => $data['status'] ?? 'Pending',
        'reminder_minutes' => $reminderMinutes,
        'recurrence_type' => $recurrence,
        'recurrence_interval' => $recurrence === 'custom' ? recurrenceIntervalValue($data) : null,
        'recurrence_end_date' => $recurrence !== 'none' ? ($data['recurrence_end_date'] ?? null) : null,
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
        // READ: tampilkan tugas milik pengguna ini, deadline terdekat lebih dulu.
        $stmt = $pdo->prepare(
            'SELECT * FROM tasks WHERE user_id = :user_id
             ORDER BY CASE WHEN due_date IS NULL THEN 1 ELSE 0 END, due_date ASC, created_at ASC'
        );
        $stmt->execute(['user_id' => $user['id']]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = taskToArray($row);
        }
        sendJson(200, ['success' => true, 'data' => $result]);

    } elseif ($method === 'POST') {
        // CREATE: tambah tugas baru milik pengguna ini.
        $data = readJsonBody();
        if ($error = validateTask($data)) {
            sendJson(400, ['success' => false, 'error' => $error]);
        }
        $v = taskValues($data);
        $stmt = $pdo->prepare(
            'INSERT INTO tasks (user_id, name, category, description, priority, due_date, status, reminder_minutes, recurrence_type, recurrence_interval, recurrence_end_date, series_id)
             VALUES (:user_id, :name, :category, :description, :priority, :due_date, :status, :reminder_minutes, :recurrence_type, :recurrence_interval, :recurrence_end_date, :series_id)'
        );

        if ($v['recurrence_type'] === 'none') {
            // Tugas biasa: satu baris saja.
            $stmt->execute(['user_id' => $user['id']] + $v + ['series_id' => null]);
            sendJson(201, ['success' => true, 'data' => taskToArray(findOwnedTask($pdo, $pdo->lastInsertId(), $user['id']))]);
        }

        // Tugas berulang: buat semua kemunculan dari tanggal mulai sampai
        // tanggal berakhir. Kemunculan pertama memakai status dari formulir,
        // kemunculan berikutnya selalu Pending. Semua kemunculan terhubung
        // lewat series_id = id kemunculan pertama.
        $dates = occurrenceDates($v['due_date'], $v['recurrence_type'], $v['recurrence_interval'] ?? 1, $v['recurrence_end_date']);
        $firstId = null;
        foreach ($dates as $index => $date) {
            $rowValues = $v;
            $rowValues['due_date'] = $date;
            if ($index > 0) $rowValues['status'] = 'Pending';
            $stmt->execute(['user_id' => $user['id']] + $rowValues + ['series_id' => $firstId]);
            if ($firstId === null) {
                $firstId = (int) $pdo->lastInsertId();
                // Tandai kemunculan pertama sebagai induk rangkaian.
                $pdo->prepare('UPDATE tasks SET series_id = :series WHERE id = :id AND user_id = :user_id')
                    ->execute(['series' => $firstId, 'id' => $firstId, 'user_id' => $user['id']]);
            }
        }
        sendJson(201, ['success' => true, 'data' => taskToArray(findOwnedTask($pdo, $firstId, $user['id'])), 'generated' => count($dates)]);

    } elseif ($method === 'PUT') {
        // UPDATE: ubah tugas (termasuk deadline, prioritas, dan status),
        // hanya bila tugas itu milik pengguna ini.
        $data = readJsonBody();
        $id = requestId($data);
        $existing = $id > 0 ? findOwnedTask($pdo, $id, $user['id']) : false;
        if (!$existing) {
            sendJson(404, ['success' => false, 'error' => 'Tugas tidak ditemukan.']);
        }
        if ($error = validateTask($data)) {
            sendJson(400, ['success' => false, 'error' => $error]);
        }
        $v = taskValues($data);
        $stmt = $pdo->prepare(
            'UPDATE tasks
             SET name = :name, category = :category, description = :description, priority = :priority,
                 due_date = :due_date, status = :status, reminder_minutes = :reminder_minutes,
                 recurrence_type = :recurrence_type, recurrence_interval = :recurrence_interval,
                 recurrence_end_date = :recurrence_end_date
             WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute($v + ['id' => $id, 'user_id' => $user['id']]);

        // Bila tugas ini bagian dari rangkaian berulang, pola pengulangan yang
        // baru juga berlaku untuk kemunculan berikutnya. Mengubahnya menjadi
        // "none" berarti menghentikan pengulangan mulai tugas ini ke depan
        // (tugas yang sudah dibuat tidak dihapus, hanya tidak berulang lagi).
        if (!empty($existing['series_id']) && !empty($existing['due_date'])) {
            $pdo->prepare(
                'UPDATE tasks
                 SET recurrence_type = :rtype, recurrence_interval = :rinterval, recurrence_end_date = :rend
                 WHERE user_id = :user_id AND series_id = :series AND id <> :id AND due_date >= :from_date'
            )->execute([
                'rtype' => $v['recurrence_type'],
                'rinterval' => $v['recurrence_interval'],
                'rend' => $v['recurrence_end_date'],
                'user_id' => $user['id'],
                'series' => $existing['series_id'],
                'id' => $id,
                'from_date' => $existing['due_date'],
            ]);
        }
        sendJson(200, ['success' => true, 'data' => taskToArray(findOwnedTask($pdo, $id, $user['id']))]);

    } elseif ($method === 'DELETE') {
        // DELETE: hapus tugas, hanya milik pengguna ini.
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0 || !findOwnedTask($pdo, $id, $user['id'])) {
            sendJson(404, ['success' => false, 'error' => 'Tugas tidak ditemukan.']);
        }
        $stmt = $pdo->prepare('DELETE FROM tasks WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
        sendJson(200, ['success' => true, 'message' => 'Tugas berhasil dihapus.']);

    } else {
        sendJson(405, ['success' => false, 'error' => 'Metode tidak digunakan.']);
    }
} catch (PDOException $e) {
    logError('API Tugas', $e);
    sendJson(500, ['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
}
