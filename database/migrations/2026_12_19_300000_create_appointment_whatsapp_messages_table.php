<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->char('request_id', 36)->unique();
            // Indeks gabungan lebih dulu agar FK `appointment_id` memakainya, bukan indeks tersendiri.
            $table->index(['appointment_id', 'created_at']);
            $table->foreignId('appointment_id')->constrained()->restrictOnDelete();
            $table->string('type', 40);
            $table->string('recipient_role', 20);
            $table->string('destination_masked', 20);
            $table->string('sender', 40)->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('appointment_status', 30);
            $table->foreignId('appointment_session_id')->constrained()->restrictOnDelete();
            $table->dateTime('session_starts_at');
            $table->dateTime('session_ends_at');
            $table->dateTime('failure_notified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_whatsapp_messages');
    }
};
