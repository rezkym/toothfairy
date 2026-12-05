<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Tiga belas izin non-klinis yang dulu dapat dicentang Superadmin per pengguna [D-213]; ditulis tetap agar migration mandiri. */
    private const array ASSIGNABLE_PERMISSIONS = [
        'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage', 'queue.manage',
        'reports.view', 'reports.export', 'users.manage', 'branches.manage', 'settings.manage',
        'consent-texts.manage', 'audit-log.view', 'whatsapp.manage',
    ];

    /**
     * Pembersihan sekali [D-244 P8, D-242 butir 2]: akun ber-role `admin` tidak lagi menerima izin langsung; izin langsung lama
     * (13 izin non-klinis) dilepas. Akun lain, izin klinis, dan izin milik role tidak disentuh. Aman diulang dan aman di database
     * kosong. Tanpa audit (operasi sistem satu kali).
     */
    public function up(): void
    {
        foreach (['roles', 'permissions', 'model_has_roles', 'model_has_permissions'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }

        $adminRoleIds = DB::table('roles')->where('name', 'admin')->where('guard_name', 'web')->pluck('id');
        $permissionIds = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::ASSIGNABLE_PERMISSIONS)->pluck('id');
        if ($adminRoleIds->isEmpty() || $permissionIds->isEmpty()) {
            return;
        }

        DB::table('model_has_permissions')
            ->where('model_type', 'App\\Models\\User')
            ->whereIn('permission_id', $permissionIds)
            ->whereIn('model_id', DB::table('model_has_roles')->where('model_type', 'App\\Models\\User')->whereIn('role_id', $adminRoleIds)->select('model_id'))
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Izin langsung yang dilepas tidak dikembalikan.
    }
};
