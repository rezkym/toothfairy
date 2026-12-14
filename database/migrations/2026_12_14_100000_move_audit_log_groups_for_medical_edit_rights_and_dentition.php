<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array MEDICAL_EDIT_ACTIONS = [
        'grant_medical_edit_delegation', 'revoke_medical_edit_delegation', 'request_medical_edit_delegation',
        'approve_medical_edit_delegation_request', 'reject_medical_edit_delegation_request',
    ];

    /**
     * Pemindahan sekali nama kelompok catatan audit [D-600, D-601]: lima aksi delegasi edit dari `access` ke `medical-edit-rights`, dan
     * `update_patient_dentition` dari `patients` ke `medical-records`. Hanya kolom `log_name` yang berubah; tidak ada baris yang dihapus
     * dan baris penghubung cabang/praktik tetap. Aman diulang (baris yang sudah pindah tidak cocok lagi) dan aman di database kosong.
     */
    public function up(): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        DB::table('activity_log')->where('log_name', 'access')->whereIn('description', self::MEDICAL_EDIT_ACTIONS)
            ->update(['log_name' => 'medical-edit-rights']);
        DB::table('activity_log')->where('log_name', 'patients')->where('description', 'update_patient_dentition')
            ->update(['log_name' => 'medical-records']);
    }

    /** Mengembalikan nama kelompok lama berdasarkan nama aksi; tidak ada data yang hilang. */
    public function down(): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        DB::table('activity_log')->where('log_name', 'medical-edit-rights')->whereIn('description', self::MEDICAL_EDIT_ACTIONS)
            ->update(['log_name' => 'access']);
        DB::table('activity_log')->where('log_name', 'medical-records')->where('description', 'update_patient_dentition')
            ->update(['log_name' => 'patients']);
    }
};
