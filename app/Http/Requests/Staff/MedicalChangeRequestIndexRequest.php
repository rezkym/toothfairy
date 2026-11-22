<?php

namespace App\Http\Requests\Staff;

use App\Models\MedicalChangeRequest;
use App\Support\ListSearch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MedicalChangeRequestIndexRequest extends FormRequest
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
            'q' => ['nullable', 'string', 'max:'.ListSearch::MAX_LENGTH],
        ];
    }
}
