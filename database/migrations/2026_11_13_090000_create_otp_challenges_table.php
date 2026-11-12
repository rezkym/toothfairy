<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('phone', 20);
            $table->string('otp_hash', 255);
            $table->dateTime('expires_at');
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->string('status', 20)->default('pending');
            $table->dateTime('verified_at')->nullable();
            $table->char('reset_token_hash', 64)->nullable();
            $table->dateTime('reset_token_expires_at')->nullable();
            $table->dateTime('used_at')->nullable();
            $table->timestamps();

            $table->index(['phone', 'created_at']);
            $table->index('reset_token_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_challenges');
    }
};
