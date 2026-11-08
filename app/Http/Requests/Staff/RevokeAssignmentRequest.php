<?php

namespace App\Http\Requests\Staff;

use App\Models\DoctorAssistantAssignment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RevokeAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof DoctorAssistantAssignment && Gate::authorize('revoke', $assignment)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [];
    }
}
