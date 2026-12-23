<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periodontal_tooth_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('tooth_number');
            $table->unsignedInteger('version');
            $table->timestamps();

            $table->unique(['visit_id', 'tooth_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periodontal_tooth_versions');
    }
};
