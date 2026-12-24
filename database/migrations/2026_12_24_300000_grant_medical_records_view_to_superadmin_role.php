<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const string ROLE = 'superadmin';

    private const string PERMISSION = 'medical-records.view';

    /**
     * Superadmin boleh membaca rekam medis (domains/02-access-organization/spec.md §6.3). Instalasi yang sudah berjalan hanya
     * menjalankan `migrate`, bukan seeder. Aman diulang; database tanpa role atau permission dibiarkan (seeder yang mengisinya).
     */
    public function up(): void
    {
        $this->superadminRole()?->givePermissionTo(self::PERMISSION);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $this->superadminRole()?->revokePermissionTo(self::PERMISSION);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Role superadmin, hanya bila tabel, role, dan permission-nya sudah ada. */
    private function superadminRole(): ?Role
    {
        foreach (['roles', 'permissions', 'role_has_permissions'] as $table) {
            if (! Schema::hasTable($table)) {
                return null;
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return Permission::query()->where('name', self::PERMISSION)->where('guard_name', 'web')->exists()
            ? Role::query()->where('name', self::ROLE)->where('guard_name', 'web')->first()
            : null;
    }
};
