<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odontogram_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('tooth_number');
            $table->string('surface', 20)->nullable();
            $table->foreignId('tooth_condition_id')->constrained()->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'tooth_number']);
            $table->index('visit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odontogram_entries');
    }
};
