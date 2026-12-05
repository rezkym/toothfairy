<?php

use App\Actions\Audit\BackfillActivityLogBranches;
use Illuminate\Database\Migrations\Migration;

/**
 * Isi ulang satu kali baris cabang untuk catatan lama yang cabangnya PASTI (jenis A/B: properti, sesi, subject cabang) [D-244 butir 5].
 * Jenis C/D dan medical-* tidak diberi cabang. Idempoten; tidak menghapus apa pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(BackfillActivityLogBranches::class)->handle();
    }

    public function down(): void
    {
        // Baris penghubung dibuang bersama tabelnya oleh migration sebelumnya.
    }
};
