<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Pilihan tindakan per catatan medis (domains/06-clinical-records/data.md §1.10); baris yang dilepas ditandai, tidak dihapus. */
    public function up(): void
    {
        Schema::create('medical_record_treatments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medical_record_id')->constrained()->restrictOnDelete();
            $table->foreignId('treatment_id')->constrained()->restrictOnDelete();
            $table->string('treatment_name', 100);
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();

            $table->index(['medical_record_id', 'superseded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_record_treatments');
    }
};
