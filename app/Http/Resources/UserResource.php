<?php

namespace App\Http\Resources;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'must_change_password' => $this->must_change_password,
            'account_status' => $this->account_status->value,
            'last_login_at' => $this->last_login_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'roles' => $this->getRoleNames()->values()->all(),
            // Admin tanpa cabang menerima daftar izin kosong agar menu berbasis izin tidak tampil [D-244 butir 3].
            'permissions' => $this->isAdminWithoutBranch() ? [] : $this->getPermissionsViaRoles()->pluck('name')->values()->all(),
            // D-266: kemampuan walk-in dihitung server (Policy), bukan dari peran di React.
            'can_walk_in' => $this->can('viewWalkIn', Patient::class),
        ];
    }
}
