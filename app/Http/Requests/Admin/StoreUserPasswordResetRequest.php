<?php

namespace App\Http\Requests\Admin;

use App\Concerns\ManualResetIssueRules;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreUserPasswordResetRequest extends FormRequest
{
    use ManualResetIssueRules;

    public function authorize(): Response
    {
        return Gate::inspect('resetPassword', $this->route('user'));
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return $this->issueRules();
    }
}
