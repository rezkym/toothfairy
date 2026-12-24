<?php

namespace App\Http\Requests\Admin;

use App\Models\Treatment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreTreatmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Treatment::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        if (is_string($name)) {
            $this->merge(['name' => Str::squish($name)]);
        }

        // Admin yang hanya memegang satu cabang aktif tidak perlu memilih.
        $branches = $this->user()?->activeAdminBranches() ?? collect();
        if ($this->user()?->can('manageAll', Treatment::class) === false && ! $this->filled('branch_id') && $branches->count() === 1) {
            $this->merge(['branch_id' => $branches->first()?->id]);
        }
    }

    /** @return array<string, array<int, ValidationRule|string|\Stringable>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            // Superadmin menambah untuk semua cabang; cabang yang tidak sah mendapat pesan yang sama dengan id tidak ada.
            'branch_id' => $this->user()?->can('manageAll', Treatment::class) === true
                ? ['prohibited']
                : ['bail', 'required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)
                    ->whereIn('id', $this->user()?->activeAdminBranchIds() ?? [])],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('treatments.attributes');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => trans('treatments.name.required'),
            'name.max' => trans('treatments.name.max', ['max' => 100]),
            'branch_id.required' => trans('treatments.branch.required'),
            'branch_id.integer' => trans('treatments.branch.unavailable'),
            'branch_id.exists' => trans('treatments.branch.unavailable'),
        ];
    }
}
