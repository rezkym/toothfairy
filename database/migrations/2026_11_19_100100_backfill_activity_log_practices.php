<?php

use App\Actions\Audit\BackfillActivityLogPractices;
use Illuminate\Database\Migrations\Migration;

/**
 * Isi ulang satu kali pemetaan praktik untuk catatan lama jenis D-250 yang sumbernya tersimpan di catatan itu sendiri atau tidak
 * berubah (properti, kunjungan, sesi). Idempoten; tidak menghapus apa pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(BackfillActivityLogPractices::class)->handle();
    }

    public function down(): void
    {
        // Baris pemetaan dibuang bersama tabelnya oleh migration sebelumnya.
    }
};
