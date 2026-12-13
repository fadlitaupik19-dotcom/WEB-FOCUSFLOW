<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Schedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'category',
        'description',
        'schedule_date',
        'schedule_time',
        'reminder_minutes',
    ];

    protected $casts = [
        'schedule_date' => 'date',
        'reminder_minutes' => 'integer',
    ];

    // Jadwal selalu milik satu pengguna.
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
