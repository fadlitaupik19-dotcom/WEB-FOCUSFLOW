<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * AuthController - Login, registrasi, logout, dan cek sesi.
 *
 * Alamat sama seperti versi PHP native (backend/auth/*.php) supaya
 * frontend tidak perlu diubah:
 *   POST backend/auth/login.php
 *   POST backend/auth/register.php
 *   GET  backend/auth/logout.php
 *   GET  backend/auth/check.php
 *
 * Endpoint ini mendukung dua cara pemakaian seperti sebelumnya:
 *   1. Fetch API JavaScript (Accept: application/json) -> jawaban JSON.
 *   2. Submit form biasa tanpa JavaScript -> redirect ke halaman.
 */
class AuthController extends Controller
{
    // Hash bcrypt palsu untuk menyamakan waktu proses saat email tidak
    // ditemukan, supaya email terdaftar tidak bisa ditebak dari kecepatan.
    private const DUMMY_PASSWORD_HASH = '$2y$10$.5oQoT/w4r7DvGKth/uxDOjFjzW7ofyEORqcLpowUvPAXYhpu4WUy';

    /** Pemanggil memakai JSON bila meminta Accept: application/json (Fetch API). */
    private function wantsJson(Request $request): bool
    {
        return strpos($request->header('Accept', ''), 'application/json') !== false;
    }

    /** Menolak autentikasi: JSON untuk Fetch API, redirect untuk form biasa. */
    private function fail(Request $request, int $status, string $message, string $page)
    {
        if ($this->wantsJson($request)) {
            return response()->json(['success' => false, 'error' => $message], $status);
        }
        return redirect()->to('/frontend/' . $page . '?error=' . urlencode($message));
    }

    /** Format data pengguna yang dikirim ke frontend (tanpa kata sandi). */
    private function userData(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'category' => $user->category,
            'photo_path' => $user->photo_path ?? '',
        ];
    }

    /** login.php - Memeriksa email dan kata sandi (POST dari form login.html). */
    public function login(Request $request)
    {
        if ($request->method() !== 'POST') {
            return $this->fail($request, 400, 'Silakan isi formulir login terlebih dahulu.', 'login.html');
        }

        $emailRaw = $request->input('email', '');
        $password = $request->input('password', '');

        // Validasi backend: email dan kata sandi wajib berupa teks dan tidak kosong.
        if (!is_string($emailRaw) || !is_string($password) || trim($emailRaw) === '' || $password === '') {
            return $this->fail($request, 400, 'Email dan kata sandi wajib diisi.', 'login.html');
        }
        $email = strtolower(trim($emailRaw));

        // Format email yang jelas-jelas salah diperlakukan sama seperti
        // kredensial salah (401) agar akun tidak bisa ditebak satu per satu.
        if (!Validation::isValidEmail($email)) {
            return $this->fail($request, 401, 'Email atau kata sandi salah.', 'login.html');
        }

        $user = User::where('email', $email)->first();

        // password Hash::check membandingkan kata sandi dengan hash di database.
        // Bila email tidak ada, verifikasi tetap dijalankan terhadap hash dummy.
        $passwordOk = Hash::check($password, $user->password_hash ?? self::DUMMY_PASSWORD_HASH);
        if (!$user || !$passwordOk) {
            return $this->fail($request, 401, 'Email atau kata sandi salah.', 'login.html');
        }

        // Berhasil: pertahankan status login di session Laravel.
        Auth::login($user);

        if ($this->wantsJson($request)) {
            return response()->json([
                'success' => true,
                'message' => 'Login berhasil.',
                'data' => $this->userData($user),
            ]);
        }

        return redirect()->to('/frontend/index.html');
    }

    /** register.php - Mendaftarkan pengguna baru (POST dari form register.html). */
    public function register(Request $request)
    {
        if ($request->method() !== 'POST') {
            return $this->fail($request, 400, 'Silakan isi formulir pendaftaran terlebih dahulu.', 'register.html');
        }

        $nameRaw = $request->input('name', '');
        $emailRaw = $request->input('email', '');
        $password = $request->input('password', '');
        $confirmPassword = $request->input('confirm_password', '');
        $category = $request->input('category', 'Pelajar');

        // Semua field wajib berupa teks (input array/object ditolak).
        if (!is_string($nameRaw) || !is_string($emailRaw) || !is_string($password)
            || !is_string($confirmPassword) || !is_string($category)) {
            return $this->fail($request, 400, 'Data yang dikirim tidak valid.', 'register.html');
        }

        $name = trim($nameRaw);
        $email = strtolower(trim($emailRaw));

        // Validasi di sisi server (tidak hanya mengandalkan required/minlength di HTML).
        if ($name === '') {
            return $this->fail($request, 400, 'Nama wajib diisi.', 'register.html');
        }
        if (mb_strlen($name) > 100) {
            return $this->fail($request, 400, 'Nama maksimal 100 karakter.', 'register.html');
        }
        if (!Validation::isValidEmail($email)) {
            return $this->fail($request, 400, 'Format email tidak valid.', 'register.html');
        }
        if (!Validation::isValidNewPassword($password)) {
            return $this->fail($request, 400, strlen($password) < 6
                ? 'Kata sandi minimal 6 karakter.'
                : 'Kata sandi maksimal 72 karakter.', 'register.html');
        }
        if ($password !== $confirmPassword) {
            return $this->fail($request, 400, 'Konfirmasi kata sandi tidak sama.', 'register.html');
        }
        if (!in_array($category, ['Pelajar', 'Mahasiswa', 'Adult'], true)) {
            return $this->fail($request, 400, 'Kategori pengguna tidak valid.', 'register.html');
        }

        // Setiap email hanya boleh dipakai satu akun.
        if (User::where('email', $email)->exists()) {
            return $this->fail($request, 409, 'Email sudah terdaftar. Silakan login.', 'register.html');
        }

        // Kata sandi TIDAK disimpan asli: disimpan sebagai hash.
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password_hash' => Hash::make($password),
            'category' => $category,
        ]);

        // Langsung login setelah berhasil daftar.
        Auth::login($user);

        if ($this->wantsJson($request)) {
            return response()->json([
                'success' => true,
                'message' => 'Registrasi berhasil.',
                'data' => [
                    'id' => (int) $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'category' => $user->category,
                ],
            ], 201);
        }

        return redirect()->to('/frontend/index.html');
    }

    /** logout.php - Keluar dari akun: hapus sesi lalu kembali ke halaman login. */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($this->wantsJson($request)) {
            return response()->json([
                'success' => true,
                'message' => 'Anda telah keluar. Sampai jumpa lagi!',
            ]);
        }

        return redirect()->to('/frontend/login.html?message=' . urlencode('Anda telah keluar. Sampai jumpa lagi!'));
    }

    /**
     * check.php - Mengecek status login dari session (dipakai auth-guard.js).
     *   sudah login : 200 {"success":true,  "loggedIn":true,  "user":{...}}
     *   belum login : 401 {"success":false, "loggedIn":false, "error":"..."}
     */
    public function check(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json([
                'success' => false,
                'loggedIn' => false,
                'error' => 'Anda belum login.',
            ], 401);
        }

        return response()->json([
            'success' => true,
            'loggedIn' => true,
            'user' => $this->userData($user),
        ]);
    }
}
