<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_record_visibilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_record_id')->constrained()->restrictOnDelete();
            $table->string('field_key', 30);
            $table->boolean('is_visible_to_patient');
            $table->foreignId('changed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['medical_record_id', 'field_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_record_visibilities');
    }
};
