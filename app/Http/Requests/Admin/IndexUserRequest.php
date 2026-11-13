<?php

namespace App\Http\Requests\Admin;

use App\Actions\Admin\UpdateUserAccess;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', User::class) ?? false;
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', Rule::in(array_keys(UpdateUserAccess::ROLE_LABELS))],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
