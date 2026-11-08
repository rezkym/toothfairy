<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_edit_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->foreignId('assistant_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->json('allowed_fields');
            $table->boolean('can_manage_visibility')->default(false);
            $table->dateTime('valid_until');
            $table->string('status', 20)->default('active');
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['assistant_user_id', 'doctor_id', 'status'], 'medical_edit_delegations_assistant_doctor_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_edit_delegations');
    }
};
