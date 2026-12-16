<?php

namespace App\Http\Requests\Admin;

use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class UpdateDoctorBranchesRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('updateBranches', $this->route('doctor'));
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'branch_ids' => ['present', 'array'],
            // Admin cabang hanya mengirim cabang yang ia pegang; id lain mendapat pesan yang sama dengan id tidak ada [D-628 butir 3].
            'branch_ids.*' => ['bail', 'required', 'integer', 'distinct', $this->branchRule()],
        ];
    }

    private function branchRule(): Exists
    {
        $rule = Rule::exists('branches', 'id')->where('is_active', true);

        return $this->user()?->isBranchScopedAdmin() === true ? $rule->whereIn('id', $this->user()->activeAdminBranchIds()) : $rule;
    }
}
