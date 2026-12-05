<?php

namespace App\Http\Resources;

use App\Enums\InviteStatus;
use App\Models\DoctorAssistantInvite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DoctorAssistantInvite */
class AssistantInviteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $status = $this->status === InviteStatus::Pending && $this->expires_at->lessThanOrEqualTo(now())
            ? InviteStatus::Expired : $this->status;

        return [
            'id' => $this->id, 'masked_code' => '********',
            'branch_id' => $this->branch_id, 'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'status' => $status->value, 'status_label' => $status->label(), 'expires_at' => $this->expires_at->toISOString(),
            'can_revoke' => $this->isRevocable(),
        ];
    }
}
