<?php

namespace App\Http\Requests\Staff;

use App\Support\ListPagination;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SendSessionDelayWhatsappRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('manageDelay', $this->route('session'));
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'history_ids' => ['required', 'array', 'min:1', 'max:'.ListPagination::MAX_PER_PAGE],
            'history_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /** @return list<int> */
    public function historyIds(): array
    {
        return array_map('intval', array_values($this->validated('history_ids')));
    }
}
