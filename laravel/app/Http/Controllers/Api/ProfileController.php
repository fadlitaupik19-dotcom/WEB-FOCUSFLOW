<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * ProfileController - API Pengelolaan Profil milik pengguna yang login.
 *
 * Alamat: backend/api/profile.php
 *   GET                      -> menampilkan profil (nama, email, kategori, foto, tanggal daftar)
 *   PUT  (JSON)              -> mengubah nama dan email (email harus unik)
 *   POST ?action=password    -> mengubah kata sandi (wajib kata sandi lama)
 *   POST ?action=photo       -> mengunggah foto profil (multipart: field "photo")
 *   POST ?action=remove_photo-> menghapus foto profil
 *
     * Foto hanya boleh gambar JPG/PNG/WebP maksimal 2 MB, diperiksa dengan
     * getimagesize() di server, lalu disimpan dengan nama acak ke
     * public/frontend/uploads/profiles (folder yang sama seperti versi sebelumnya).
 */
class ProfileController extends Controller
{
    /** Semua aksi API profil (dipanggil sesuai metode HTTP request). */
    public function handle(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Anda harus login terlebih dahulu.'], 401);
        }

        $action = $request->query('action', '');

        if ($request->method() === 'GET') {
            // Tampilkan profil pengguna yang sedang login.
            return response()->json(['success' => true, 'data' => $this->profileToArray($user)]);

        } elseif ($request->method() === 'PUT') {
            // Ubah nama dan email. Body JSON: name, email.
            $data = $request->json()->all();
            $name = Validation::cleanText($data, 'name', 100);
            if ($name === null || $name === '') {
                return response()->json(['success' => false, 'error' => 'Nama wajib diisi (maksimal 100 karakter).'], 400);
            }

            $emailRaw = $data['email'] ?? '';
            if (!is_string($emailRaw)) {
                return response()->json(['success' => false, 'error' => 'Email tidak valid.'], 400);
            }
            $email = strtolower(trim($emailRaw));
            if (!Validation::isValidEmail($email)) {
                return response()->json(['success' => false, 'error' => 'Format email tidak valid.'], 400);
            }

            // Email tidak boleh dipakai akun lain.
            if (User::where('email', $email)->where('id', '<>', $user->id)->exists()) {
                return response()->json(['success' => false, 'error' => 'Email sudah dipakai akun lain.'], 409);
            }

            $user->update(['name' => $name, 'email' => $email]);
            return response()->json([
                'success' => true,
                'message' => 'Profil berhasil diperbarui.',
                'data' => $this->profileToArray($user->fresh()),
            ]);

        } elseif ($request->method() === 'POST' && $action === 'password') {
            // Ganti kata sandi: wajib membuktikan kata sandi lama dulu.
            // Body JSON: old_password, new_password, confirm_password.
            $data = $request->json()->all();
            $oldPassword = $data['old_password'] ?? '';
            $newPassword = $data['new_password'] ?? '';
            $confirmPassword = $data['confirm_password'] ?? '';
            if (!is_string($oldPassword) || !is_string($newPassword) || !is_string($confirmPassword)) {
                return response()->json(['success' => false, 'error' => 'Data yang dikirim tidak valid.'], 400);
            }
            if ($oldPassword === '' || $newPassword === '') {
                return response()->json(['success' => false, 'error' => 'Kata sandi lama dan baru wajib diisi.'], 400);
            }
            if (!Validation::isValidNewPassword($newPassword)) {
                return response()->json(['success' => false, 'error' => strlen($newPassword) < 6 ? 'Kata sandi baru minimal 6 karakter.' : 'Kata sandi baru maksimal 72 karakter.'], 400);
            }
            if ($newPassword !== $confirmPassword) {
                return response()->json(['success' => false, 'error' => 'Konfirmasi kata sandi baru tidak sama.'], 400);
            }

            if (!Hash::check($oldPassword, $user->password_hash)) {
                return response()->json(['success' => false, 'error' => 'Kata sandi lama salah.'], 401);
            }
            if (Hash::check($newPassword, $user->password_hash)) {
                return response()->json(['success' => false, 'error' => 'Kata sandi baru tidak boleh sama dengan yang lama.'], 400);
            }

            $user->update(['password_hash' => Hash::make($newPassword)]);
            return response()->json(['success' => true, 'message' => 'Kata sandi berhasil diubah.']);

        } elseif ($request->method() === 'POST' && $action === 'photo') {
            // Unggah foto profil (multipart/form-data, field bernama "photo").
            $file = $request->file('photo');
            if ($file === null) {
                return response()->json(['success' => false, 'error' => 'Belum ada berkas foto yang dikirim.'], 400);
            }
            if ($file->getError() !== UPLOAD_ERR_OK) {
                return response()->json(['success' => false, 'error' => 'Berkas foto gagal diunggah.'], 400);
            }
            // Batas ukuran 2 MB.
            if ($file->getSize() <= 0 || $file->getSize() > 2000000) {
                return response()->json(['success' => false, 'error' => 'Ukuran foto maksimal 2 MB.'], 400);
            }
            // Jenis gambar diperiksa dari isi berkas (bukan nama/ekstensi kiriman).
            $imageInfo = @getimagesize($file->getRealPath());
            $allowedTypes = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp'];
            if ($imageInfo === false || !isset($allowedTypes[$imageInfo['mime']])) {
                return response()->json(['success' => false, 'error' => 'Foto harus berformat JPG, PNG, atau WebP.'], 400);
            }

            $directory = $this->photoDirectory();
            if (!is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            // Nama berkas acak supaya tidak bentrok dan sulit ditebak pengguna lain.
            $newName = 'profile-' . $user->id . '-' . bin2hex(random_bytes(8)) . $allowedTypes[$imageInfo['mime']];
            try {
                $file->move($directory, $newName);
            } catch (\Throwable $e) {
                return response()->json(['success' => false, 'error' => 'Foto gagal disimpan. Silakan coba lagi.'], 500);
            }

            $oldName = $user->photo_path ?? '';
            $user->update(['photo_path' => $newName]);

            // Foto lama (milik pengguna ini) dihapus agar folder tidak menumpuk.
            if ($oldName !== '' && $oldName !== $newName && is_file($directory . '/' . basename($oldName))) {
                unlink($directory . '/' . basename($oldName));
            }

            return response()->json([
                'success' => true,
                'message' => 'Foto profil berhasil diperbarui.',
                'data' => $this->profileToArray($user->fresh()),
            ]);

        } elseif ($request->method() === 'POST' && $action === 'remove_photo') {
            // Hapus foto profil pengguna ini.
            $oldName = $user->photo_path ?? '';
            $user->update(['photo_path' => null]);
            if ($oldName !== '' && is_file($this->photoDirectory() . '/' . basename($oldName))) {
                unlink($this->photoDirectory() . '/' . basename($oldName));
            }
            return response()->json([
                'success' => true,
                'message' => 'Foto profil berhasil dihapus.',
                'data' => $this->profileToArray($user->fresh()),
            ]);

        } else {
            return response()->json(['success' => false, 'error' => 'Metode atau aksi tidak digunakan.'], 405);
        }
    }

    /** Folder tempat foto profil disimpan (bisa dibuka langsung oleh browser). */
    private function photoDirectory(): string
    {
        return public_path('frontend/uploads/profiles');
    }

    /** Mengubah model pengguna menjadi format yang dipakai JavaScript frontend. */
    private function profileToArray(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'category' => $user->category,
            'photo_path' => $user->photo_path ?? '',
            'created_at' => $user->created_at ? $user->created_at->format('Y-m-d H:i:s') : '',
        ];
    }
}
