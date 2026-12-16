<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const VISIBLE_DIGITS = 4;

    /** NIK yang terisi hanya milik satu pasien (domains/01-auth-account/data.md §1). NIK ganda dirapikan petugas, bukan oleh migration. */
    public function up(): void
    {
        $duplicates = $this->duplicates();
        if ($duplicates !== '') {
            throw new RuntimeException("Migration berhenti tanpa mengubah data: ada NIK yang dipakai lebih dari satu pasien.\n".$duplicates);
        }

        Schema::table('patients', function (Blueprint $table) {
            $table->unique('nik', 'patients_nik_unique');
            $table->dropIndex('patients_nik_index');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->index('nik', 'patients_nik_index');
            $table->dropUnique('patients_nik_unique');
        });
    }

    /** Satu baris per NIK ganda: NIK tersamar, ID, dan No. RM tiap pasien; kosong bila tidak ada. */
    private function duplicates(): string
    {
        $niks = DB::table('patients')->whereNotNull('nik')->groupBy('nik')->havingRaw('count(*) > 1')->pluck('nik');

        return DB::table('patients')->whereIn('nik', $niks)->orderBy('id')->get(['id', 'nik', 'medical_record_number'])->groupBy('nik')
            ->map(fn (Collection $patients, int|string $nik): string => $this->maskedNik((string) $nik).': '.$patients
                ->map(fn (stdClass $patient): string => "ID {$patient->id} (No. RM {$patient->medical_record_number})")->implode(', '))
            ->implode("\n");
    }

    private function maskedNik(string $nik): string
    {
        return $nik === '' ? 'NIK kosong' : 'NIK '.str_repeat('•', max(0, strlen($nik) - self::VISIBLE_DIGITS)).substr($nik, -self::VISIBLE_DIGITS);
    }
};
