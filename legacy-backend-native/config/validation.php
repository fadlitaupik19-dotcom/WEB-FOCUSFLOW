<?php
// validation.php - Pembantu validasi input bersama untuk semua endpoint PHP
//
// Aturan penting: validasi SELALU dilakukan di backend (server), bukan hanya
// di JavaScript/HTML, karena input dari pengunjung bisa diubah manual.
//
// Cara pakai:
//   require_once __DIR__ . '/../config/validation.php';
//   $name = cleanTextValue($data, 'name', 255); // null bila tipe/panjang salah

// Memeriksa teks dari body JSON: harus berupa string, lalu di-trim.
// Mengembalikan string bersih, '' bila kunci tidak ada/null,
// atau null bila tipe bukan string / terlalu panjang (input tidak valid).
function cleanTextValue($data, $key, $maxLength = 255)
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

// Memeriksa format tanggal YYYY-MM-DD yang benar-benar valid (mis. 2026-02-30 ditolak).
function isValidDate($value)
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

// Memeriksa format jam HH:MM atau HH:MM:SS (mis. 25:00 ditolak).
function isValidTime($value)
{
    return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value) === 1;
}

// Memeriksa format email dan batas panjang kolom email di database (100 karakter).
function isValidEmail($value)
{
    return is_string($value)
        && mb_strlen($value) <= 100
        && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
}

// Memeriksa kata sandi baru: string 6 sampai 72 karakter.
// Batas atas 72 karena password_hash() (bcrypt) hanya membaca 72 karakter pertama.
function isValidNewPassword($value)
{
    return is_string($value) && strlen($value) >= 6 && strlen($value) <= 72;
}

// Mengambil id dari body JSON sebagai bilangan bulat positif.
// Mengembalikan 0 bila id kosong / bukan angka (pemanggil menjawab 404).
function requestId($data)
{
    $value = $data['id'] ?? 0;
    if (is_int($value)) return $value > 0 ? $value : 0;
    if (is_string($value) && preg_match('/^\d+$/', $value)) return (int) $value;
    return 0;
}

// Daftar kategori yang boleh dipakai tugas dan jadwal (sama di semua endpoint).
const ALLOWED_CATEGORIES = ['Pelajaran', 'Kegiatan', 'Tugas', 'Pribadi', 'Lainnya'];

// Pilihan waktu pengingat dalam menit: 0 = tepat saat mulai/deadline,
// 15/30/60 menit sebelum, 1440 = 1 hari sebelum. Kosong/null = tidak ada pengingat.
const ALLOWED_REMINDER_MINUTES = [0, 15, 30, 60, 1440];

// Memeriksa nilai reminder_minutes dari body JSON.
// Mengembalikan array [nilaiIntAtauNull, validBoolean].
function cleanReminderMinutes($data)
{
    if (!array_key_exists('reminder_minutes', $data) || $data['reminder_minutes'] === null || $data['reminder_minutes'] === '') {
        return [null, true];
    }
    $value = $data['reminder_minutes'];
    if (is_int($value) && in_array($value, ALLOWED_REMINDER_MINUTES, true)) {
        return [$value, true];
    }
    if (is_string($value) && preg_match('/^\d+$/', $value) && in_array((int) $value, ALLOWED_REMINDER_MINUTES, true)) {
        return [(int) $value, true];
    }
    return [null, false];
}
