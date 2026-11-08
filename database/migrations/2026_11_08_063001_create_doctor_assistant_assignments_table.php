<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_assistant_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->foreignId('assistant_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_assistant_invite_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 30)->default('pending_configuration');
            $table->timestamp('configured_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['doctor_id', 'assistant_user_id', 'branch_id'], 'doctor_assistant_assignments_scope_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_assistant_assignments');
    }
};
