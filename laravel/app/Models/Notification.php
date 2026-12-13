<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'message',
        'related_type',
        'related_id',
        'scheduled_for',
        'dedupe_key',
        'is_read',
        'is_deleted',
    ];

    protected $casts = [
        'scheduled_for' => 'datetime',
        'is_read' => 'boolean',
        'is_deleted' => 'boolean',
        'related_id' => 'integer',
    ];

    // Notifikasi selalu milik satu pengguna.
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
