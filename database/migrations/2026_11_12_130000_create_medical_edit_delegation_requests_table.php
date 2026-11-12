<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_edit_delegation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->foreignId('assistant_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->json('requested_fields');
            $table->dateTime('requested_valid_until');
            $table->boolean('can_manage_visibility')->default(false);
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('review_note')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('medical_edit_delegation_id')->nullable()
                ->constrained('medical_edit_delegations', indexName: 'medical_delegation_requests_delegation_foreign')->restrictOnDelete();
            $table->timestamps();
            $table->index(['doctor_id', 'status'], 'medical_delegation_requests_doctor_status_index');
            $table->index(['assistant_user_id', 'status'], 'medical_delegation_requests_assistant_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_edit_delegation_requests');
    }
};
