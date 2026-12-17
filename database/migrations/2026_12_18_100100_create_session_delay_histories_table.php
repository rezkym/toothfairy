<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat jadwal mundur: satu baris per pasang, ubah, atau hapus per sesi; hanya ditambah, tanpa `updated_at`
     * (domains/03-schedule-sessions/data.md §session_delay_histories, D-544, D-706).
     */
    public function up(): void
    {
        Schema::create('session_delay_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_session_id')->constrained('appointment_sessions')->restrictOnDelete();
            $table->string('action', 20);
            $table->unsignedSmallInteger('old_minutes')->nullable();
            $table->unsignedSmallInteger('new_minutes')->nullable();
            $table->string('reason', 40)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('applied_to_following_sessions');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_delay_histories');
    }
};
