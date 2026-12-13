<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ReportController - API laporan produktivitas mingguan pengguna login.
 *
 * Alamat: backend/api/report.php?week=YYYY-MM-DD
 * Parameter week boleh hari apa pun dalam minggu yang ingin dilihat;
 * bila tidak diisi dipakai minggu berjalan. Minggu selalu dimulai Senin.
 *
 * Semua hitungan dibatasi user_id dari session: laporan selalu milik sendiri.
 */
class ReportController extends Controller
{
    /** Laporan mingguan (GET backend/api/report.php?week=YYYY-MM-DD). */
    public function handle(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Anda harus login terlebih dahulu.'], 401);
        }

        if ($request->method() !== 'GET') {
            return response()->json(['success' => false, 'error' => 'Metode tidak digunakan.'], 405);
        }

        // Menentukan batas minggu (Senin sampai Minggu) dari parameter week.
        $weekParam = $request->query('week', now()->toDateString());
        if (!is_string($weekParam) || !Validation::isValidDate($weekParam)) {
            return response()->json(['success' => false, 'error' => 'Parameter week tidak valid (format YYYY-MM-DD).'], 400);
        }
        $weekStart = new \DateTime($weekParam);
        $weekStart->modify('monday this week');
        $weekEnd = clone $weekStart;
        $weekEnd->modify('+6 days');

        $current = $this->weekSummary($user, $weekStart, $weekEnd);

        $previousStart = clone $weekStart;
        $previousStart->modify('-7 days');
        $previousEnd = clone $weekEnd;
        $previousEnd->modify('-7 days');
        $previous = $this->weekSummary($user, $previousStart, $previousEnd);

        // Tugas yang sudah melewati deadline dan belum selesai (dihitung sekarang).
        $overdue = $user->tasks()
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->where('status', '<>', 'Completed')
            ->count();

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
                'count' => $user->tasks()
                    ->where('status', 'Completed')
                    ->where('updated_at', '>=', $date)
                    ->where('updated_at', '<', $nextDate)
                    ->count(),
            ];
        }

        return response()->json(['success' => true, 'data' => [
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
    }

    /** Mengambil ringkasan satu minggu (dipakai minggu ini dan minggu sebelumnya). */
    private function weekSummary(User $user, \DateTime $start, \DateTime $end): array
    {
        $startDate = $start->format('Y-m-d');
        $endDate = $end->format('Y-m-d');
        $dayAfterEnd = (clone $end)->modify('+1 day')->format('Y-m-d');

        // Tugas yang diselesaikan dalam minggu ini (berdasarkan updated_at).
        $completed = $user->tasks()
            ->where('status', 'Completed')
            ->where('updated_at', '>=', $startDate)
            ->where('updated_at', '<', $dayAfterEnd)
            ->count();

        // Tugas berdasarkan deadline (due_date) yang jatuh pada minggu ini.
        $due = $user->tasks()->whereBetween('due_date', [$startDate, $endDate])->count();
        $pendingDue = $user->tasks()
            ->whereBetween('due_date', [$startDate, $endDate])
            ->where('status', 'Pending')
            ->count();
        $inProgressDue = $user->tasks()
            ->whereBetween('due_date', [$startDate, $endDate])
            ->where('status', 'In Progress')
            ->count();

        // Persentase penyelesaian dari tugas yang "ditangani" minggu ini.
        $denominator = $completed + $pendingDue + $inProgressDue;
        $percent = $denominator === 0 ? 0 : (int) round($completed * 100 / $denominator);

        $schedules = $user->schedules()->whereBetween('schedule_date', [$startDate, $endDate])->count();

        $focusMinutes = (int) $user->focusSessions()
            ->whereBetween('session_date', [$startDate, $endDate])
            ->sum('minutes');
        $focusSessions = $user->focusSessions()
            ->whereBetween('session_date', [$startDate, $endDate])
            ->count();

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
}
