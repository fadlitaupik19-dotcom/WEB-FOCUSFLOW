<?php
// focus_stats.php - API statistik sesi fokus (Pomodoro) milik pengguna login
//
// Alamat: backend/api/focus_stats.php
//   GET                      -> statistik: total sesi & menit, rata-rata,
//                               hari ini + target harian, 7 hari terakhir,
//                               minggu ini vs minggu lalu, riwayat sesi
//   POST ?action=target      -> mengubah target fokus harian (JSON target_minutes)
//
// Semua hitungan dibatasi user_id dari session dan hanya menghitung baris
// focus_sessions yang benar-benar selesai dicatat oleh timer (focus.php hanya
// mencatat sesi yang mencapai nol; sesi yang dijeda/reset tidak tercatat).

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('API Statistik Fokus');

header('Content-Type: application/json; charset=utf-8');

// Mengirim jawaban JSON dengan kode status tertentu.
function sendJson($status, $data)
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Menghitung satu angka dari query COUNT/SUM milik pengguna ini.
function numberForUser($pdo, $sql, $params)
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

// Total menit dan jumlah sesi pada rentang tanggal tertentu.
function rangeSummary($pdo, $userId, $startText, $endText)
{
    return [
        'minutes' => numberForUser($pdo,
            'SELECT COALESCE(SUM(minutes), 0) FROM focus_sessions WHERE user_id = :uid AND session_date BETWEEN :start AND :end',
            ['uid' => $userId, 'start' => $startText, 'end' => $endText]),
        'sessions' => numberForUser($pdo,
            'SELECT COUNT(*) FROM focus_sessions WHERE user_id = :uid AND session_date BETWEEN :start AND :end',
            ['uid' => $userId, 'start' => $startText, 'end' => $endText]),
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
    if ($method === 'POST' && $action === 'target') {
        // Ubah target fokus harian. Body JSON: target_minutes (5-1440).
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) $data = [];
        $target = $data['target_minutes'] ?? null;
        if (is_string($target) && preg_match('/^\d+$/', $target)) $target = (int) $target;
        if (!is_int($target) || $target < 5 || $target > 1440) {
            sendJson(400, ['success' => false, 'error' => 'Target fokus harus bilangan 5-1440 menit.']);
        }
        $stmt = $pdo->prepare('UPDATE users SET daily_focus_target_minutes = :target WHERE id = :id');
        $stmt->execute(['target' => $target, 'id' => $user['id']]);
        sendJson(200, ['success' => true, 'message' => 'Target fokus harian berhasil diperbarui.', 'target_minutes' => $target]);
    }

    if ($method !== 'GET') {
        sendJson(405, ['success' => false, 'error' => 'Metode atau aksi tidak digunakan.']);
    }

    // Target harian dari tabel users.
    $stmt = $pdo->prepare('SELECT daily_focus_target_minutes FROM users WHERE id = :id');
    $stmt->execute(['id' => $user['id']]);
    $targetMinutes = (int) ($stmt->fetchColumn() ?: 120);

    // Ringkasan sepanjang waktu dan rata-rata durasi per sesi.
    $totalSessions = numberForUser($pdo, 'SELECT COUNT(*) FROM focus_sessions WHERE user_id = :uid', ['uid' => $user['id']]);
    $totalMinutes = numberForUser($pdo, 'SELECT COALESCE(SUM(minutes), 0) FROM focus_sessions WHERE user_id = :uid', ['uid' => $user['id']]);
    $averageMinutes = $totalSessions === 0 ? 0 : (int) round($totalMinutes / $totalSessions);

    // Hari ini dibanding target.
    $todayText = date('Y-m-d');
    $todaySummary = rangeSummary($pdo, $user['id'], $todayText, $todayText);
    $percent = $targetMinutes === 0 ? 0 : min(100, (int) round($todaySummary['minutes'] * 100 / $targetMinutes));

    // Tujuh hari terakhir untuk grafik.
    $dayLabels = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab']; // Indeks sesuai format "w" (0 = Minggu).
    $daily = [];
    for ($i = 6; $i >= 0; $i--) {
        $day = new DateTime($todayText);
        $day->modify("-{$i} days");
        $dateText = $day->format('Y-m-d');
        $summary = rangeSummary($pdo, $user['id'], $dateText, $dateText);
        $daily[] = [
            'date' => $dateText,
            'label' => $dayLabels[(int) $day->format('w')],
            'minutes' => $summary['minutes'],
            'sessions' => $summary['sessions'],
        ];
    }

    // Minggu ini (Senin-Minggu) dan minggu sebelumnya sebagai pembanding.
    $monday = new DateTime($todayText);
    $monday->modify('monday this week');
    $sunday = (clone $monday)->modify('+6 days');
    $prevMonday = (clone $monday)->modify('-7 days');
    $prevSunday = (clone $sunday)->modify('-7 days');
    $thisWeek = rangeSummary($pdo, $user['id'], $monday->format('Y-m-d'), $sunday->format('Y-m-d'));
    $lastWeek = rangeSummary($pdo, $user['id'], $prevMonday->format('Y-m-d'), $prevSunday->format('Y-m-d'));

    // Riwayat sesi terbaru untuk ditampilkan sebagai daftar.
    $stmt = $pdo->prepare(
        'SELECT id, minutes, session_date FROM focus_sessions
         WHERE user_id = :uid ORDER BY session_date DESC, id DESC LIMIT 20'
    );
    $stmt->execute(['uid' => $user['id']]);
    $history = [];
    foreach ($stmt->fetchAll() as $row) {
        $history[] = ['id' => (int) $row['id'], 'minutes' => (int) $row['minutes'], 'date' => $row['session_date']];
    }

    sendJson(200, ['success' => true, 'data' => [
        'summary' => [
            'total_sessions' => $totalSessions,
            'total_minutes' => $totalMinutes,
            'average_minutes' => $averageMinutes,
        ],
        'today' => [
            'minutes' => $todaySummary['minutes'],
            'sessions' => $todaySummary['sessions'],
            'target_minutes' => $targetMinutes,
            'percent' => $percent,
        ],
        'daily' => $daily,
        'weekly' => [
            'week_start' => $monday->format('Y-m-d'),
            'week_end' => $sunday->format('Y-m-d'),
            'this_week' => $thisWeek,
            'last_week' => $lastWeek,
        ],
        'history' => $history,
    ]]);
} catch (PDOException $e) {
    logError('API Statistik Fokus', $e);
    sendJson(500, ['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
}
