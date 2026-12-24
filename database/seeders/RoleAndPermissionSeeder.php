<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['patient', 'assistant', 'doctor', 'admin', 'superadmin'] as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }

        $rolesByPermission = [
            'appointments.book-own' => ['patient'],
            'appointments.manage' => ['assistant', 'doctor', 'admin', 'superadmin'],
            'patients.manage' => ['assistant', 'doctor', 'admin', 'superadmin'],
            'patients.move-account' => ['assistant', 'doctor', 'admin', 'superadmin'],
            'schedules.manage' => ['assistant', 'doctor', 'admin', 'superadmin'],
            'queue.manage' => ['assistant', 'doctor', 'admin', 'superadmin'],
            'medical-records.view' => ['assistant', 'doctor', 'superadmin'],
            'medical-records.edit' => ['doctor'],
            'medical-records.request-change' => ['assistant'],
            'medical-files.manage' => ['assistant', 'doctor'],
            'assistants.manage' => ['doctor'],
            'reports.view' => ['assistant', 'doctor', 'admin', 'superadmin'],
            'reports.export' => ['assistant', 'doctor', 'admin', 'superadmin'],
            'users.manage' => ['admin', 'superadmin'],
            'branches.manage' => ['admin', 'superadmin'],
            'settings.manage' => ['superadmin'],
            'consent-texts.manage' => ['superadmin'],
            'audit-log.view' => ['assistant', 'doctor', 'admin', 'superadmin'],
            'whatsapp.manage' => ['superadmin'],
        ];

        foreach (array_keys($rolesByPermission) as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        // DatabaseSeeder kit menonaktifkan model events, sehingga cache harus dibersihkan sebelum pemberian izin.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($rolesByPermission as $permissionName => $roleNames) {
            foreach ($roleNames as $roleName) {
                Role::findByName($roleName, 'web')->givePermissionTo($permissionName);
            }
        }
    }
}
