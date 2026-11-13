<?php

namespace App\Http\Requests\Admin;

use App\Actions\Admin\UpdateUserAccess;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserAccessRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('updateAccess', $this->route('user'));
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'roles' => ['present', 'array'],
            'roles.*' => ['string', 'distinct', Rule::in(array_keys(UpdateUserAccess::ROLE_LABELS))],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(UpdateUserAccess::ASSIGNABLE_PERMISSIONS)],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $roles = $this->input('roles');

            if (is_array($roles) && array_intersect($roles, ['doctor', 'patient']) !== []) {
                $validator->errors()->add('roles', trans('users.roles_locked'));
            }
        }];
    }
}
