<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_primary_superadmin')->default(false)->after('account_status');
        });

        $this->markEarliestSuperadmin();
    }

    /**
     * Instalasi yang sudah punya Superadmin: yang ber-id terkecil (status apa pun) menjadi Superadmin utama, hanya bila belum
     * ada akun bertanda [D-220 (1), D-221 b]. Tanpa Superadmin = tidak ada yang ditandai.
     */
    public function markEarliestSuperadmin(): void
    {
        if (DB::table('users')->where('is_primary_superadmin', true)->exists()) {
            return;
        }

        $earliestId = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'superadmin')->where('roles.guard_name', 'web')
            ->where('model_has_roles.model_type', 'App\Models\User')
            ->min('model_has_roles.model_id');

        if ($earliestId !== null) {
            DB::table('users')->where('id', $earliestId)->update(['is_primary_superadmin' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_primary_superadmin');
        });
    }
};
