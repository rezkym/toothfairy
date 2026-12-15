<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ingatan slot terbit dan penjaga jam mulai yang mengabaikan sesi Dibatalkan (domains/03-schedule-sessions/data.md §appointment_sessions).
     * Sesi hasil jadwal yang sudah ada diisi dari jam tersimpannya; tidak ada baris yang dihapus dan `updated_at` tidak berubah.
     */
    public function up(): void
    {
        Schema::table('appointment_sessions', function (Blueprint $table) {
            $table->dateTime('issued_starts_at')->nullable()->after('ends_at');
            $table->dateTime('issued_ends_at')->nullable()->after('issued_starts_at');
            $table->dateTime('active_starts_at')->nullable()->virtualAs("case when state = 'cancelled' then null else starts_at end")->after('issued_ends_at');
        });

        DB::table('appointment_sessions')->whereNotNull('practice_schedule_id')
            ->update(['issued_starts_at' => DB::raw('starts_at'), 'issued_ends_at' => DB::raw('ends_at')]);

        Schema::table('appointment_sessions', function (Blueprint $table) {
            // `practice_schedule_id` di urutan akhir agar indeks FK-nya tidak digantikan MySQL dan indeks ini dapat dilepas lagi.
            $table->unique(['issued_starts_at', 'issued_ends_at', 'practice_schedule_id'], 'appointment_sessions_issued_slot_unique');
            $table->unique(['doctor_id', 'active_starts_at']);
            $table->dropUnique(['doctor_id', 'starts_at']);
            $table->index(['doctor_id', 'starts_at']);
        });
    }

    /** Indeks unik lama berlaku lintas status, jadi pembalikan berhenti sebelum mengubah skema bila datanya tidak lagi memenuhinya. */
    public function down(): void
    {
        $hasSameStart = DB::table('appointment_sessions')->select('doctor_id')->groupBy('doctor_id', 'starts_at')->havingRaw('count(*) > 1')->exists();
        if ($hasSameStart) {
            throw new RuntimeException('Migration tidak dapat dibalik: ada dokter dengan dua sesi dengan jam mulai yang sama (misalnya sesi Dibatalkan dan sesi manual penggantinya).');
        }

        Schema::table('appointment_sessions', function (Blueprint $table) {
            $table->dropIndex(['doctor_id', 'starts_at']);
            $table->unique(['doctor_id', 'starts_at']);
            $table->dropUnique(['doctor_id', 'active_starts_at']);
            $table->dropUnique('appointment_sessions_issued_slot_unique');
        });
        Schema::table('appointment_sessions', function (Blueprint $table) {
            $table->dropColumn('active_starts_at');
        });
        Schema::table('appointment_sessions', function (Blueprint $table) {
            $table->dropColumn(['issued_starts_at', 'issued_ends_at']);
        });
    }
};
