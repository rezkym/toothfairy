<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 20)->unique();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('appointment_session_id')->constrained()->restrictOnDelete();
            $table->string('source', 20);
            $table->string('status', 30);
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->unsignedSmallInteger('queue_number')->nullable();
            $table->unsignedSmallInteger('sort_order')->nullable();
            $table->dateTime('checked_in_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancellation_reason', 255)->nullable();
            $table->foreignId('rescheduled_from_appointment_id')->nullable()->constrained('appointments')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['appointment_session_id', 'queue_number']);
            $table->index(['appointment_session_id', 'status']);
            $table->index(['patient_id', 'status']);
            $table->index(['appointment_session_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
