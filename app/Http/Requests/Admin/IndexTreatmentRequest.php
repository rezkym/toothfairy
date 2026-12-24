<?php

namespace App\Http\Requests\Admin;

use App\Models\Treatment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexTreatmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Treatment::class) ?? false;
    }

    /** @return array<string, array<int, ValidationRule|string|\Stringable>> */
    public function rules(): array
    {
        // Saring per cabang hanya untuk Superadmin; daftar Admin cabang sudah terbatas pada cabangnya.
        return [
            'branch_id' => $this->user()?->can('manageAll', Treatment::class) === true
                ? ['nullable', 'integer', Rule::exists('branches', 'id')]
                : ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('treatments.attributes');
    }
}
