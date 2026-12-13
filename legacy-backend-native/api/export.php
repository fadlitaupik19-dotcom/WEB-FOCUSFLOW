<?php
// export.php - Ekspor data pengguna yang sedang login
//
// Alamat: backend/api/export.php?type=report|tasks|schedules|both&start=YYYY-MM-DD&end=YYYY-MM-DD
//   type=report    -> laporan produktivitas PDF (dibuat murni dengan PHP,
//                     tanpa library tambahan) berisi judul, identitas
//                     pengguna, tanggal, ringkasan, dan tabel.
//   type=tasks     -> data tugas pada periode sebagai Excel (.xls)
//   type=schedules -> data jadwal pada periode sebagai Excel (.xls)
//   type=both      -> tugas dan jadwal dalam satu berkas Excel (.xls)
//
// start/end boleh kosong: bawaan 30 hari terakhir sampai hari ini.
// Semua query dibatasi user_id dari session.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('API Ekspor');

// Mengirim jawaban JSON dengan kode status tertentu (dipakai untuk error input).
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

// Harus login dulu (status login ada di PHP Session).
$user = currentUser();
if ($user === null) {
    sendJson(401, ['success' => false, 'error' => 'Anda harus login terlebih dahulu.']);
}

// Jenis ekspor dari parameter type.
$type = $_GET['type'] ?? 'report';
if (!is_string($type) || !in_array($type, ['report', 'tasks', 'schedules', 'both'], true)) {
    sendJson(400, ['success' => false, 'error' => 'Jenis ekspor tidak valid.']);
}

// Rentang tanggal: bawaan 30 hari terakhir bila tidak diisi.
$endText = $_GET['end'] ?? date('Y-m-d');
$startText = $_GET['start'] ?? date('Y-m-d', strtotime('-29 days'));
if (!is_string($startText) || !isValidDate($startText) || !is_string($endText) || !isValidDate($endText)) {
    sendJson(400, ['success' => false, 'error' => 'Tanggal tidak valid (format YYYY-MM-DD).']);
}
if ($startText > $endText) {
    sendJson(400, ['success' => false, 'error' => 'Tanggal mulai harus sebelum tanggal akhir.']);
}
$endExclusive = date('Y-m-d', strtotime($endText . ' +1 day'));

$pdo = getConnection();

try {
    // Tugas yang deadline-nya masuk periode (untuk tabel dan Excel).
    $stmt = $pdo->prepare(
        'SELECT * FROM tasks WHERE user_id = :user_id AND due_date BETWEEN :start AND :end
         ORDER BY due_date ASC, created_at ASC'
    );
    $stmt->execute(['user_id' => $user['id'], 'start' => $startText, 'end' => $endText]);
    $tasks = $stmt->fetchAll();

    // Jadwal yang tanggalnya masuk periode.
    $stmt = $pdo->prepare(
        'SELECT * FROM schedules WHERE user_id = :user_id AND schedule_date BETWEEN :start AND :end
         ORDER BY schedule_date ASC, schedule_time ASC'
    );
    $stmt->execute(['user_id' => $user['id'], 'start' => $startText, 'end' => $endText]);
    $schedules = $stmt->fetchAll();

    // Ringkasan untuk laporan PDF.
    $completedInRange = numberForUser($pdo,
        "SELECT COUNT(*) FROM tasks WHERE user_id = :uid AND status = 'Completed' AND updated_at >= :range_start AND updated_at < :range_end_exclusive",
        ['uid' => $user['id'], 'range_start' => $startText . ' 00:00:00', 'range_end_exclusive' => $endExclusive . ' 00:00:00']);
    $pendingDueInRange = numberForUser($pdo,
        "SELECT COUNT(*) FROM tasks WHERE user_id = :uid AND due_date BETWEEN :start AND :end AND status <> 'Completed'",
        ['uid' => $user['id'], 'start' => $startText, 'end' => $endText]);
    $overdueNow = numberForUser($pdo,
        "SELECT COUNT(*) FROM tasks WHERE user_id = :uid AND due_date IS NOT NULL AND due_date < CURDATE() AND status <> 'Completed'",
        ['uid' => $user['id']]);
    $focusMinutes = numberForUser($pdo,
        'SELECT COALESCE(SUM(minutes), 0) FROM focus_sessions WHERE user_id = :uid AND session_date BETWEEN :start AND :end',
        ['uid' => $user['id'], 'start' => $startText, 'end' => $endText]);
    $focusSessions = numberForUser($pdo,
        'SELECT COUNT(*) FROM focus_sessions WHERE user_id = :uid AND session_date BETWEEN :start AND :end',
        ['uid' => $user['id'], 'start' => $startText, 'end' => $endText]);

    if ($type === 'report') {
        // ---------------------------------------------------------------
        // PDF sederhana buatan sendiri: beberapa halaman teks Helvetica.
        // ---------------------------------------------------------------
        // membersihkan teks untuk PDF: hanya ASCII yang aman, escape tanda PDF.
        $pdfText = function ($text) {
            $clean = mb_convert_encoding((string) $text, 'ASCII', 'UTF-8');
            $clean = str_replace(["\\", "(", ")"], ['\\\\', '\\(', '\\)'], $clean);
            return preg_replace('/[^\x20-\x7E]/', ' ', $clean);
        };
        $shorten = function ($text, $max) {
            $text = preg_replace('/\s+/', ' ', (string) $text);
            return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 3) . '...' : $text;
        };

        $pages = [''];
        $y = 780;
        $addLine = function ($size, $text, $bold = false) use (&$pages, &$y, $pdfText) {
            if ($y < 64) { $pages[] = ''; $y = 780; }
            $font = $bold ? 'F2' : 'F1';
            $pages[count($pages) - 1] .= "BT /{$font} {$size} Tf 50 {$y} Td (" . $pdfText($text) . ") Tj ET\n";
            $y -= (int) round($size * 1.55);
        };

        $addLine(20, 'FocusFlow - Laporan Produktivitas', true);
        $y -= 6;
        $addLine(11, 'Nama pengguna: ' . $user['name']);
        $addLine(11, 'Email: ' . $user['email']);
        $addLine(11, 'Kategori pengguna: ' . $user['category']);
        $addLine(11, 'Periode laporan: ' . $startText . ' s/d ' . $endText);
        $addLine(11, 'Tanggal dibuat: ' . date('d-m-Y H:i'));
        $y -= 8;
        $addLine(14, 'Ringkasan', true);
        $addLine(11, '- Tugas selesai pada periode: ' . $completedInRange);
        $addLine(11, '- Tugas jatuh tempo pada periode: ' . count($tasks));
        $addLine(11, '- Tugas belum selesai yang jatuh tempo pada periode: ' . $pendingDueInRange);
        $addLine(11, '- Tugas terlambat saat ini: ' . $overdueNow);
        $addLine(11, '- Jadwal pada periode: ' . count($schedules));
        $addLine(11, '- Total fokus pada periode: ' . $focusMinutes . ' menit dari ' . $focusSessions . ' sesi');
        $y -= 8;
        $addLine(14, 'Tugas pada Periode', true);
        if (!$tasks) $addLine(10, '- Tidak ada tugas pada periode ini.');
        foreach ($tasks as $index => $task) {
            $line = ($index + 1) . '. [' . $task['status'] . '] ' . $task['name']
                . ' | Deadline: ' . ($task['due_date'] ?? '-')
                . ' | Prioritas: ' . $task['priority']
                . ' | Kategori: ' . ($task['category'] ?? '-');
            $addLine(10, $shorten($line, 105));
        }
        $y -= 8;
        $addLine(14, 'Jadwal pada Periode', true);
        if (!$schedules) $addLine(10, '- Tidak ada jadwal pada periode ini.');
        foreach ($schedules as $index => $schedule) {
            $line = ($index + 1) . '. ' . $schedule['title']
                . ' | ' . $schedule['schedule_date'] . ($schedule['schedule_time'] ? ' ' . substr($schedule['schedule_time'], 0, 5) : '')
                . ' | Kategori: ' . ($schedule['category'] ?? '-');
            $addLine(10, $shorten($line, 105));
        }

        // Merakit objek-objek PDF beserta tabel xref (indeks silang).
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        foreach ($pages as $i => $content) $kids[] = (3 + $i * 2) . ' 0 R';
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($pages) . ' >>';
        foreach ($pages as $i => $content) {
            $pageId = 3 + $i * 2;
            $contentId = $pageId + 1;
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents ' . $contentId . ' 0 R /Resources << /Font << /F1 ' . (3 + count($pages) * 2) . ' 0 R /F2 ' . (4 + count($pages) * 2) . ' 0 R >> >> >>';
            $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . 'endstream';
        }
        $font1Id = 3 + count($pages) * 2;
        $font2Id = $font1Id + 1;
        $objects[$font1Id] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[$font2Id] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        $objectCount = count($objects);
        for ($id = 1; $id <= $objectCount; $id++) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $objects[$id] . "\nendobj\n";
        }
        $xrefPosition = strlen($pdf);
        $pdf .= "xref\n0 " . ($objectCount + 1) . "\n0000000000 65535 f \n";
        for ($id = 1; $id <= $objectCount; $id++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        $pdf .= "trailer\n<< /Size " . ($objectCount + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPosition}\n%%EOF\n";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="focusflow-laporan-' . $startText . '-' . $endText . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    // ---------------------------------------------------------------
    // Excel (.xls berisi tabel HTML) untuk tugas / jadwal / keduanya.
    // ---------------------------------------------------------------
    $esc = function ($value) { return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8'); };
    $html = '<html><head><meta charset="UTF-8"><style>'
        . 'body{font-family:Arial,sans-serif} table{border-collapse:collapse;margin-bottom:28px}'
        . 'th,td{border:1px solid #999;padding:6px 10px;vertical-align:top} th{background:#dbeafe;text-align:left}'
        . '</style></head><body>';
    $html .= '<h2>FocusFlow - Data ' . ($type === 'schedules' ? 'Jadwal' : 'Tugas') . '</h2>';
    $html .= '<p>Pengguna: ' . $esc($user['name']) . ' (' . $esc($user['email']) . ') &bull; Periode: ' . $esc($startText) . ' s/d ' . $esc($endText) . '</p>';

    if ($type === 'tasks' || $type === 'both') {
        if ($type === 'both') $html .= '<h3>Data Tugas</h3>';
        $html .= '<table><tr><th>No</th><th>Nama Tugas</th><th>Kategori</th><th>Deskripsi</th><th>Prioritas</th><th>Deadline</th><th>Status</th><th>Pengingat (menit)</th><th>Pengulangan</th></tr>';
        if (!$tasks) $html .= '<tr><td colspan="9">Tidak ada data pada periode ini.</td></tr>';
        foreach ($tasks as $index => $task) {
            $recurrence = $task['recurrence_type'] === 'none' ? '-' : $task['recurrence_type'] . ($task['recurrence_interval'] ? ' tiap ' . $task['recurrence_interval'] . ' hari' : '');
            $html .= '<tr><td>' . ($index + 1) . '</td><td>' . $esc($task['name']) . '</td><td>' . $esc($task['category']) . '</td><td>' . $esc($task['description'])
                . '</td><td>' . $esc($task['priority']) . '</td><td>' . $esc($task['due_date']) . '</td><td>' . $esc($task['status']) . '</td><td>'
                . $esc($task['reminder_minutes'] === null ? '-' : $task['reminder_minutes']) . '</td><td>' . $esc($recurrence) . '</td></tr>';
        }
        $html .= '</table>';
    }

    if ($type === 'schedules' || $type === 'both') {
        if ($type === 'both') $html .= '<h3>Data Jadwal</h3>';
        $html .= '<table><tr><th>No</th><th>Nama Kegiatan</th><th>Kategori</th><th>Deskripsi</th><th>Tanggal</th><th>Jam</th><th>Pengingat (menit)</th></tr>';
        if (!$schedules) $html .= '<tr><td colspan="7">Tidak ada data pada periode ini.</td></tr>';
        foreach ($schedules as $index => $schedule) {
            $html .= '<tr><td>' . ($index + 1) . '</td><td>' . $esc($schedule['title']) . '</td><td>' . $esc($schedule['category']) . '</td><td>' . $esc($schedule['description'])
                . '</td><td>' . $esc($schedule['schedule_date']) . '</td><td>' . $esc($schedule['schedule_time'] ? substr($schedule['schedule_time'], 0, 5) : '-') . '</td><td>'
                . $esc($schedule['reminder_minutes'] === null ? '-' : $schedule['reminder_minutes']) . '</td></tr>';
        }
        $html .= '</table>';
    }

    $html .= '</body></html>';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="focusflow-' . $type . '-' . $startText . '-' . $endText . '.xls"');
    header('Content-Length: ' . strlen($html));
    echo $html;
} catch (PDOException $e) {
    logError('API Ekspor', $e);
    sendJson(500, ['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
}
