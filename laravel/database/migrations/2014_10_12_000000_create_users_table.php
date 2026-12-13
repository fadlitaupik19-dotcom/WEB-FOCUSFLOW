<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('email', 100)->unique();
            // Kata sandi disimpan sebagai hash (kolom lama: password_hash).
            $table->string('password_hash', 255);
            $table->enum('category', ['Pelajar', 'Mahasiswa', 'Adult'])->default('Pelajar');
            // Nama berkas foto profil; berkasnya di frontend/uploads/profiles.
            $table->string('photo_path', 255)->nullable();
            // Target fokus harian (menit) untuk statistik Pomodoro.
            $table->unsignedInteger('daily_focus_target_minutes')->default(120);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
