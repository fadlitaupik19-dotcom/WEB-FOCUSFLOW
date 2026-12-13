<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel schedules: jadwal kegiatan milik seorang pengguna.
     */
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 255);
            $table->string('category', 100)->nullable();
            $table->text('description')->nullable();
            $table->date('schedule_date');
            $table->time('schedule_time')->nullable();
            // Pengingat muncul sekian menit sebelum jadwal (null = tidak ada).
            $table->unsignedInteger('reminder_minutes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'schedule_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
    }
};
