<?php

namespace Database\Seeders;

use App\Models\FocusSession;
use App\Models\Note;
use App\Models\Schedule;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * DatabaseSeeder - Data contoh awal FocusFlow.
 * Dua akun demo (kata sandi kedua akun: demo123) untuk coba-coba.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Hash yang sama dengan versi PHP native supaya akun demo lama tetap bisa masuk.
        $demoHash = '$2y$10$.5oQoT/w4r7DvGKth/uxDOjFjzW7ofyEORqcLpowUvPAXYhpu4WUy';

        $andi = User::create([
            'name' => 'Andi',
            'email' => 'andi@contoh.id',
            'password_hash' => $demoHash,
            'category' => 'Pelajar',
        ]);

        $budi = User::create([
            'name' => 'Budi',
            'email' => 'budi@contoh.id',
            'password_hash' => $demoHash,
            'category' => 'Mahasiswa',
        ]);

        Task::create([
            'user_id' => $andi->id,
            'name' => 'Mengerjakan PR Matematika',
            'category' => 'Pelajaran',
            'priority' => 'Penting',
            'due_date' => now()->addDay()->toDateString(),
            'status' => 'Pending',
            'reminder_minutes' => 1440,
        ]);

        Task::create([
            'user_id' => $andi->id,
            'name' => 'Membaca materi ujian',
            'category' => 'Pelajaran',
            'priority' => 'Sedang',
            'due_date' => now()->addDays(3)->toDateString(),
            'status' => 'In Progress',
            'reminder_minutes' => 1440,
        ]);

        Task::create([
            'user_id' => $budi->id,
            'name' => 'Menyelesaikan laporan praktikum',
            'category' => 'Tugas',
            'priority' => 'Penting',
            'due_date' => now()->addDays(2)->toDateString(),
            'status' => 'Pending',
            'reminder_minutes' => 60,
        ]);

        Schedule::create([
            'user_id' => $andi->id,
            'title' => 'Belajar kelompok',
            'category' => 'Pelajaran',
            'schedule_date' => now()->addDay()->toDateString(),
            'schedule_time' => '16:00:00',
            'reminder_minutes' => 60,
        ]);

        Schedule::create([
            'user_id' => $budi->id,
            'title' => 'Kuliah pagi',
            'category' => 'Kegiatan',
            'schedule_date' => now()->addDay()->toDateString(),
            'schedule_time' => '08:00:00',
            'reminder_minutes' => 60,
        ]);

        FocusSession::create([
            'user_id' => $andi->id,
            'minutes' => 25,
            'session_date' => now()->toDateString(),
        ]);

        FocusSession::create([
            'user_id' => $andi->id,
            'minutes' => 50,
            'session_date' => now()->subDay()->toDateString(),
        ]);

        FocusSession::create([
            'user_id' => $budi->id,
            'minutes' => 25,
            'session_date' => now()->toDateString(),
        ]);

        Note::create([
            'user_id' => $andi->id,
            'title' => 'Ide proyek PRAKERIN',
            'content' => 'Buat jadwal belajar mingguan dan target fokus 120 menit sehari.',
        ]);

        Note::create([
            'user_id' => $andi->id,
            'title' => 'Ringkasan bab 3',
            'content' => 'Catat rumus penting lalu buat 5 soal latihan.',
        ]);

        Note::create([
            'user_id' => $budi->id,
            'title' => 'Persiapan praktikum',
            'content' => 'Bawa laptop dan kabel data cadangan.',
        ]);
    }
}
