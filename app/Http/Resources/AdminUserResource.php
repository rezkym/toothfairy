<?php

namespace App\Http\Resources;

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
                'label' => match ($role) {
                    'patient' => 'Pasien',
                    'assistant' => 'Asisten',
                    'doctor' => 'Dokter',
                    'admin' => 'Admin',
                    'superadmin' => 'Superadmin',
                    default => throw new LogicException('Role pengguna tidak dikenal.'),
                },
            ])->all(),
            'account_status' => $this->account_status->value,
            'account_status_label' => $this->account_status->label(),
            'last_login_at' => $this->last_login_at?->toISOString(),
        ];
    }
}
