<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel notifications: riwayat pemberitahuan milik pengguna.
     * dedupe_key unik per pengguna mencegah pengingat ganda;
     * is_deleted adalah soft delete agar sync tidak menghidupkan ulang.
     */
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['deadline', 'schedule', 'overdue']);
            $table->string('title', 255);
            $table->string('message', 500);
            $table->enum('related_type', ['task', 'schedule']);
            $table->unsignedBigInteger('related_id');
            $table->dateTime('scheduled_for');
            $table->string('dedupe_key', 191);
            $table->boolean('is_read')->default(false);
            $table->boolean('is_deleted')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'is_deleted', 'scheduled_for']);
            $table->unique(['user_id', 'dedupe_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
