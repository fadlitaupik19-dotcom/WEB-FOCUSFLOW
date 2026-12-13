<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel tasks: tugas milik seorang pengguna.
     * recurrence_* dan series_id dipakai untuk tugas berulang
     * (series_id menghubungkan semua kemunculan dalam satu rangkaian).
     */
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 255);
            $table->string('category', 100)->nullable();
            $table->text('description')->nullable();
            $table->enum('priority', ['Santai', 'Sedang', 'Penting'])->default('Sedang');
            $table->date('due_date')->nullable();
            $table->enum('status', ['Pending', 'In Progress', 'Completed'])->default('Pending');
            // Pengingat muncul sekian menit sebelum deadline (null = tidak ada).
            $table->unsignedInteger('reminder_minutes')->nullable();
            $table->enum('recurrence_type', ['none', 'daily', 'weekly', 'monthly', 'custom'])->default('none');
            $table->unsignedInteger('recurrence_interval')->nullable();
            $table->date('recurrence_end_date')->nullable();
            $table->unsignedBigInteger('series_id')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index('series_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
