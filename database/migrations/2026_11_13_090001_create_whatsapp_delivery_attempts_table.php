<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('otp_challenge_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id');
            $table->unsignedTinyInteger('attempt_number');
            $table->string('delivery_state', 30);
            $table->string('error_code', 50)->nullable();
            $table->timestamps();

            $table->unique(['request_id', 'attempt_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_delivery_attempts');
    }
};
