<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FocusSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'minutes',
        'session_date',
    ];

    protected $casts = [
        'minutes' => 'integer',
        'session_date' => 'date',
    ];

    // Sesi fokus selalu milik satu pengguna.
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
