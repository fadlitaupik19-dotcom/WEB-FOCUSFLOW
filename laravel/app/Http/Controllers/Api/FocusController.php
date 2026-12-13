<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FocusSession;
use App\Support\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * FocusController - API sesi Mode Fokus milik pengguna yang sedang login.
 *
 * Alamat: backend/api/focus.php
 *   POST -> mencatat satu sesi fokus selesai (body JSON: minutes, date)
 *   GET  -> menampilkan sesi fokus milik pengguna (terbaru dulu)
 *
 * Hanya sesi yang benar-benar selesai (timer mencapai nol di focus.js)
 * yang dicatat ke sini; sesi yang dijeda/reset tidak pernah sampai.
 */
class FocusController extends Controller
{
    /** Semua aksi API fokus (dipanggil sesuai metode HTTP request). */
    public function handle(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Anda harus login terlebih dahulu.'], 401);
        }

        switch ($request->method()) {
            case 'POST':
                // CREATE: simpan satu sesi fokus yang baru selesai.
                $data = $request->json()->all();

                // Durasi sesi harus bilangan bulat 1-1440 menit (maksimal sehari).
                $minutes = $data['minutes'] ?? null;
                if (is_string($minutes) && preg_match('/^\d+$/', $minutes)) $minutes = (int) $minutes;
                if (!is_int($minutes) || $minutes < 1 || $minutes > 1440) {
                    return response()->json(['success' => false, 'error' => 'Durasi sesi fokus tidak valid (1-1440 menit).'], 400);
                }

                // Tanggal sesi: bila dikirim harus valid, bila tidak dipakai hari ini.
                $date = $data['date'] ?? now()->toDateString();
                if (!Validation::isValidDate($date)) {
                    return response()->json(['success' => false, 'error' => 'Tanggal sesi tidak valid (format YYYY-MM-DD).'], 400);
                }

                $session = $user->focusSessions()->create([
                    'minutes' => $minutes,
                    'session_date' => $date,
                ]);

                return response()->json(['success' => true, 'data' => [
                    'id' => (int) $session->id,
                    'minutes' => $minutes,
                    'date' => $date,
                ]], 201);

            case 'GET':
                // READ: tampilkan sesi fokus milik pengguna ini saja.
                $sessions = $user->focusSessions()
                    ->orderByDesc('session_date')
                    ->orderByDesc('id')
                    ->limit(100)
                    ->get()
                    ->map(fn (FocusSession $session) => [
                        'id' => (int) $session->id,
                        'minutes' => (int) $session->minutes,
                        'date' => $session->session_date ? $session->session_date->format('Y-m-d') : '',
                    ])
                    ->values();
                return response()->json(['success' => true, 'data' => $sessions]);

            default:
                return response()->json(['success' => false, 'error' => 'Metode tidak digunakan.'], 405);
        }
    }
}
