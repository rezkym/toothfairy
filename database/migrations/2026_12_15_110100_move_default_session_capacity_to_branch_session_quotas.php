<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string GLOBAL_KEY = 'default_session_capacity';

    /**
     * Memindahkan kuota default global ke kuota per cabang sekali jalan [D-623 butir b]: kuota awal tiap cabang = nilai global
     * tersimpan (hilang = bawaan kuota awal), batas maksimal = bawaan batas, kecuali nilai lama lebih besar (maka batas = nilai lama
     * agar kuota yang sudah dipakai tetap sah). Cabang yang sudah punya baris tidak diubah. Baris global lalu dihapus.
     */
    public function up(): void
    {
        $default = config()->integer('clinic.session_quota.initial_capacity');
        $maxDefault = config()->integer('clinic.session_quota.max_capacity');
        $stored = DB::table('system_settings')->where('key', self::GLOBAL_KEY)->value('value');
        $initial = $stored === null ? $default : (int) json_decode((string) $stored, true);
        $now = now();

        $branchIds = DB::table('branches')->whereNotIn('id', DB::table('branch_session_quotas')->select('branch_id'))->orderBy('id')->pluck('id');
        foreach ($branchIds as $branchId) {
            DB::table('branch_session_quotas')->insert([
                'branch_id' => $branchId,
                'initial_capacity' => $initial,
                'max_capacity' => max($maxDefault, $initial),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('system_settings')->where('key', self::GLOBAL_KEY)->delete();
    }

    /** Memulihkan baris global dari kuota awal cabang dengan id terkecil (tanpa cabang: bawaan kuota awal). */
    public function down(): void
    {
        $firstBranchId = DB::table('branches')->min('id');
        $initial = $firstBranchId === null ? null : DB::table('branch_session_quotas')->where('branch_id', $firstBranchId)->value('initial_capacity');
        $now = now();

        DB::table('system_settings')->updateOrInsert(
            ['key' => self::GLOBAL_KEY],
            ['value' => json_encode((int) ($initial ?? config()->integer('clinic.session_quota.initial_capacity'))), 'created_at' => $now, 'updated_at' => $now],
        );
    }
};
