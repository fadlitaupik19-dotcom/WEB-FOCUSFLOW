<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Support\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ScheduleController - API CRUD jadwal milik pengguna yang sedang login.
 *
 * Alamat: backend/api/schedules.php
 *   GET    -> semua jadwal milik pengguna (urut tanggal & jam)
 *   POST   -> menambah jadwal baru   (body JSON: title, category, description, date, time)
 *   PUT    -> mengubah jadwal        (body JSON: id, title, category, description, date, time)
 *   DELETE -> menghapus jadwal       (?id=...)
 *
 * Setiap query selalu dibatasi user_id dari session.
 */
class ScheduleController extends Controller
{
    /** Semua aksi API jadwal (dipanggil sesuai metode HTTP request). */
    public function handle(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Anda harus login terlebih dahulu.'], 401);
        }

        switch ($request->method()) {
            case 'GET':
                // READ: tampilkan jadwal milik pengguna ini saja.
                $schedules = $user->schedules()
                    ->orderBy('schedule_date')
                    ->orderBy('schedule_time')
                    ->get()
                    ->map(fn (Schedule $schedule) => $this->scheduleToArray($schedule))
                    ->values();
                return response()->json(['success' => true, 'data' => $schedules]);

            case 'POST':
                // CREATE: tambah jadwal baru milik pengguna ini.
                $data = $request->json()->all();
                if ($error = $this->validateSchedule($data)) {
                    return response()->json(['success' => false, 'error' => $error], 400);
                }
                $v = $this->scheduleValues($data);
                $schedule = $user->schedules()->create([
                    'title' => $v['title'],
                    'category' => $v['category'],
                    'description' => $v['description'],
                    'schedule_date' => $v['date'],
                    'schedule_time' => $v['time'],
                    'reminder_minutes' => $v['reminder_minutes'],
                ]);
                return response()->json(['success' => true, 'data' => $this->scheduleToArray($schedule->fresh())], 201);

            case 'PUT':
                // UPDATE: ubah jadwal, hanya bila milik pengguna ini.
                $data = $request->json()->all();
                $id = Validation::requestId($data);
                $schedule = $id > 0 ? $user->schedules()->find($id) : null;
                if (!$schedule) {
                    return response()->json(['success' => false, 'error' => 'Jadwal tidak ditemukan.'], 404);
                }
                if ($error = $this->validateSchedule($data)) {
                    return response()->json(['success' => false, 'error' => $error], 400);
                }
                $v = $this->scheduleValues($data);
                $schedule->update([
                    'title' => $v['title'],
                    'category' => $v['category'],
                    'description' => $v['description'],
                    'schedule_date' => $v['date'],
                    'schedule_time' => $v['time'],
                    'reminder_minutes' => $v['reminder_minutes'],
                ]);
                return response()->json(['success' => true, 'data' => $this->scheduleToArray($schedule->fresh())]);

            case 'DELETE':
                // DELETE: hapus jadwal, hanya milik pengguna ini.
                $id = (int) $request->query('id', 0);
                $schedule = $id > 0 ? $user->schedules()->find($id) : null;
                if (!$schedule) {
                    return response()->json(['success' => false, 'error' => 'Jadwal tidak ditemukan.'], 404);
                }
                $schedule->delete();
                return response()->json(['success' => true, 'message' => 'Jadwal berhasil dihapus.']);

            default:
                return response()->json(['success' => false, 'error' => 'Metode tidak digunakan.'], 405);
        }
    }

    /** Mengubah model jadwal menjadi format yang dipakai JavaScript frontend. */
    private function scheduleToArray(Schedule $schedule): array
    {
        return [
            'id' => (int) $schedule->id,
            'title' => $schedule->title,
            'category' => $schedule->category ?? '',
            'description' => $schedule->description ?? '',
            'date' => $schedule->schedule_date ? $schedule->schedule_date->format('Y-m-d') : '',
            'time' => $schedule->schedule_time ? substr((string) $schedule->schedule_time, 0, 5) : '',
            'reminder_minutes' => $schedule->reminder_minutes !== null ? (int) $schedule->reminder_minutes : null,
        ];
    }

    /**
     * Memvalidasi data jadwal dari body JSON; mengembalikan pesan error atau null.
     * Semua aturan dicek di server: nama tidak kosong, kategori dari daftar
     * yang diizinkan, tanggal dan jam berformat valid, tipe data harus string.
     */
    private function validateSchedule(array $data): ?string
    {
        $title = Validation::cleanText($data, 'title', 255);
        if ($title === null) return 'Nama kegiatan tidak valid (maksimal 255 karakter).';
        if ($title === '') return 'Nama kegiatan wajib diisi.';

        if (!Validation::isValidDate($data['date'] ?? '')) return 'Tanggal tidak valid (format YYYY-MM-DD).';

        $time = $data['time'] ?? '';
        if ($time === null) $time = '';
        if (!is_string($time) || ($time !== '' && !Validation::isValidTime($time))) {
            return 'Jam tidak valid (format JJ:MM).';
        }

        $category = Validation::cleanText($data, 'category', 100);
        if ($category === null || ($category !== '' && !in_array($category, Validation::ALLOWED_CATEGORIES, true))) {
            return 'Kategori jadwal tidak valid.';
        }

        if (Validation::cleanText($data, 'description', 1000) === null) {
            return 'Deskripsi tidak valid (maksimal 1000 karakter).';
        }

        // Waktu pengingat harus salah satu pilihan yang diizinkan.
        [, $reminderOk] = Validation::cleanReminderMinutes($data);
        if (!$reminderOk) return 'Waktu pengingat tidak valid.';
        return null;
    }

    /** Mengambil nilai jadwal yang sudah tervalidasi dari body JSON. */
    private function scheduleValues(array $data): array
    {
        $time = $data['time'] ?? '';
        [$reminderMinutes] = Validation::cleanReminderMinutes($data);
        return [
            'title' => Validation::cleanText($data, 'title', 255) ?? '',
            'category' => Validation::cleanText($data, 'category', 100) ?? '',
            'description' => Validation::cleanText($data, 'description', 1000) ?? '',
            'date' => $data['date'],
            'time' => ($time !== '' && $time !== null) ? $time : null,
            'reminder_minutes' => $reminderMinutes,
        ];
    }
}
