<?php

namespace App\Http\Resources;

use App\Actions\Admin\UpdateUserAccess;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

/** @mixin User */
class AdminUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'roles' => $this->getRoleNames()->map(fn (string $role): array => [
                'name' => $role,
                'label' => UpdateUserAccess::ROLE_LABELS[$role] ?? throw new LogicException('Role pengguna tidak dikenal.'),
            ])->all(),
            'permissions' => $this->getDirectPermissions()->pluck('name')->sort()->values()->all(),
            // Cabang Admin [D-244 butir 1]: hanya akun ber-role admin; whitelist id dan nama.
            'branches' => $this->hasRole('admin')
                ? $this->adminBranches->sortBy('id')->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->values()->all()
                : [],
            'account_status' => $this->account_status->value,
            'account_status_label' => $this->account_status->label(),
            'last_login_at' => $this->last_login_at?->toISOString(),
            'can_update_access' => $request->user()?->can('updateAccess', $this->resource) ?? false,
            'can_update_status' => $request->user()?->can('updateStatus', $this->resource) ?? false,
            'can_reset_password' => $request->user()?->can('resetPassword', $this->resource) ?? false,
            'can_change_phone' => $request->user()?->can('changePhone', $this->resource) ?? false,
        ];
    }
}
