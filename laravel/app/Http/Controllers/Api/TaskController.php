<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Support\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * TaskController - API manajemen tugas milik pengguna yang sedang login.
 *
 * Alamat: backend/api/tasks.php
 *   GET    -> daftar tugas milik pengguna (deadline terdekat dulu)
 *   POST   -> menambah tugas baru   (body JSON: name, description, priority, date/deadline, status)
 *   PUT    -> mengubah tugas        (body JSON: id, name, description, priority, date, status)
 *   DELETE -> menghapus tugas       (?id=...)
 *
 * Setiap query dibatasi user_id dari session, jadi tugas hanya bisa
 * dikelola pemiliknya. Tugas berulang dibuat semua kemunculannya
 * (maksimal 100) dan terhubung lewat series_id.
 */
class TaskController extends Controller
{
    private const PRIORITIES = ['Santai', 'Sedang', 'Penting'];
    private const STATUSES = ['Pending', 'In Progress', 'Completed'];
    private const RECURRENCES = ['none', 'daily', 'weekly', 'monthly', 'custom'];

    /** Semua aksi API tugas (dipanggil sesuai metode HTTP request). */
    public function handle(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Anda harus login terlebih dahulu.'], 401);
        }

        switch ($request->method()) {
            case 'GET':
                // READ: tugas milik pengguna ini, deadline terdekat lebih dulu.
                $tasks = $user->tasks()
                    ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('due_date')
                    ->orderBy('created_at')
                    ->get()
                    ->map(fn (Task $task) => $this->taskToArray($task))
                    ->values();
                return response()->json(['success' => true, 'data' => $tasks]);

            case 'POST':
                // CREATE: tambah tugas baru milik pengguna ini.
                $data = $request->json()->all();
                if ($error = $this->validateTask($data)) {
                    return response()->json(['success' => false, 'error' => $error], 400);
                }
                $v = $this->taskValues($data);

                if ($v['recurrence_type'] === 'none') {
                    // Tugas biasa: satu baris saja.
                    $task = $user->tasks()->create($v + ['series_id' => null]);
                    return response()->json(['success' => true, 'data' => $this->taskToArray($task->fresh())], 201);
                }

                // Tugas berulang: buat semua kemunculan dari tanggal mulai
                // sampai tanggal berakhir. Kemunculan pertama memakai status
                // dari formulir, berikutnya selalu Pending. Semua kemunculan
                // terhubung lewat series_id = id kemunculan pertama.
                $dates = $this->occurrenceDates($v['due_date'], $v['recurrence_type'], $v['recurrence_interval'] ?? 1, $v['recurrence_end_date']);
                $firstTask = null;
                foreach ($dates as $index => $date) {
                    $rowValues = $v;
                    $rowValues['due_date'] = $date;
                    if ($index > 0) {
                        $rowValues['status'] = 'Pending';
                    }
                    $rowValues['series_id'] = $firstTask ? $firstTask->id : null;
                    $task = $user->tasks()->create($rowValues);
                    if ($firstTask === null) {
                        $firstTask = $task;
                        // Tandai kemunculan pertama sebagai induk rangkaian.
                        $task->update(['series_id' => $task->id]);
                    }
                }
                return response()->json([
                    'success' => true,
                    'data' => $this->taskToArray($firstTask->fresh()),
                    'generated' => count($dates),
                ], 201);

            case 'PUT':
                // UPDATE: ubah tugas, hanya bila milik pengguna ini.
                $data = $request->json()->all();
                $id = Validation::requestId($data);
                $existing = $id > 0 ? $user->tasks()->find($id) : null;
                if (!$existing) {
                    return response()->json(['success' => false, 'error' => 'Tugas tidak ditemukan.'], 404);
                }
                if ($error = $this->validateTask($data)) {
                    return response()->json(['success' => false, 'error' => $error], 400);
                }
                $v = $this->taskValues($data);

                // Tanggal & rangkaian lama disimpan dulu untuk propagasi pola.
                $oldDueDate = $existing->due_date ? $existing->due_date->format('Y-m-d') : null;
                $oldSeriesId = $existing->series_id;
                $existing->update($v);

                // Bila tugas ini bagian dari rangkaian berulang, pola baru
                // berlaku untuk kemunculan berikutnya. "none" menghentikan
                // pengulangan ke depan (tugas lama tidak dihapus).
                if (!empty($oldSeriesId) && !empty($oldDueDate)) {
                    $user->tasks()
                        ->where('series_id', $oldSeriesId)
                        ->where('id', '<>', $existing->id)
                        ->whereDate('due_date', '>=', $oldDueDate)
                        ->update([
                            'recurrence_type' => $v['recurrence_type'],
                            'recurrence_interval' => $v['recurrence_interval'],
                            'recurrence_end_date' => $v['recurrence_end_date'],
                        ]);
                }
                return response()->json(['success' => true, 'data' => $this->taskToArray($existing->fresh())]);

            case 'DELETE':
                // DELETE: hapus tugas, hanya milik pengguna ini.
                $id = (int) $request->query('id', 0);
                $task = $id > 0 ? $user->tasks()->find($id) : null;
                if (!$task) {
                    return response()->json(['success' => false, 'error' => 'Tugas tidak ditemukan.'], 404);
                }
                $task->delete();
                return response()->json(['success' => true, 'message' => 'Tugas berhasil dihapus.']);

            default:
                return response()->json(['success' => false, 'error' => 'Metode tidak digunakan.'], 405);
        }
    }

    /** Mengubah model tugas menjadi format yang dipakai JavaScript frontend. */
    private function taskToArray(Task $task): array
    {
        return [
            'id' => (int) $task->id,
            'name' => $task->name,
            'category' => $task->category ?? '',
            'description' => $task->description ?? '',
            'priority' => $task->priority,
            'date' => $task->due_date ? $task->due_date->format('Y-m-d') : '',
            'due_date' => $task->due_date ? $task->due_date->format('Y-m-d') : '',
            'status' => $task->status,
            'done' => $task->status === 'Completed',
            'reminder_minutes' => $task->reminder_minutes !== null ? (int) $task->reminder_minutes : null,
            'recurrence_type' => $task->recurrence_type ?? 'none',
            'recurrence_interval' => $task->recurrence_interval !== null ? (int) $task->recurrence_interval : null,
            'recurrence_end_date' => $task->recurrence_end_date ? $task->recurrence_end_date->format('Y-m-d') : '',
            'series_id' => $task->series_id !== null ? (int) $task->series_id : null,
        ];
    }

    /**
     * Memvalidasi data tugas dari body JSON; mengembalikan pesan error atau null.
     * Semua aturan dicek di server: nama tidak kosong, prioritas/status dari
     * daftar yang diizinkan, deadline tanggal valid, tipe data harus string.
     */
    private function validateTask(array $data): ?string
    {
        $name = Validation::cleanText($data, 'name', 255);
        if ($name === null) return 'Nama tugas tidak valid (maksimal 255 karakter).';
        if ($name === '') return 'Nama tugas wajib diisi.';

        if (Validation::cleanText($data, 'description', 1000) === null) {
            return 'Deskripsi tidak valid (maksimal 1000 karakter).';
        }

        $priority = $data['priority'] ?? 'Sedang';
        if (!is_string($priority) || !in_array($priority, self::PRIORITIES, true)) return 'Prioritas tidak valid.';

        $status = $data['status'] ?? 'Pending';
        if (!is_string($status) || !in_array($status, self::STATUSES, true)) return 'Status tugas tidak valid.';

        $deadline = $data['date'] ?? ($data['due_date'] ?? '');
        if ($deadline === null) $deadline = '';
        if (!is_string($deadline) || ($deadline !== '' && !Validation::isValidDate($deadline))) {
            return 'Deadline tidak valid (format YYYY-MM-DD).';
        }

        // Kategori tugas memakai daftar yang sama dengan jadwal (boleh kosong).
        $category = Validation::cleanText($data, 'category', 100);
        if ($category === null || ($category !== '' && !in_array($category, Validation::ALLOWED_CATEGORIES, true))) {
            return 'Kategori tugas tidak valid.';
        }

        // Waktu pengingat harus salah satu pilihan yang diizinkan.
        [, $reminderOk] = Validation::cleanReminderMinutes($data);
        if (!$reminderOk) return 'Waktu pengingat tidak valid.';

        // Pengulangan: tipe, interval kustom, tanggal mulai, tanggal berakhir.
        $recurrence = $data['recurrence_type'] ?? 'none';
        if ($recurrence === null) $recurrence = 'none';
        if (!is_string($recurrence) || !in_array($recurrence, self::RECURRENCES, true)) {
            return 'Pilihan pengulangan tidak valid.';
        }
        if ($recurrence !== 'none') {
            if ($deadline === '') return 'Tanggal mulai tugas berulang wajib diisi.';
            $endDate = $data['recurrence_end_date'] ?? '';
            if (!is_string($endDate) || !Validation::isValidDate($endDate)) {
                return 'Tanggal berakhir pengulangan wajib diisi (format YYYY-MM-DD).';
            }
            if ($endDate < $deadline) return 'Tanggal berakhir harus setelah tanggal mulai.';

            $interval = $this->recurrenceIntervalValue($data);
            if ($recurrence === 'custom' && $interval === null) {
                return 'Interval pengulangan kustom harus 1-365 hari.';
            }
            if (count($this->occurrenceDates($deadline, $recurrence, $interval ?? 1, $endDate)) > 100) {
                return 'Jumlah pengulangan maksimal 100 kali.';
            }
        }
        return null;
    }

    /** Mengambil interval pengulangan kustom (hari) sebagai int, null bila tidak valid. */
    private function recurrenceIntervalValue(array $data): ?int
    {
        $value = $data['recurrence_interval'] ?? null;
        if (is_int($value) && $value >= 1 && $value <= 365) return $value;
        if (is_string($value) && preg_match('/^\d+$/', $value) && (int) $value >= 1 && (int) $value <= 365) {
            return (int) $value;
        }
        return null;
    }

    /**
     * Menghitung semua tanggal kemunculan tugas berulang dari tanggal mulai
     * sampai tanggal berakhir (termasuk keduanya), sesuai pola pengulangannya.
     */
    private function occurrenceDates($startDate, $type, $intervalDays, $endDate): array
    {
        $dates = [];
        $start = new \DateTime($startDate);
        $end = new \DateTime($endDate);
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

    /** Mengambil nilai tugas yang sudah tervalidasi dari body JSON. */
    private function taskValues(array $data): array
    {
        $deadline = $data['date'] ?? ($data['due_date'] ?? '');
        [$reminderMinutes] = Validation::cleanReminderMinutes($data);
        $recurrence = $data['recurrence_type'] ?? 'none';
        if ($recurrence === null) $recurrence = 'none';
        return [
            'name' => Validation::cleanText($data, 'name', 255) ?? '',
            'category' => Validation::cleanText($data, 'category', 100) ?? '',
            'description' => Validation::cleanText($data, 'description', 1000) ?? '',
            'priority' => $data['priority'] ?? 'Sedang',
            'due_date' => ($deadline !== '' && $deadline !== null) ? $deadline : null,
            'status' => $data['status'] ?? 'Pending',
            'reminder_minutes' => $reminderMinutes,
            'recurrence_type' => $recurrence,
            'recurrence_interval' => $recurrence === 'custom' ? $this->recurrenceIntervalValue($data) : null,
            'recurrence_end_date' => $recurrence !== 'none' ? ($data['recurrence_end_date'] ?? null) : null,
        ];
    }
}
