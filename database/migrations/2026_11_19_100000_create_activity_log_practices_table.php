<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemetaan catatan audit ke praktik dokter [D-250, MT-T11.8-01]: pasangan (dokter, cabang) per catatan; `branch_id` NULL untuk
 * catatan yang berlaku di semua cabang dokter (toleransi keterlambatan). Hanya id (bukan data medis). Retensi `activity_log`
 * [D-220 (4)] menghapus baris ini lewat FK cascade; dokter dan cabang tidak pernah dihapus. UNIQUE tidak mencegah duplikat
 * saat `branch_id` NULL, jadi penulis menulis sekali per catatan dan backfill hanya memproses catatan yang belum punya baris.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log_practices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_log_id')->constrained('activity_log')->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->unique(['activity_log_id', 'doctor_id', 'branch_id'], 'alp_log_doctor_branch_unique');
            $table->index(['doctor_id', 'activity_log_id'], 'alp_doctor_log_index');
            $table->index(['doctor_id', 'branch_id'], 'alp_doctor_branch_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log_practices');
    }
};
