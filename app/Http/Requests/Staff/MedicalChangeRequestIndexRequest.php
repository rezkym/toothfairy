<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\SearchListRequest;
use App\Models\MedicalChangeRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MedicalChangeRequestIndexRequest extends SearchListRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAny', MedicalChangeRequest::class)->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'required', 'string', Rule::in(['pending', 'completed'])],
            ...parent::rules(),
        ];
    }
}
