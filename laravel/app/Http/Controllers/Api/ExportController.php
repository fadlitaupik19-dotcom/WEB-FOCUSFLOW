<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ExportController - Ekspor data pengguna yang sedang login.
 *
 * Alamat: backend/api/export.php?type=report|tasks|schedules|both&start=YYYY-MM-DD&end=YYYY-MM-DD
 *   type=report    -> laporan produktivitas PDF (dibuat murni dengan PHP,
 *                     tanpa library tambahan).
 *   type=tasks     -> data tugas pada periode sebagai Excel (.xls)
 *   type=schedules -> data jadwal pada periode sebagai Excel (.xls)
 *   type=both      -> tugas dan jadwal dalam satu berkas Excel (.xls)
 *
 * start/end boleh kosong: bawaan 30 hari terakhir sampai hari ini.
 * Semua query dibatasi user_id dari session.
 */
class ExportController extends Controller
{
    /** Ekspor data (GET backend/api/export.php?type=...&start=...&end=...). */
    public function handle(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Anda harus login terlebih dahulu.'], 401);
        }

        // Jenis ekspor dari parameter type.
        $type = $request->query('type', 'report');
        if (!is_string($type) || !in_array($type, ['report', 'tasks', 'schedules', 'both'], true)) {
            return response()->json(['success' => false, 'error' => 'Jenis ekspor tidak valid.'], 400);
        }

        // Rentang tanggal: bawaan 30 hari terakhir bila tidak diisi.
        $endText = $request->query('end', now()->toDateString());
        $startText = $request->query('start', now()->subDays(29)->toDateString());
        if (!is_string($startText) || !Validation::isValidDate($startText) || !is_string($endText) || !Validation::isValidDate($endText)) {
            return response()->json(['success' => false, 'error' => 'Tanggal tidak valid (format YYYY-MM-DD).'], 400);
        }
        if ($startText > $endText) {
            return response()->json(['success' => false, 'error' => 'Tanggal mulai harus sebelum tanggal akhir.'], 400);
        }
        $endExclusive = date('Y-m-d', strtotime($endText . ' +1 day'));

        // Tugas yang deadline-nya masuk periode (untuk tabel dan Excel).
        $taskModels = $user->tasks()
            ->whereBetween('due_date', [$startText, $endText])
            ->orderBy('due_date')
            ->orderBy('created_at')
            ->get();
        $tasks = $taskModels->map(fn ($task) => [
            'name' => $task->name,
            'category' => $task->category,
            'description' => $task->description,
            'priority' => $task->priority,
            'due_date' => $task->due_date ? $task->due_date->format('Y-m-d') : null,
            'status' => $task->status,
            'reminder_minutes' => $task->reminder_minutes,
            'recurrence_type' => $task->recurrence_type,
            'recurrence_interval' => $task->recurrence_interval,
        ])->all();

        // Jadwal yang tanggalnya masuk periode.
        $scheduleModels = $user->schedules()
            ->whereBetween('schedule_date', [$startText, $endText])
            ->orderBy('schedule_date')
            ->orderBy('schedule_time')
            ->get();
        $schedules = $scheduleModels->map(fn ($schedule) => [
            'title' => $schedule->title,
            'category' => $schedule->category,
            'description' => $schedule->description,
            'schedule_date' => $schedule->schedule_date ? $schedule->schedule_date->format('Y-m-d') : '',
            'schedule_time' => $schedule->schedule_time ? substr((string) $schedule->schedule_time, 0, 5) : null,
            'reminder_minutes' => $schedule->reminder_minutes,
        ])->all();

        // Ringkasan untuk laporan PDF.
        $completedInRange = $user->tasks()
            ->where('status', 'Completed')
            ->where('updated_at', '>=', $startText . ' 00:00:00')
            ->where('updated_at', '<', $endExclusive . ' 00:00:00')
            ->count();
        $pendingDueInRange = $user->tasks()
            ->whereBetween('due_date', [$startText, $endText])
            ->where('status', '<>', 'Completed')
            ->count();
        $overdueNow = $user->tasks()
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->where('status', '<>', 'Completed')
            ->count();
        $focusMinutes = (int) $user->focusSessions()
            ->whereBetween('session_date', [$startText, $endText])
            ->sum('minutes');
        $focusSessions = $user->focusSessions()
            ->whereBetween('session_date', [$startText, $endText])
            ->count();

        if ($type === 'report') {
            // ---------------------------------------------------------------
            // PDF sederhana: beberapa halaman teks Helvetica murni PHP.
            // ---------------------------------------------------------------
            $pdf = $this->buildReportPdf($user->name, $user->email, $user->category, $startText, $endText, $tasks, $schedules, $completedInRange, $pendingDueInRange, $overdueNow, $focusMinutes, $focusSessions);
            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="focusflow-laporan-' . $startText . '-' . $endText . '.pdf"',
                'Content-Length' => strlen($pdf),
            ]);
        }

        // ---------------------------------------------------------------
        // Excel (.xls berisi tabel HTML) untuk tugas / jadwal / keduanya.
        // ---------------------------------------------------------------
        $html = $this->buildExcelHtml($user->name, $user->email, $type, $startText, $endText, $tasks, $schedules);
        return response($html, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="focusflow-' . $type . '-' . $startText . '-' . $endText . '.xls"',
            'Content-Length' => strlen($html),
        ]);
    }

    /** Merakit PDF laporan produktivitas (teks Helvetica, tanpa library). */
    private function buildReportPdf($name, $email, $category, $startText, $endText, $tasks, $schedules, $completedInRange, $pendingDueInRange, $overdueNow, $focusMinutes, $focusSessions): string
    {
        // Membersihkan teks untuk PDF: hanya ASCII yang aman, escape tanda PDF.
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
        $addLine(11, 'Nama pengguna: ' . $name);
        $addLine(11, 'Email: ' . $email);
        $addLine(11, 'Kategori pengguna: ' . $category);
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
                . ' | ' . $schedule['schedule_date'] . ($schedule['schedule_time'] ? ' ' . $schedule['schedule_time'] : '')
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

        return $pdf;
    }

    /** Merakit berkas Excel (.xls tabel HTML) untuk tugas dan/atau jadwal. */
    private function buildExcelHtml($name, $email, $type, $startText, $endText, $tasks, $schedules): string
    {
        $esc = function ($value) { return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8'); };
        $html = '<html><head><meta charset="UTF-8"><style>'
            . 'body{font-family:Arial,sans-serif} table{border-collapse:collapse;margin-bottom:28px}'
            . 'th,td{border:1px solid #999;padding:6px 10px;vertical-align:top} th{background:#dbeafe;text-align:left}'
            . '</style></head><body>';
        $html .= '<h2>FocusFlow - Data ' . ($type === 'schedules' ? 'Jadwal' : 'Tugas') . '</h2>';
        $html .= '<p>Pengguna: ' . $esc($name) . ' (' . $esc($email) . ') &bull; Periode: ' . $esc($startText) . ' s/d ' . $esc($endText) . '</p>';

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
                    . '</td><td>' . $esc($schedule['schedule_date']) . '</td><td>' . $esc($schedule['schedule_time'] ?? '-') . '</td><td>'
                    . $esc($schedule['reminder_minutes'] === null ? '-' : $schedule['reminder_minutes']) . '</td></tr>';
            }
            $html .= '</table>';
        }

        $html .= '</body></html>';
        return $html;
    }
}
