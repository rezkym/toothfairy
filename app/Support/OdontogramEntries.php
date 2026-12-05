<?php

namespace App\Support;

use App\Enums\AdditionalToothSurface;
use App\Enums\ToothSurface;
use App\Models\OdontogramEntry;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Satu tempat untuk bentuk, aturan, dan urutan kanonik daftar entri odontogram [D-178]: dipakai simpan langsung,
 * pengajuan perubahan asisten, dan persetujuan dokter.
 */
class OdontogramEntries
{
    public const WHOLE_TOOTH_LABEL = 'Seluruh gigi';

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(string $prefix, bool $optional = false): array
    {
        return [
            $prefix => [$optional ? 'sometimes' : 'present', 'array'],
            $prefix.'.*' => ['array'],
            $prefix.'.*.tooth_number' => ['bail', 'required', 'integer', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! FdiTooth::isValid((int) $value)) {
                    $fail(trans('medical-records.odontogram_tooth_invalid'));
                }
            }],
            $prefix.'.*.surface' => ['nullable', 'string', Rule::in(self::surfaceValues())],
            $prefix.'.*.tooth_condition_id' => ['bail', 'required', 'integer', Rule::exists('tooth_conditions', 'id')->where('is_active', true)],
            $prefix.'.*.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(string $prefix): array
    {
        return [$prefix.'.*.tooth_condition_id.exists' => trans('medical-records.odontogram_condition_unavailable')];
    }

    public static function addEntryErrors(Validator $validator, string $prefix): void
    {
        $entries = Arr::get($validator->getData(), $prefix);
        if (! is_array($entries)) {
            return;
        }

        $seen = [];
        foreach ($entries as $index => $entry) {
            if (! is_array($entry) || ! isset($entry['tooth_number']) || ! is_scalar($entry['tooth_number'])) {
                continue;
            }

            $surface = $entry['surface'] ?? null;
            $pair = $entry['tooth_number'].'|'.(is_scalar($surface) ? $surface : '');
            if (isset($seen[$pair])) {
                $validator->errors()->add($prefix.'.'.$index.'.tooth_number', trans('medical-records.odontogram_duplicate_entry'));
            }
            $seen[$pair] = true;

            $toothNumber = $entry['tooth_number'];
            $additional = is_string($surface) ? AdditionalToothSurface::tryFrom($surface) : null;
            if ($additional !== null && is_numeric($toothNumber) && ! $additional->appliesTo((int) $toothNumber)) {
                $validator->errors()->add($prefix.'.'.$index.'.surface', trans('medical-records.odontogram_surface_not_applicable', [
                    'surface' => $additional->label(), 'tooth' => $toothNumber,
                ]));
            }
        }
    }

    /**
     * Bentuk baku (dipakai kiriman, snapshot before_values, dan audit) dalam urutan gigi lalu permukaan, seluruh gigi dulu.
     *
     * @param  array<int, array<string, mixed>>  $entries
     * @return list<array{tooth_number: int, surface: string|null, tooth_condition_id: int, note: string|null}>
     */
    public static function canonical(array $entries): array
    {
        $rows = array_map(static fn (array $entry): array => [
            'tooth_number' => (int) $entry['tooth_number'],
            'surface' => ($entry['surface'] ?? '') === '' ? null : (string) $entry['surface'],
            'tooth_condition_id' => (int) $entry['tooth_condition_id'],
            'note' => ($entry['note'] ?? '') === '' ? null : (string) $entry['note'],
        ], array_values($entries));
        usort($rows, static fn (array $a, array $b): int => self::sortKey($a['tooth_number'], $a['surface']) <=> self::sortKey($b['tooth_number'], $b['surface']));

        return $rows;
    }

    /** @return list<array{tooth_number: int, surface: string|null, tooth_condition_id: int, note: string|null}> */
    public static function forVisit(int $visitId): array
    {
        return self::canonical(OdontogramEntry::query()->active()->where('visit_id', $visitId)->get()
            ->map(static fn (OdontogramEntry $entry): array => [
                'tooth_number' => $entry->tooth_number, 'surface' => $entry->surface?->value,
                'tooth_condition_id' => $entry->tooth_condition_id, 'note' => $entry->note,
            ])->all());
    }

    /** @return array{int, int} */
    public static function sortKey(int $toothNumber, ?string $surface): array
    {
        $rank = $surface === null ? -1 : array_search($surface, self::surfaceValues(), true);

        return [$toothNumber, (int) $rank];
    }

    public static function surfaceLabel(?string $surface): string
    {
        return $surface === null ? self::WHOLE_TOOTH_LABEL : self::surface($surface)->label();
    }

    public static function surface(string $value): ToothSurface|AdditionalToothSurface
    {
        return ToothSurface::tryFrom($value) ?? AdditionalToothSurface::from($value);
    }

    /** @return list<string> */
    private static function surfaceValues(): array
    {
        return [...array_column(ToothSurface::cases(), 'value'), ...array_column(AdditionalToothSurface::cases(), 'value')];
    }
}
