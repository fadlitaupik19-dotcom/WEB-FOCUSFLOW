<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'category',
        'description',
        'priority',
        'due_date',
        'status',
        'reminder_minutes',
        'recurrence_type',
        'recurrence_interval',
        'recurrence_end_date',
        'series_id',
    ];

    protected $casts = [
        'due_date' => 'date',
        'recurrence_end_date' => 'date',
        'reminder_minutes' => 'integer',
        'recurrence_interval' => 'integer',
        'series_id' => 'integer',
    ];

    // Tugas selalu milik satu pengguna.
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
