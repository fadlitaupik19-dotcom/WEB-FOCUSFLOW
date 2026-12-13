<?php
// report.php - API laporan produktivitas mingguan milik pengguna yang login
//
// Alamat: backend/api/report.php?week=YYYY-MM-DD
// Parameter week boleh hari apa pun dalam minggu yang ingin dilihat;
// bila tidak diisi dipakai minggu berjalan. Minggu selalu dimulai Senin.
//
// Isi jawaban (data):
//   week_start/week_end   batas minggu yang dilaporkan (Senin-Minggu)
//   tasks                 tugas selesai minggu ini (berdasarkan updated_at),
//                         yang jatuh tempo minggu ini, belum selesai,
//                         terlambat (deadline lewat & belum Completed),
//                         dan persentase penyelesaian
//   schedules_this_week   jumlah jadwal pada minggu tersebut
//   focus                 total menit dan jumlah sesi fokus pada minggu itu
//   daily_completed       jumlah tugas selesai per hari (Senin-Minggu) untuk grafik
//   previous              angka yang sama untuk minggu sebelumnya (pembanding)
//
// Semua hitungan dibatasi user_id dari session: laporan selalu milik sendiri.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('API Laporan');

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

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendJson(405, ['success' => false, 'error' => 'Metode tidak digunakan.']);
}

// Menentukan batas minggu (Senin sampai Minggu) dari parameter week.
$weekParam = $_GET['week'] ?? date('Y-m-d');
if (!is_string($weekParam) || !isValidDate($weekParam)) {
    sendJson(400, ['success' => false, 'error' => 'Parameter week tidak valid (format YYYY-MM-DD).']);
}
$weekStart = new DateTime($weekParam);
$weekStart->modify('monday this week');
$weekEnd = clone $weekStart;
$weekEnd->modify('+6 days');

$pdo = getConnection();

// Menghitung satu angka dari query COUNT/SUM milik pengguna ini.
function countForUser($pdo, $sql, $params)
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

// Mengambil ringkasan satu minggu (dipakai minggu ini dan minggu sebelumnya).
function weekSummary($pdo, $userId, $start, $end)
{
    $startDate = $start->format('Y-m-d');
    $endDate = $end->format('Y-m-d');
    $dayAfterEnd = (clone $end)->modify('+1 day')->format('Y-m-d');

    // Tugas yang diselesaikan dalam minggu ini (tanggal updated_at berubah
    // menjadi Completed masuk hitungan pada hari tugas itu diselesaikan).
    $completed = countForUser($pdo,
        "SELECT COUNT(*) FROM tasks
         WHERE user_id = :uid AND status = 'Completed'
           AND updated_at >= :start AND updated_at < :after_end",
        ['uid' => $userId, 'start' => $startDate, 'after_end' => $dayAfterEnd]);

    // Tugas berdasarkan deadline (due_date) yang jatuh pada minggu ini.
    $due = countForUser($pdo,
        'SELECT COUNT(*) FROM tasks
         WHERE user_id = :uid AND due_date BETWEEN :start AND :end',
        ['uid' => $userId, 'start' => $startDate, 'end' => $endDate]);
    $pendingDue = countForUser($pdo,
        "SELECT COUNT(*) FROM tasks
         WHERE user_id = :uid AND due_date BETWEEN :start AND :end AND status = 'Pending'",
        ['uid' => $userId, 'start' => $startDate, 'end' => $endDate]);
    $inProgressDue = countForUser($pdo,
        "SELECT COUNT(*) FROM tasks
         WHERE user_id = :uid AND due_date BETWEEN :start AND :end AND status = 'In Progress'",
        ['uid' => $userId, 'start' => $startDate, 'end' => $endDate]);

    // Persentase penyelesaian: dari tugas yang "ditangani" minggu ini
    // (selesai minggu ini + yang jatuh tempo minggu ini tapi belum selesai).
    $denominator = $completed + $pendingDue + $inProgressDue;
    $percent = $denominator === 0 ? 0 : (int) round($completed * 100 / $denominator);

    $schedules = countForUser($pdo,
        'SELECT COUNT(*) FROM schedules
         WHERE user_id = :uid AND schedule_date BETWEEN :start AND :end',
        ['uid' => $userId, 'start' => $startDate, 'end' => $endDate]);

    $focusMinutes = countForUser($pdo,
        'SELECT COALESCE(SUM(minutes), 0) FROM focus_sessions
         WHERE user_id = :uid AND session_date BETWEEN :start AND :end',
        ['uid' => $userId, 'start' => $startDate, 'end' => $endDate]);
    $focusSessions = countForUser($pdo,
        'SELECT COUNT(*) FROM focus_sessions
         WHERE user_id = :uid AND session_date BETWEEN :start AND :end',
        ['uid' => $userId, 'start' => $startDate, 'end' => $endDate]);

    return [
        'completed' => $completed,
        'due' => $due,
        'pending_due' => $pendingDue,
        'in_progress_due' => $inProgressDue,
        'percent' => $percent,
        'schedules' => $schedules,
        'focus_minutes' => $focusMinutes,
        'focus_sessions' => $focusSessions,
    ];
}

try {
    $current = weekSummary($pdo, $user['id'], $weekStart, $weekEnd);

    $previousStart = clone $weekStart;
    $previousStart->modify('-7 days');
    $previousEnd = clone $weekEnd;
    $previousEnd->modify('-7 days');
    $previous = weekSummary($pdo, $user['id'], $previousStart, $previousEnd);

    // Tugas yang sudah melewati deadline dan belum selesai (dihitung sekarang).
    $overdue = countForUser($pdo,
        "SELECT COUNT(*) FROM tasks
         WHERE user_id = :uid AND due_date IS NOT NULL AND due_date < CURDATE() AND status <> 'Completed'",
        ['uid' => $user['id']]);

    // Jumlah tugas selesai per hari Senin-Minggu untuk grafik di frontend.
    $dayNames = ['Mon' => 'Sen', 'Tue' => 'Sel', 'Wed' => 'Rab', 'Thu' => 'Kam', 'Fri' => 'Jum', 'Sat' => 'Sab', 'Sun' => 'Min'];
    $dailyCompleted = [];
    for ($i = 0; $i < 7; $i++) {
        $day = clone $weekStart;
        $day->modify("+{$i} days");
        $date = $day->format('Y-m-d');
        $nextDate = (clone $day)->modify('+1 day')->format('Y-m-d');
        $dailyCompleted[] = [
            'date' => $date,
            'label' => $dayNames[$day->format('D')],
            'count' => countForUser($pdo,
                "SELECT COUNT(*) FROM tasks
                 WHERE user_id = :uid AND status = 'Completed'
                   AND updated_at >= :start AND updated_at < :next_day",
                ['uid' => $user['id'], 'start' => $date, 'next_day' => $nextDate]),
        ];
    }

    sendJson(200, ['success' => true, 'data' => [
        'week_start' => $weekStart->format('Y-m-d'),
        'week_end' => $weekEnd->format('Y-m-d'),
        'tasks' => [
            'completed_this_week' => $current['completed'],
            'due_this_week' => $current['due'],
            'pending_due' => $current['pending_due'],
            'in_progress_due' => $current['in_progress_due'],
            'overdue' => $overdue,
            'completion_percent' => $current['percent'],
        ],
        'schedules_this_week' => $current['schedules'],
        'focus' => [
            'minutes' => $current['focus_minutes'],
            'sessions' => $current['focus_sessions'],
        ],
        'daily_completed' => $dailyCompleted,
        'previous' => [
            'week_start' => $previousStart->format('Y-m-d'),
            'week_end' => $previousEnd->format('Y-m-d'),
            'completed' => $previous['completed'],
            'due' => $previous['due'],
            'percent' => $previous['percent'],
            'schedules' => $previous['schedules'],
            'focus_minutes' => $previous['focus_minutes'],
            'focus_sessions' => $previous['focus_sessions'],
        ],
    ]]);
} catch (PDOException $e) {
    logError('API Laporan', $e);
    sendJson(500, ['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
}
