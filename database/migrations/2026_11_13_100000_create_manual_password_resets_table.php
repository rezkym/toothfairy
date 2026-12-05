<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_password_resets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('issued_by_user_id')->constrained('users')->restrictOnDelete();
            $table->char('code_hash', 64);
            $table->dateTime('expires_at');
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->dateTime('used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'used_at']);
            $table->index('code_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_password_resets');
    }
};
