<?php

namespace App\Http\Requests\Staff;

use App\Concerns\ManualResetIssueRules;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StorePatientPasswordResetRequest extends FormRequest
{
    use ManualResetIssueRules;

    public function authorize(): Response
    {
        return Gate::inspect('resetPasswordForStaff', $this->route('patient'));
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return $this->issueRules();
    }
}
