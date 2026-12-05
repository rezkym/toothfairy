<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periodontal_measurements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('tooth_number');
            $table->string('site', 20);
            $table->unsignedTinyInteger('probing_depth_mm')->nullable();
            $table->tinyInteger('recession_mm')->nullable();
            $table->boolean('bleeding')->default(false);
            $table->boolean('plaque')->default(false);
            $table->boolean('pus')->default(false);
            $table->boolean('tartar')->default(false);
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('superseded_at')->nullable();
            $table->timestamps();

            $table->index(['visit_id', 'superseded_at']);
            $table->index(['patient_id', 'tooth_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periodontal_measurements');
    }
};
