<?php

namespace App\Http\Requests\Staff;

use App\Models\Visit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof Visit && Gate::authorize('updateFollowUp', $visit)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string'],
        ];
    }
}
