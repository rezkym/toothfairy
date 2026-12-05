<?php

namespace App\Http\Resources;

use App\Enums\InviteStatus;
use App\Models\DoctorAssistantInvite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Whitelist daftar undangan tertunda untuk Admin/Superadmin: tanpa kode, hash, atau pembuat [D-241 butir 1].
 *
 * @mixin DoctorAssistantInvite
 */
class AssistantInviteListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'status' => InviteStatus::Pending->value, 'status_label' => InviteStatus::Pending->label(),
            'expires_at' => $this->expires_at->toISOString(),
            'can_revoke' => true,
        ];
    }
}
