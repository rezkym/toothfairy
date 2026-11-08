<?php

namespace App\Http\Requests\Staff;

use App\Models\DoctorAssistantInvite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RevokeAssistantInviteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invite = $this->route('invite');

        return $invite instanceof DoctorAssistantInvite && Gate::authorize('revoke', $invite)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [];
    }
}
