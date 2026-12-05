<?php

namespace App\Http\Requests\Admin;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateDoctorBranchStatusRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('updatePractice', [$this->route('doctor'), $this->route('branch')]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }
}
