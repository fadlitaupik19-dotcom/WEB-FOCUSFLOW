<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FocusSession;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * FocusStatsController - API statistik sesi fokus (Pomodoro) pengguna login.
 *
 * Alamat: backend/api/focus_stats.php
 *   GET                 -> statistik: total sesi & menit, rata-rata, hari ini
 *                          + target harian, 7 hari terakhir, minggu ini vs
 *                          minggu lalu, riwayat sesi
 *   POST ?action=target -> mengubah target fokus harian (JSON target_minutes)
 *
 * Semua hitungan dibatasi user_id dari session.
 */
class FocusStatsController extends Controller
{
    /** Semua aksi statistik fokus (dipanggil sesuai metode HTTP request). */
    public function handle(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Anda harus login terlebih dahulu.'], 401);
        }

        $action = $request->query('action', '');

        if ($request->method() === 'POST' && $action === 'target') {
            // Ubah target fokus harian. Body JSON: target_minutes (5-1440).
            $data = $request->json()->all();
            $target = $data['target_minutes'] ?? null;
            if (is_string($target) && preg_match('/^\d+$/', $target)) $target = (int) $target;
            if (!is_int($target) || $target < 5 || $target > 1440) {
                return response()->json(['success' => false, 'error' => 'Target fokus harus bilangan 5-1440 menit.'], 400);
            }
            $user->update(['daily_focus_target_minutes' => $target]);
            return response()->json([
                'success' => true,
                'message' => 'Target fokus harian berhasil diperbarui.',
                'target_minutes' => $target,
            ]);
        }

        if ($request->method() !== 'GET') {
            return response()->json(['success' => false, 'error' => 'Metode atau aksi tidak digunakan.'], 405);
        }

        // Target harian dari tabel users.
        $targetMinutes = (int) ($user->daily_focus_target_minutes ?: 120);

        // Ringkasan sepanjang waktu dan rata-rata durasi per sesi.
        $totalSessions = $user->focusSessions()->count();
        $totalMinutes = (int) $user->focusSessions()->sum('minutes');
        $averageMinutes = $totalSessions === 0 ? 0 : (int) round($totalMinutes / $totalSessions);

        // Hari ini dibanding target.
        $todayText = now()->toDateString();
        $todaySummary = $this->rangeSummary($user, $todayText, $todayText);
        $percent = $targetMinutes === 0 ? 0 : min(100, (int) round($todaySummary['minutes'] * 100 / $targetMinutes));

        // Tujuh hari terakhir untuk grafik.
        $dayLabels = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab']; // Indeks sesuai format "w" (0 = Minggu).
        $daily = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = new \DateTime($todayText);
            $day->modify("-{$i} days");
            $dateText = $day->format('Y-m-d');
            $summary = $this->rangeSummary($user, $dateText, $dateText);
            $daily[] = [
                'date' => $dateText,
                'label' => $dayLabels[(int) $day->format('w')],
                'minutes' => $summary['minutes'],
                'sessions' => $summary['sessions'],
            ];
        }

        // Minggu ini (Senin-Minggu) dan minggu sebelumnya sebagai pembanding.
        $monday = new \DateTime($todayText);
        $monday->modify('monday this week');
        $sunday = (clone $monday)->modify('+6 days');
        $prevMonday = (clone $monday)->modify('-7 days');
        $prevSunday = (clone $sunday)->modify('-7 days');
        $thisWeek = $this->rangeSummary($user, $monday->format('Y-m-d'), $sunday->format('Y-m-d'));
        $lastWeek = $this->rangeSummary($user, $prevMonday->format('Y-m-d'), $prevSunday->format('Y-m-d'));

        // Riwayat sesi terbaru untuk ditampilkan sebagai daftar.
        $history = $user->focusSessions()
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (FocusSession $session) => [
                'id' => (int) $session->id,
                'minutes' => (int) $session->minutes,
                'date' => $session->session_date ? $session->session_date->format('Y-m-d') : '',
            ])
            ->values();

        return response()->json(['success' => true, 'data' => [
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
    }

    /** Total menit dan jumlah sesi pada rentang tanggal tertentu. */
    private function rangeSummary(User $user, string $startText, string $endText): array
    {
        return [
            'minutes' => (int) $user->focusSessions()
                ->whereBetween('session_date', [$startText, $endText])
                ->sum('minutes'),
            'sessions' => $user->focusSessions()
                ->whereBetween('session_date', [$startText, $endText])
                ->count(),
        ];
    }
}
