<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penghubung catatan audit dengan cabang [D-244 butir 5, MT-T10.4-04]. Baris penghubung hanya berisi id catatan dan id cabang
 * (bukan data medis). Retensi `activity_log` [D-220 (4)] menghapus baris penghubung lewat FK cascade; cabang tidak pernah dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_log_id')->constrained('activity_log')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->unique(['activity_log_id', 'branch_id']);
            $table->index(['branch_id', 'activity_log_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log_branches');
    }
};
