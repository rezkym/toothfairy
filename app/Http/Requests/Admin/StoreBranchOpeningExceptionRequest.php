<?php

namespace App\Http\Requests\Admin;

use App\Models\Branch;
use App\Models\BranchOpeningHour;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

/**
 * Pengecualian jam buka per tanggal: tanggal hari ini lokal cabang atau sesudahnya, unik per cabang; "buka lebih lama" harus mencakup
 * jam mingguan hari itu dan lebih panjang [D-619, D-622]. Dipakai ulang oleh ubah (`UpdateBranchOpeningExceptionRequest`).
 */
class StoreBranchOpeningExceptionRequest extends FormRequest
{
    protected const MAX_REASON_LENGTH = 255;

    public function authorize(): Response
    {
        return Gate::inspect('manageOpeningHours', $this->branch());
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('is_closed') !== null) {
            $this->merge(['is_closed' => filter_var($this->input('is_closed'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $branch = $this->branch();

        return [
            'date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$branch->localToday(), $this->uniqueDate($branch)],
            'is_closed' => ['required', 'boolean'],
            'opens_at' => ['bail', 'exclude_unless:is_closed,false', 'required', 'date_format:H:i'],
            'closes_at' => ['bail', 'exclude_unless:is_closed,false', 'required', 'date_format:H:i', 'after:opens_at'],
            'reason' => ['nullable', 'string', 'max:'.self::MAX_REASON_LENGTH],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->boolean('is_closed')) {
                return;
            }

            $weekly = BranchOpeningHour::query()->where('branch_id', $this->branch()->id)
                ->where('day_of_week', CarbonImmutable::parse($this->input('date'))->dayOfWeekIso)->first();

            if ($weekly === null) {
                return;
            }

            $covers = $this->input('opens_at') <= $weekly->opens_at && $this->input('closes_at') >= $weekly->closes_at;
            $identical = $this->input('opens_at') === $weekly->opens_at && $this->input('closes_at') === $weekly->closes_at;

            if (! $covers || $identical) {
                $validator->errors()->add('opens_at', trans('branches.opening_exception_must_extend'));
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date.after_or_equal' => trans('branches.opening_exception_date_past'),
            'closes_at.after' => trans('branches.closes_after_opens'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('branches.attributes');
    }

    protected function branch(): Branch
    {
        /** @var Branch */
        return $this->route('branch');
    }

    /** Tanggal unik per cabang; ubah mengecualikan barisnya sendiri. */
    protected function uniqueDate(Branch $branch): Unique
    {
        return Rule::unique('branch_opening_exceptions', 'date')->where('branch_id', $branch->id);
    }
}
