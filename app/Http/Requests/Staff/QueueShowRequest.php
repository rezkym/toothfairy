<?php

namespace App\Http\Requests\Staff;

use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class QueueShowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewQueue', Appointment::class)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['session_id' => ['nullable', 'integer']];
    }

    public function sessionId(): ?int
    {
        return $this->filled('session_id') ? $this->integer('session_id') : null;
    }
}
