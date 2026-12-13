<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const string USER_TYPE = 'App\\Models\\User';

    /**
     * Pembersihan sekali [D-439, D-579]: hak akses hanya dari role, jadi SEMUA izin langsung per akun (13 izin non-klinis maupun
     * klinis, akun role apa pun atau tanpa role) dilepas. Tiap akun yang dilepas dicatat satu `update_user_access` lewat pencatat aplikasi (kelompok
     * `access`, tanpa pelaku; tautan cabang/praktik ikut dibuat; baris izin yatim, akunnya sudah tidak ada, dicatat tanpa subjek) berisi nama izin yang dilepas dan role akun saat itu; tanpa nomor HP, kode, atau data klinis.
     * Izin milik role, role akun, dan data lain tidak disentuh. Aman diulang dan aman di database kosong.
     */
    public function up(): void
    {
        foreach (['roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'activity_log'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }

        DB::transaction(function (): void {
            $released = DB::table('model_has_permissions')
                ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
                ->where('model_has_permissions.model_type', self::USER_TYPE)
                ->orderBy('model_has_permissions.model_id')
                ->get(['model_has_permissions.model_id', 'permissions.name'])
                ->groupBy('model_id');

            foreach ($released as $userId => $rows) {
                $user = User::query()->find($userId); // null untuk baris izin yatim (akun sudah tidak ada): tetap dicatat tanpa subjek.

                $roles = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->where('model_has_roles.model_type', self::USER_TYPE)->where('model_has_roles.model_id', $userId)
                    ->pluck('roles.name')->all();
                $permissions = $rows->pluck('name')->unique()->all();
                sort($roles, SORT_STRING);
                sort($permissions, SORT_STRING);

                // Lewat pencatat aplikasi agar tautan cabang/praktik ikut dibuat (`LogActivityWithBranches`); tanpa `causedBy` (migration tanpa login).
                $activity = activity('access');
                if ($user !== null) {
                    $activity->performedOn($user);
                }
                $activity->withProperties([
                    'giver_user_id' => null,
                    'receiver_user_id' => (int) $userId,
                    'scope' => ['assignment_ids' => []],
                    'before' => ['roles' => $roles, 'permissions' => $permissions],
                    'after' => ['roles' => $roles, 'permissions' => []],
                ])->log('update_user_access');
            }

            DB::table('model_has_permissions')->where('model_type', self::USER_TYPE)->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Izin langsung yang dilepas tidak dikembalikan: mengembalikannya melanggar D-439 (hak akses hanya dari role).
    }
};
