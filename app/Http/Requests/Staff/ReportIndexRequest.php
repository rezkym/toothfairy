<?php

namespace App\Http\Requests\Staff;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * D-208/D-209: query laporan; period saja memilih rentang bawaan zona klinik, rentang manual dipakai persis.
 */
class ReportIndexRequest extends FormRequest
{
    private const PERIODS = ['day', 'week', 'month'];

    private const MAX_RANGE_DAYS = 366;

    public function authorize(): bool
    {
        return Gate::authorize('reports.view')->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::in(self::PERIODS)],
            'date_from' => ['nullable', 'required_with:date_to', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_with:date_from', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'doctor_id' => ['nullable', 'integer'], 'branch_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(AppointmentStatus::class)],
            'source' => ['nullable', Rule::enum(AppointmentSource::class)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['period' => 'periode', 'date_from' => 'tanggal mulai', 'date_to' => 'tanggal akhir',
            'doctor_id' => 'dokter', 'branch_id' => 'cabang', 'status' => 'status', 'source' => 'sumber'];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $this->ensureRangeWithinLimit($validator);
            if ($validator->errors()->isNotEmpty() || (! $this->filled('doctor_id') && ! $this->filled('branch_id'))) {
                return;
            }
            $this->ensureWithinScope();
        }];
    }

    /** @return array{period: 'day'|'week'|'month', date_from: string, date_to: string, branch_id: int|null, doctor_id: int|null, status: string|null, source: string|null} */
    public function filters(): array
    {
        $period = $this->period();
        [$from, $to] = $this->filled('date_from') ? [$this->string('date_from')->toString(), $this->string('date_to')->toString()] : $this->periodRange($period);

        return [
            'period' => $period, 'date_from' => $from, 'date_to' => $to,
            'branch_id' => $this->filled('branch_id') ? $this->integer('branch_id') : null,
            'doctor_id' => $this->filled('doctor_id') ? $this->integer('doctor_id') : null,
            'status' => $this->filled('status') ? $this->string('status')->toString() : null,
            'source' => $this->filled('source') ? $this->string('source')->toString() : null,
        ];
    }

    /** @return 'day'|'week'|'month' */
    private function period(): string
    {
        // Nilai sudah divalidasi Rule::in; tanpa period = minggu ini (D-209).
        return match ($this->input('period')) {
            'day' => 'day',
            'month' => 'month',
            default => 'week',
        };
    }

    /** @return array{0: string, 1: string} */
    private function periodRange(string $period): array
    {
        $timezone = config()->string('clinic.timezone');
        $today = ClinicClock::toBranchTimezone(CarbonImmutable::now('UTC'), $timezone)->startOfDay();
        [$from, $to] = match ($period) {
            'day' => [$today, $today],
            'month' => [$today->startOfMonth(), $today->endOfMonth()],
            default => [$today->startOfWeek(CarbonInterface::MONDAY), $today->endOfWeek(CarbonInterface::SUNDAY)],
        };

        return [$from->toDateString(), $to->toDateString()];
    }

    private function ensureRangeWithinLimit(Validator $validator): void
    {
        if (! $this->filled('date_from')) {
            return;
        }
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $this->string('date_from')->toString());
        $limit = $from->addDays(self::MAX_RANGE_DAYS - 1)->toDateString();
        if ($this->string('date_to')->toString() > $limit) {
            $validator->errors()->add('date_to', trans('validation.before_or_equal', ['attribute' => $this->attributes()['date_to'], 'date' => $limit]));
        }
    }

    private function ensureWithinScope(): void
    {
        if ($this->user()->hasRole('superadmin')) {
            if ($this->filled('doctor_id')) {
                Doctor::query()->findOrFail($this->integer('doctor_id'));
            }
            if ($this->filled('branch_id')) {
                Branch::query()->findOrFail($this->integer('branch_id'));
            }

            return;
        }

        DoctorBranch::query()->operableBy($this->user(), 'reports.view')
            ->when($this->filled('doctor_id'), fn ($query) => $query->where('doctor_id', $this->integer('doctor_id')))
            ->when($this->filled('branch_id'), fn ($query) => $query->where('branch_id', $this->integer('branch_id')))->firstOrFail();
    }
}
