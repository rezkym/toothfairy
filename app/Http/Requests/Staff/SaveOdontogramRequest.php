<?php

namespace App\Http\Requests\Staff;

use App\Models\Visit;
use App\Support\OdontogramEntries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class SaveOdontogramRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof Visit && Gate::authorize('updateOdontogram', $visit)->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return OdontogramEntries::rules('entries');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return OdontogramEntries::messages('entries');
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [fn (Validator $validator) => OdontogramEntries::addDuplicateErrors($validator, 'entries')];
    }
}
