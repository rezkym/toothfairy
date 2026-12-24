<?php

namespace App\Http\Requests\Staff;

use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Support\ClinicalVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $followUp = $this->route('followUp');

        return $followUp instanceof FollowUp && Gate::authorize('update', $followUp)->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'note' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'required', Rule::enum(FollowUpStatus::class)],
            ...ClinicalVersion::rules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ClinicalVersion::messages();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['status' => 'Status tindak lanjut'];
    }
}
