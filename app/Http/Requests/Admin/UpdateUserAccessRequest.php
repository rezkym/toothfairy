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
            // Cabang Admin [D-242 butir 1, D-244 butir 1]: opsional (absen = kosong); hanya cabang aktif yang ada.
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', 'distinct', Rule::exists('branches', 'id')->where('is_active', true)],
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

            $this->validateAdminRules($validator, is_array($roles) ? $roles : []);
        }];
    }

    /**
     * D-242 butir 1–2, D-244: cabang wajib bagi Admin, tidak untuk role lain; Admin tanpa izin langsung dan tidak bersama Superadmin.
     *
     * @param  array<array-key, mixed>  $roles
     */
    private function validateAdminRules(Validator $validator, array $roles): void
    {
        $isAdmin = in_array('admin', $roles, true);
        $branchIds = $this->input('branch_ids');
        $hasBranches = is_array($branchIds) && $branchIds !== [];

        if ($isAdmin && ! $hasBranches && ! $validator->errors()->has('branch_ids')) {
            $validator->errors()->add('branch_ids', trans('users.admin_branch_required'));
        }

        if (! $isAdmin && $hasBranches) {
            $validator->errors()->add('branch_ids', trans('users.branch_only_admin'));
        }

        if ($isAdmin && in_array('superadmin', $roles, true)) {
            $validator->errors()->add('roles', trans('users.admin_superadmin_conflict'));
        }

        $permissions = $this->input('permissions');
        if ($isAdmin && is_array($permissions) && $permissions !== []) {
            $validator->errors()->add('permissions', trans('users.admin_no_permissions'));
        }
    }
}
