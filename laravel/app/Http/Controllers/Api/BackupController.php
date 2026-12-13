<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InvalidBackupException;
use App\Http\Controllers\Controller;
use App\Support\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * BackupController - Backup & restore data milik pengguna yang sedang login.
 *
 * Alamat: backend/api/backup.php
 *   GET                  -> mengunduh berkas JSON backup pengguna ini
 *                           (tugas, jadwal, catatan, sesi fokus).
 *                           Kata sandi TIDAK ikut di dalam berkas.
 *   POST ?action=restore -> memulihkan dari berkas backup yang diunggah
 *                           (multipart, field "backup_file").
 *
 * Restore aman: berkas dicek dulu semuanya (JSON valid, struktur FocusFlow,
 * batas ukuran & jumlah, tiap baris divalidasi dengan aturan yang sama
 * seperti API biasa) sebelum database disentuh. Penggantian data dilakukan
 * dalam satu transaksi, jadi berkas rusak tidak bisa merusak data yang ada.
 * Nilai user_id di dalam berkas selalu diabaikan.
 */
class BackupController extends Controller
{
    /** Semua aksi backup (unduh GET / restore POST ?action=restore). */
    public function handle(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Anda harus login terlebih dahulu.'], 401);
        }

        $action = $request->query('action', '');

        if ($request->method() === 'GET') {
            return $this->download($user);
        }

        if ($request->method() === 'POST' && $action === 'restore') {
            return $this->restore($request, $user);
        }

        return response()->json(['success' => false, 'error' => 'Metode atau aksi tidak digunakan.'], 405);
    }

    /** Mengunduh backup JSON milik pengguna ini saja (tanpa kata sandi). */
    private function download($user)
    {
        $payload = [
            'app' => 'FocusFlow',
            'version' => 1,
            'exported_at' => now()->toIso8601String(),
            'user' => [
                'id' => (int) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'category' => $user->category,
                'created_at' => $user->created_at ? $user->created_at->format('Y-m-d H:i:s') : '',
            ],
            'data' => [
                'tasks' => $user->tasks()->orderBy('id')->get()->map(fn ($task) => [
                    'id' => (int) $task->id,
                    'name' => $task->name,
                    'category' => $task->category,
                    'description' => $task->description,
                    'priority' => $task->priority,
                    'due_date' => $task->due_date ? $task->due_date->format('Y-m-d') : null,
                    'status' => $task->status,
                    'reminder_minutes' => $task->reminder_minutes !== null ? (int) $task->reminder_minutes : null,
                    'recurrence_type' => $task->recurrence_type,
                    'recurrence_interval' => $task->recurrence_interval !== null ? (int) $task->recurrence_interval : null,
                    'recurrence_end_date' => $task->recurrence_end_date ? $task->recurrence_end_date->format('Y-m-d') : null,
                    'series_id' => $task->series_id !== null ? (int) $task->series_id : null,
                    'created_at' => $task->created_at ? $task->created_at->format('Y-m-d H:i:s') : '',
                    'updated_at' => $task->updated_at ? $task->updated_at->format('Y-m-d H:i:s') : '',
                ])->values()->all(),
                'schedules' => $user->schedules()->orderBy('id')->get()->map(fn ($schedule) => [
                    'id' => (int) $schedule->id,
                    'title' => $schedule->title,
                    'category' => $schedule->category,
                    'description' => $schedule->description,
                    'schedule_date' => $schedule->schedule_date ? $schedule->schedule_date->format('Y-m-d') : null,
                    'schedule_time' => $schedule->schedule_time,
                    'reminder_minutes' => $schedule->reminder_minutes !== null ? (int) $schedule->reminder_minutes : null,
                    'created_at' => $schedule->created_at ? $schedule->created_at->format('Y-m-d H:i:s') : '',
                    'updated_at' => $schedule->updated_at ? $schedule->updated_at->format('Y-m-d H:i:s') : '',
                ])->values()->all(),
                'notes' => $user->notes()->orderBy('id')->get()->map(fn ($note) => [
                    'id' => (int) $note->id,
                    'title' => $note->title,
                    'content' => $note->content,
                    'created_at' => $note->created_at ? $note->created_at->format('Y-m-d H:i:s') : '',
                    'updated_at' => $note->updated_at ? $note->updated_at->format('Y-m-d H:i:s') : '',
                ])->values()->all(),
                'focus_sessions' => $user->focusSessions()->orderBy('id')->get()->map(fn ($session) => [
                    'id' => (int) $session->id,
                    'minutes' => (int) $session->minutes,
                    'session_date' => $session->session_date ? $session->session_date->format('Y-m-d') : null,
                    'created_at' => $session->created_at ? $session->created_at->format('Y-m-d H:i:s') : '',
                ])->values()->all(),
            ],
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return response()->json(['success' => false, 'error' => 'Backup gagal dibuat. Silakan coba lagi nanti.'], 500);
        }

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="focusflow-backup-' . date('Ymd-His') . '.json"',
            'Content-Length' => strlen($json),
        ]);
    }

    /** Memulihkan data dari berkas backup yang diunggah (multipart). */
    private function restore(Request $request, $user)
    {
        try {
            // Unggahan berkas backup: wajib ada, <= 5 MB, dan terbaca sebagai JSON.
            $file = $request->file('backup_file') ?? $request->file('file');
            if ($file === null || $file->getError() !== UPLOAD_ERR_OK) {
                $this->invalidBackup('berkas backup belum diunggah atau gagal diunggah.');
            }
            if ($file->getSize() <= 0 || $file->getSize() > 5242880) {
                $this->invalidBackup('ukuran berkas harus 1 byte - 5 MB.');
            }

            $raw = @file_get_contents($file->getRealPath());
            $payload = $raw === false ? null : json_decode($raw, true);
            if (!is_array($payload)) {
                $this->invalidBackup('isi berkas bukan JSON yang valid.');
            }
            if (($payload['app'] ?? '') !== 'FocusFlow' || (int) ($payload['version'] ?? 0) !== 1) {
                $this->invalidBackup('berkas bukan backup FocusFlow versi 1.');
            }
            if (!isset($payload['data']) || !is_array($payload['data'])) {
                $this->invalidBackup('bagian data tidak ditemukan.');
            }

            // Semua baris divalidasi dulu; database belum disentuh sama sekali.
            $clean = $this->sanitizeBackupData($payload['data']);

            // Ganti seluruh data pengguna ini dalam satu transaksi.
            $counts = DB::transaction(function () use ($user, $clean) {
                $user->notifications()->delete();
                $user->tasks()->delete();
                $user->schedules()->delete();
                $user->notes()->delete();
                $user->focusSessions()->delete();

                $idMap = [];
                foreach ($clean['tasks'] as $task) {
                    $created = $user->tasks()->create([
                        'name' => $task['name'],
                        'category' => $task['category'],
                        'description' => $task['description'],
                        'priority' => $task['priority'],
                        'due_date' => $task['due_date'],
                        'status' => $task['status'],
                        'reminder_minutes' => $task['reminder_minutes'],
                        'recurrence_type' => $task['recurrence_type'],
                        'recurrence_interval' => $task['recurrence_interval'],
                        'recurrence_end_date' => $task['recurrence_end_date'],
                        'series_id' => null,
                    ]);
                    if ($task['old_id'] !== null) {
                        $idMap[$task['old_id']] = (int) $created->id;
                    }
                }
                // Hubungkan kembali rangkaian berulang memakai id baru.
                foreach ($clean['tasks'] as $task) {
                    if ($task['series_old'] !== null && isset($idMap[$task['series_old']]) && $task['old_id'] !== null) {
                        $user->tasks()
                            ->where('id', $idMap[$task['old_id']])
                            ->update(['series_id' => $idMap[$task['series_old']]]);
                    }
                }

                foreach ($clean['schedules'] as $schedule) {
                    $user->schedules()->create($schedule);
                }
                foreach ($clean['notes'] as $note) {
                    $user->notes()->create($note);
                }
                foreach ($clean['focus_sessions'] as $session) {
                    $user->focusSessions()->create($session);
                }

                return [
                    'tasks' => count($clean['tasks']),
                    'schedules' => count($clean['schedules']),
                    'notes' => count($clean['notes']),
                    'focus_sessions' => count($clean['focus_sessions']),
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Backup berhasil dipulihkan.',
                'data' => $counts,
            ]);
        } catch (InvalidBackupException $e) {
            return response()->json(['success' => false, 'error' => 'Berkas backup tidak valid: ' . $e->getMessage()], 400);
        }
    }

    /** Menolak berkas backup dengan pesan yang jelas (HTTP 400). */
    private function invalidBackup(string $message): void
    {
        throw new InvalidBackupException($message);
    }

    /** Bilangan bulat positif dari nilai JSON (int atau string angka), null bila bukan. */
    private function positiveIntOrNull($value): ?int
    {
        if (is_int($value)) return $value > 0 ? $value : null;
        if (is_string($value) && preg_match('/^\d+$/', $value)) {
            $number = (int) $value;
            return $number > 0 ? $number : null;
        }
        return null;
    }

    /** Teks opsional dari baris backup: '' bila kosong, gagal bila tidak valid. */
    private function backupText(array $row, string $key, int $maxLength, string $label): string
    {
        $value = Validation::cleanText($row, $key, $maxLength);
        if ($value === null) $this->invalidBackup($label . ' tidak valid atau terlalu panjang.');
        return $value;
    }

    /** Kategori dari daftar yang diizinkan; kosong menjadi null. */
    private function backupCategory(array $row, string $label): ?string
    {
        $value = $row['category'] ?? '';
        if ($value === null) return null;
        if (!is_string($value)) $this->invalidBackup($label . ' kategorinya tidak valid.');
        $value = trim($value);
        if ($value === '') return null;
        if (!in_array($value, Validation::ALLOWED_CATEGORIES, true)) $this->invalidBackup($label . ' kategorinya tidak dikenal.');
        return $value;
    }

    /** Tanggal opsional YYYY-MM-DD; kosong menjadi null, format rusak ditolak. */
    private function backupDate(array $row, string $key, string $label): ?string
    {
        $value = $row[$key] ?? '';
        if ($value === null || $value === '') return null;
        if (!is_string($value) || !Validation::isValidDate($value)) $this->invalidBackup($label . ' tanggalnya tidak valid.');
        return $value;
    }

    /**
     * Memvalidasi & membersihkan semua baris backup menjadi data siap simpan.
     * Berkas yang tidak lolos ditolak di sini, sebelum database diubah sama sekali.
     */
    private function sanitizeBackupData(array $data): array
    {
        foreach (['tasks', 'schedules', 'notes', 'focus_sessions'] as $key) {
            if (!isset($data[$key]) || !is_array($data[$key])) $this->invalidBackup('bagian ' . $key . ' tidak ditemukan.');
        }
        if (count($data['tasks']) > 1000 || count($data['schedules']) > 1000 || count($data['notes']) > 1000 || count($data['focus_sessions']) > 5000) {
            $this->invalidBackup('jumlah data terlalu banyak.');
        }

        // ---- Tugas ----
        $tasks = [];
        $seenOldIds = [];
        foreach ($data['tasks'] as $index => $row) {
            $label = 'tugas ke-' . ($index + 1);
            if (!is_array($row)) $this->invalidBackup($label . ' bukan objek data.');
            $name = $this->backupText($row, 'name', 255, $label);
            if ($name === '') $this->invalidBackup($label . ' tidak punya nama.');
            $description = $this->backupText($row, 'description', 10000, $label);

            $priority = $row['priority'] ?? 'Sedang';
            if (!in_array($priority, ['Santai', 'Sedang', 'Penting'], true)) $this->invalidBackup($label . ' prioritasnya tidak valid.');
            $status = $row['status'] ?? 'Pending';
            if (!in_array($status, ['Pending', 'In Progress', 'Completed'], true)) $this->invalidBackup($label . ' statusnya tidak valid.');

            $dueDate = $this->backupDate($row, 'due_date', $label);
            [$reminder, $reminderValid] = Validation::cleanReminderMinutes($row);
            if (!$reminderValid) $this->invalidBackup($label . ' waktu pengingatnya tidak valid.');

            $recurrenceType = $row['recurrence_type'] ?? 'none';
            if (!in_array($recurrenceType, ['none', 'daily', 'weekly', 'monthly', 'custom'], true)) $this->invalidBackup($label . ' pengulangannya tidak valid.');
            $recurrenceInterval = null;
            $recurrenceEnd = null;
            if ($recurrenceType !== 'none') {
                if ($dueDate === null) $this->invalidBackup($label . ' berulang tetapi tidak punya tanggal mulai.');
                $recurrenceEnd = $this->backupDate($row, 'recurrence_end_date', $label);
                if ($recurrenceEnd === null) $this->invalidBackup($label . ' berulang tetapi tidak punya tanggal berakhir.');
                if ($recurrenceEnd < $dueDate) $this->invalidBackup($label . ' tanggal berakhir pengulangan lebih awal dari tanggal mulai.');
                if ($recurrenceType === 'custom') {
                    $recurrenceInterval = $this->positiveIntOrNull($row['recurrence_interval'] ?? null);
                    if ($recurrenceInterval === null || $recurrenceInterval > 365) $this->invalidBackup($label . ' interval kustom harus 1-365 hari.');
                }
            }

            $oldId = isset($row['id']) ? $this->positiveIntOrNull($row['id']) : null;
            if (isset($row['id']) && $oldId === null) $this->invalidBackup($label . ' id lamanya tidak valid.');
            if ($oldId !== null && isset($seenOldIds[$oldId])) $this->invalidBackup($label . ' id lamanya ganda.');
            if ($oldId !== null) $seenOldIds[$oldId] = true;

            $seriesOld = null;
            if (isset($row['series_id']) && $row['series_id'] !== null && $row['series_id'] !== '') {
                $seriesOld = $this->positiveIntOrNull($row['series_id']);
                if ($seriesOld === null) $this->invalidBackup($label . ' series_id lamanya tidak valid.');
            }

            $tasks[] = [
                'old_id' => $oldId, 'series_old' => $seriesOld,
                'name' => $name, 'category' => $this->backupCategory($row, $label), 'description' => $description,
                'priority' => $priority, 'due_date' => $dueDate, 'status' => $status,
                'reminder_minutes' => $reminder, 'recurrence_type' => $recurrenceType,
                'recurrence_interval' => $recurrenceInterval, 'recurrence_end_date' => $recurrenceEnd,
            ];
        }

        // ---- Jadwal ----
        $schedules = [];
        foreach ($data['schedules'] as $index => $row) {
            $label = 'jadwal ke-' . ($index + 1);
            if (!is_array($row)) $this->invalidBackup($label . ' bukan objek data.');
            $title = $this->backupText($row, 'title', 255, $label);
            if ($title === '') $this->invalidBackup($label . ' tidak punya judul.');
            $scheduleDate = $this->backupDate($row, 'schedule_date', $label);
            if ($scheduleDate === null) $this->invalidBackup($label . ' tidak punya tanggal.');
            $time = $row['schedule_time'] ?? '';
            if ($time === null || $time === '') $time = null;
            elseif (!is_string($time) || !Validation::isValidTime($time)) $this->invalidBackup($label . ' jamnya tidak valid.');
            else $time = substr($time, 0, 8);
            [$reminder, $reminderValid] = Validation::cleanReminderMinutes($row);
            if (!$reminderValid) $this->invalidBackup($label . ' waktu pengingatnya tidak valid.');
            $schedules[] = [
                'title' => $title, 'category' => $this->backupCategory($row, $label),
                'description' => $this->backupText($row, 'description', 10000, $label),
                'schedule_date' => $scheduleDate, 'schedule_time' => $time, 'reminder_minutes' => $reminder,
            ];
        }

        // ---- Catatan ----
        $notes = [];
        foreach ($data['notes'] as $index => $row) {
            $label = 'catatan ke-' . ($index + 1);
            if (!is_array($row)) $this->invalidBackup($label . ' bukan objek data.');
            $content = $this->backupText($row, 'content', 10000, $label);
            if ($content === '') $this->invalidBackup($label . ' tidak punya isi.');
            $notes[] = ['title' => $this->backupText($row, 'title', 255, $label), 'content' => $content];
        }

        // ---- Sesi fokus ----
        $sessions = [];
        foreach ($data['focus_sessions'] as $index => $row) {
            $label = 'sesi fokus ke-' . ($index + 1);
            if (!is_array($row)) $this->invalidBackup($label . ' bukan objek data.');
            $minutes = $this->positiveIntOrNull($row['minutes'] ?? null);
            if ($minutes === null || $minutes > 1440) $this->invalidBackup($label . ' durasinya tidak valid.');
            $sessionDate = $this->backupDate($row, 'session_date', $label);
            if ($sessionDate === null) $this->invalidBackup($label . ' tidak punya tanggal.');
            $sessions[] = ['minutes' => $minutes, 'session_date' => $sessionDate];
        }

        return ['tasks' => $tasks, 'schedules' => $schedules, 'notes' => $notes, 'focus_sessions' => $sessions];
    }
}
