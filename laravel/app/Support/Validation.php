<?php

namespace App\Support;

/**
 * Validation - Pembantu validasi input bersama untuk semua API FocusFlow.
 *
 * Aturan penting: validasi SELALU dilakukan di backend (server), bukan hanya
 * di JavaScript/HTML, karena input dari pengunjung bisa diubah manual.
 * Kelas ini adalah port dari backend/config/validation.php versi PHP native,
 * dengan nama dan aturan yang sama persis.
 */
class Validation
{
    // Daftar kategori yang boleh dipakai tugas dan jadwal.
    public const ALLOWED_CATEGORIES = ['Pelajaran', 'Kegiatan', 'Tugas', 'Pribadi', 'Lainnya'];

    // Pilihan waktu pengingat dalam menit: 0 = tepat saat mulai/deadline,
    // 15/30/60 menit sebelum, 1440 = 1 hari sebelum. Kosong/null = tidak ada pengingat.
    public const ALLOWED_REMINDER_MINUTES = [0, 15, 30, 60, 1440];

    /**
     * Memeriksa teks dari body JSON: harus berupa string, lalu di-trim.
     * Mengembalikan string bersih, '' bila kunci tidak ada/null,
     * atau null bila tipe bukan string / terlalu panjang (input tidak valid).
     */
    public static function cleanText(array $data, string $key, int $maxLength = 255): ?string
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return '';
        }
        if (!is_string($data[$key])) {
            return null;
        }
        $value = trim($data[$key]);
        if (mb_strlen($value) > $maxLength) {
            return null;
        }
        return $value;
    }

    /** Memeriksa format tanggal YYYY-MM-DD yang benar-benar valid (mis. 2026-02-30 ditolak). */
    public static function isValidDate($value): bool
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        $date = \DateTime::createFromFormat('Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    }

    /** Memeriksa format jam HH:MM atau HH:MM:SS (mis. 25:00 ditolak). */
    public static function isValidTime($value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value) === 1;
    }

    /** Memeriksa format email dan batas panjang kolom email di database (100 karakter). */
    public static function isValidEmail($value): bool
    {
        return is_string($value)
            && mb_strlen($value) <= 100
            && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Memeriksa kata sandi baru: string 6 sampai 72 karakter.
     * Batas atas 72 karena password_hash() (bcrypt) hanya membaca 72 karakter pertama.
     */
    public static function isValidNewPassword($value): bool
    {
        return is_string($value) && strlen($value) >= 6 && strlen($value) <= 72;
    }

    /**
     * Mengambil id dari body JSON sebagai bilangan bulat positif.
     * Mengembalikan 0 bila id kosong / bukan angka (pemanggil menjawab 404).
     */
    public static function requestId(array $data): int
    {
        $value = $data['id'] ?? 0;
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }
        if (is_string($value) && preg_match('/^\d+$/', $value)) {
            return (int) $value;
        }
        return 0;
    }

    /**
     * Memeriksa nilai reminder_minutes dari body JSON.
     * Mengembalikan array [nilaiIntAtauNull, validBoolean].
     */
    public static function cleanReminderMinutes(array $data): array
    {
        if (!array_key_exists('reminder_minutes', $data) || $data['reminder_minutes'] === null || $data['reminder_minutes'] === '') {
            return [null, true];
        }
        $value = $data['reminder_minutes'];
        if (is_int($value) && in_array($value, self::ALLOWED_REMINDER_MINUTES, true)) {
            return [$value, true];
        }
        if (is_string($value) && preg_match('/^\d+$/', $value) && in_array((int) $value, self::ALLOWED_REMINDER_MINUTES, true)) {
            return [(int) $value, true];
        }
        return [null, false];
    }
}
