<?php

namespace App\Http\Requests\Staff;

use App\Enums\SessionDelayReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Pasang atau ubah jadwal mundur (domains/05-queue/backend.md §2, §7; domains/03-schedule-sessions/spec.md §Jadwal mundur). */
class SaveSessionDelayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('manageDelay', $this->route('session'))->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'minutes' => ['bail', 'required', 'integer', 'min:1'],
            'reason' => ['bail', 'required', Rule::enum(SessionDelayReason::class)],
            'note' => [Rule::requiredIf(fn (): bool => $this->input('reason') === SessionDelayReason::Other->value), 'nullable', 'string', 'max:255'],
            'apply_to_following' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $minutes = trans('queue.delay.minutes');
        $reason = trans('queue.delay.reason');

        return [
            'minutes.required' => $minutes, 'minutes.integer' => $minutes, 'minutes.min' => $minutes,
            'reason.required' => $reason, 'reason.enum' => $reason,
            'note.required' => trans('queue.delay.note_required'),
        ];
    }

    /**
     * Isian tervalidasi untuk `SaveSessionDelay`; catatan hanya disimpan untuk alasan "Lainnya" (domains/03-schedule-sessions/data.md §1).
     *
     * @return array{minutes: int, reason: SessionDelayReason, note: ?string, apply_to_following: bool}
     */
    public function delay(): array
    {
        $reason = SessionDelayReason::from($this->validated('reason'));

        return [
            'minutes' => (int) $this->validated('minutes'),
            'reason' => $reason,
            'note' => $reason === SessionDelayReason::Other ? $this->validated('note') : null,
            'apply_to_following' => $this->boolean('apply_to_following'),
        ];
    }
}
