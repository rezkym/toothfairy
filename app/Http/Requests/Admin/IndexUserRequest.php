<?php

namespace App\Http\Requests\Admin;

use App\Actions\Admin\UpdateUserAccess;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class IndexUserRequest extends PagedSearchListRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', User::class) ?? false;
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [...parent::rules(), 'role' => ['nullable', 'string', Rule::in(array_keys(UpdateUserAccess::ROLE_LABELS))]];
    }
}
