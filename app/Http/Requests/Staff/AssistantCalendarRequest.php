<?php

namespace App\Http\Requests\Staff;

use App\Models\DoctorBranch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Query `GET /staff/dashboard` varian kalender asisten (domains/08-assistant-calendar/backend.md §2, D-311); varian lama mengabaikannya. */
class AssistantCalendarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            // Tanggal apa pun yang valid diterima: kalender membaca riwayat dan masa depan.
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'view' => ['sometimes', 'in:day,week'],
            'doctor_id' => ['nullable', 'integer'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('doctor_id')) {
                return;
            }
            $operable = DoctorBranch::query()->operableBy($this->user(), 'appointments.manage')->where('doctor_id', $this->integer('doctor_id'))->exists();
            if (! $operable) {
                $validator->addFailure('doctor_id', 'in');
            }
        }];
    }

    /** `null` = bawaan hari ini di zona sumbu (zona diketahui penyusun data, bukan request). */
    public function calendarDate(): ?string
    {
        return $this->validated('date');
    }

    public function calendarView(): string
    {
        return $this->validated('view') ?? 'day';
    }

    public function calendarDoctorId(): ?int
    {
        $doctorId = $this->validated('doctor_id');

        return $doctorId === null ? null : (int) $doctorId;
    }
}
