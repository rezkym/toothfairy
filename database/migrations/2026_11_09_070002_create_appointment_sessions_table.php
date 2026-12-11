<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('practice_schedule_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('capacity');
            $table->string('state', 20)->default('open');
            // FK sirkular ke appointments ditambahkan di T4.1 (03-data-model.md §4).
            $table->unsignedBigInteger('current_appointment_id')->nullable();
            $table->unsignedInteger('queue_version')->default(0);
            $table->timestamps();

            $table->unique(['doctor_id', 'starts_at']);
            $table->index(['branch_id', 'starts_at']);
            $table->index(['doctor_id', 'branch_id', 'starts_at', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_sessions');
    }
};
