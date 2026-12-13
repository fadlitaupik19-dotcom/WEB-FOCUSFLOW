<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\User;
use App\Support\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * NotificationController - API Notification Center milik pengguna login.
 *
 * Alamat: backend/api/notifications.php
 *   POST ?action=sync       -> membuat/menyinkronkan notifikasi dari tugas & jadwal
 *   GET                     -> daftar notifikasi (terbaru dulu) + belum dibaca
 *   PUT  (JSON id, is_read) -> menandai satu notifikasi dibaca / belum dibaca
 *   POST ?action=read_all   -> menandai semua notifikasi sebagai dibaca
 *   DELETE ?id=...          -> menghapus (soft delete) satu notifikasi
 *
 * Pembuatan notifikasi dilakukan di server dengan dedupe_key unik per
 * pengguna, jadi Smart Reminder tidak membuat salinan ganda. Hapus memakai
 * is_deleted agar sinkron berikutnya tidak menghidupkan lagi notifikasi
 * yang sudah dihapus. Semua query dibatasi user_id dari session.
 */
class NotificationController extends Controller
{
    /** Semua aksi API notifikasi (dipanggil sesuai metode HTTP request). */
    public function handle(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Anda harus login terlebih dahulu.'], 401);
        }

        $action = $request->query('action', '');

        if ($request->method() === 'POST' && $action === 'sync') {
            $generated = $this->syncNotifications($user);
            return response()->json(['success' => true, 'generated' => $generated, 'unread' => $this->unreadCount($user)]);

        } elseif ($request->method() === 'POST' && $action === 'read_all') {
            $user->notifications()
                ->where('is_deleted', false)
                ->where('is_read', false)
                ->update(['is_read' => true]);
            return response()->json([
                'success' => true,
                'message' => 'Semua notifikasi ditandai sudah dibaca.',
                'unread' => 0,
            ]);

        } elseif ($request->method() === 'GET') {
            $this->syncNotifications($user); // Pastikan daftar selalu mutakhir.
            $notifications = $user->notifications()
                ->where('is_deleted', false)
                ->orderByDesc('scheduled_for')
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(fn (Notification $notification) => $this->notificationToArray($notification))
                ->values();
            return response()->json([
                'success' => true,
                'data' => $notifications,
                'unread' => $this->unreadCount($user),
            ]);

        } elseif ($request->method() === 'PUT') {
            // Menandai satu notifikasi. Body JSON: id, is_read (true/1 atau false/0).
            $data = $request->json()->all();
            $id = Validation::requestId($data);
            $isRead = $data['is_read'] ?? null;
            if (!is_bool($isRead) && !is_int($isRead)) {
                return response()->json(['success' => false, 'error' => 'Status dibaca tidak valid.'], 400);
            }
            $notification = $id > 0
                ? $user->notifications()->where('is_deleted', false)->find($id)
                : null;
            if (!$notification) {
                return response()->json(['success' => false, 'error' => 'Notifikasi tidak ditemukan.'], 404);
            }
            $notification->update(['is_read' => ($isRead === true || $isRead === 1)]);
            return response()->json(['success' => true, 'unread' => $this->unreadCount($user)]);

        } elseif ($request->method() === 'DELETE') {
            // Soft delete: baris tetap ada (is_deleted=1) sebagai penanda dedupe.
            $id = (int) $request->query('id', 0);
            $notification = $id > 0
                ? $user->notifications()->where('is_deleted', false)->find($id)
                : null;
            if (!$notification) {
                return response()->json(['success' => false, 'error' => 'Notifikasi tidak ditemukan.'], 404);
            }
            $notification->update(['is_deleted' => true]);
            return response()->json([
                'success' => true,
                'message' => 'Notifikasi berhasil dihapus.',
                'unread' => $this->unreadCount($user),
            ]);

        } else {
            return response()->json(['success' => false, 'error' => 'Metode atau aksi tidak digunakan.'], 405);
        }
    }

    /** Label waktu pengingat (sama dengan pilihan di formulir tugas/jadwal). */
    private function reminderText($minutes): string
    {
        $labels = [0 => 'tepat saat mulai/deadline', 15 => '15 menit sebelumnya', 30 => '30 menit sebelumnya', 60 => '1 jam sebelumnya', 1440 => '1 hari sebelumnya'];
        return $labels[(int) $minutes] ?? 'sebelumnya';
    }

    /**
     * Menyisipkan satu notifikasi (dilewati bila dedupe_key sudah ada).
     * Mengembalikan 1 bila baris baru dibuat, 0 bila sudah pernah dibuat.
     */
    private function addNotification(User $user, string $type, string $title, string $message, string $relatedType, int $relatedId, string $scheduledFor, string $dedupeKey): int
    {
        return DB::table('notifications')->insertOrIgnore([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'related_type' => $relatedType,
            'related_id' => $relatedId,
            'scheduled_for' => $scheduledFor,
            'dedupe_key' => $dedupeKey,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Menyelaraskan notifikasi dari tugas & jadwal pengguna ini.
     * Tugas: pengingat sebelum deadline (pukul 09:00 dikurangi reminder)
     * dan notifikasi terlambat. Jadwal: pengingat sebelum mulai.
     * Mengembalikan jumlah notifikasi baru.
     */
    private function syncNotifications(User $user): int
    {
        $generated = 0;
        $today = now()->toDateString();

        $tasks = $user->tasks()
            ->where('status', '<>', 'Completed')
            ->whereNotNull('due_date')
            ->get();
        foreach ($tasks as $task) {
            $dueText = $task->due_date->format('Y-m-d');
            $deadline = new \DateTime($dueText . ' 09:00:00');
            if ($task->reminder_minutes !== null) {
                $when = (clone $deadline)->modify('-' . (int) $task->reminder_minutes . ' minutes');
                $generated += $this->addNotification($user, 'deadline', $task->name,
                    'Tugas "' . $task->name . '" mendekati deadline pada ' . $dueText . '. Pengingat ' . $this->reminderText($task->reminder_minutes) . '.',
                    'task', (int) $task->id, $when->format('Y-m-d H:i:s'),
                    'task-' . $task->id . '-' . $dueText . '-reminder');
            }
            if ($dueText < $today) {
                $generated += $this->addNotification($user, 'overdue', $task->name,
                    'Tugas "' . $task->name . '" sudah melewati deadline ' . $dueText . '. Segera selesaikan ya.',
                    'task', (int) $task->id, $deadline->format('Y-m-d H:i:s'),
                    'task-' . $task->id . '-' . $dueText . '-overdue');
            }
        }

        $schedules = $user->schedules()->whereNotNull('reminder_minutes')->get();
        foreach ($schedules as $schedule) {
            $dateText = $schedule->schedule_date->format('Y-m-d');
            $time = $schedule->schedule_time ? substr((string) $schedule->schedule_time, 0, 8) : '09:00:00';
            $start = new \DateTime($dateText . ' ' . $time);
            $when = (clone $start)->modify('-' . (int) $schedule->reminder_minutes . ' minutes');
            $generated += $this->addNotification($user, 'schedule', $schedule->title,
                'Jadwal "' . $schedule->title . '" akan berlangsung pada ' . $dateText . ' pukul ' . substr($time, 0, 5) . '. Pengingat ' . $this->reminderText($schedule->reminder_minutes) . '.',
                'schedule', (int) $schedule->id, $when->format('Y-m-d H:i:s'),
                'schedule-' . $schedule->id . '-' . $dateText . '-' . $time);
        }

        // Notifikasi milik tugas yang sudah selesai / jadwal & tugas yang
        // sudah dihapus tidak perlu tampil lagi. Id yang masih berlaku
        // diambil dulu, sisanya dihapus khusus milik pengguna ini.
        $activeTaskIds = $user->tasks()->where('status', '<>', 'Completed')->pluck('id');
        $taskNotifications = $user->notifications()->where('related_type', 'task');
        if ($activeTaskIds->isEmpty()) {
            $taskNotifications->delete();
        } else {
            $taskNotifications->whereNotIn('related_id', $activeTaskIds)->delete();
        }

        $activeScheduleIds = $user->schedules()->pluck('id');
        $scheduleNotifications = $user->notifications()->where('related_type', 'schedule');
        if ($activeScheduleIds->isEmpty()) {
            $scheduleNotifications->delete();
        } else {
            $scheduleNotifications->whereNotIn('related_id', $activeScheduleIds)->delete();
        }

        return $generated;
    }

    /** Menghitung notifikasi yang belum dibaca dan belum dihapus. */
    private function unreadCount(User $user): int
    {
        return $user->notifications()
            ->where('is_deleted', false)
            ->where('is_read', false)
            ->count();
    }

    /** Mengubah model notifikasi menjadi format yang dipakai JavaScript frontend. */
    private function notificationToArray(Notification $notification): array
    {
        return [
            'id' => (int) $notification->id,
            'type' => $notification->type,
            'title' => $notification->title,
            'message' => $notification->message,
            'related_type' => $notification->related_type,
            'related_id' => (int) $notification->related_id,
            'scheduled_for' => $notification->scheduled_for ? $notification->scheduled_for->format('Y-m-d H:i:s') : '',
            'is_read' => (bool) $notification->is_read,
            'created_at' => $notification->created_at ? $notification->created_at->format('Y-m-d H:i:s') : '',
        ];
    }
}
