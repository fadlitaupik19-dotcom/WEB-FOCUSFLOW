<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Kolom yang boleh diisi sekaligus (mass assignment).
     * Kata sandi memakai kolom lama "password_hash".
     */
    protected $fillable = [
        'name',
        'email',
        'password_hash',
        'category',
        'photo_path',
        'daily_focus_target_minutes',
    ];

    // Kolom kata sandi tidak boleh ikut terkirim dalam jawaban JSON.
    protected $hidden = [
        'password_hash',
        'remember_token',
    ];

    protected $casts = [
        'daily_focus_target_minutes' => 'integer',
    ];

    /**
     * Laravel mengambil hash kata sandi lewat getAuthPassword().
     * Karena kolom kita bernama password_hash, fungsi ini disesuaikan;
     * setelah itu Auth::attempt() bekerja seperti biasa.
     */
    public function getAuthPassword()
    {
        return $this->password_hash;
    }

    // Seorang pengguna memiliki banyak tugas, jadwal, catatan,
    // sesi fokus, dan notifikasi.
    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }

    public function notes()
    {
        return $this->hasMany(Note::class);
    }

    public function focusSessions()
    {
        return $this->hasMany(FocusSession::class);
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }
}
