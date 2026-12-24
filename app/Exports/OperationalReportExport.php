<?php

namespace App\Exports;

use App\Actions\Reports\BuildOperationalReport;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;

/**
 * Berkas ekspor laporan operasional [REPORT-06, D-211]: satu sumber `sections()` untuk PDF, XLSX, dan CSV agar label dan angka sama dengan layar.
 * `WithStrictNullComparison`: angka 0 tetap tertulis "0" (bawaan paket mengosongkan nilai falsy). Hanya angka agregat; bagian Tindakan terbanyak ada bila `can_view_treatments` (keputusan USER D-211), kolom klinis lain tidak pernah masuk.
 *
 * @phpstan-import-type ReportResult from BuildOperationalReport
 *
 * @phpstan-type Section array{title: string, rows: list<array{0: string, 1: int|string|null}>, note: string|null, numeric?: bool}
 */
class OperationalReportExport implements FromArray, ShouldAutoSize, WithCustomCsvSettings, WithHeadings, WithStrictNullComparison
{
    /** @param  ReportResult  $report */
    public function __construct(
        private readonly array $report,
        private readonly ?string $branchName,
        private readonly ?string $doctorName,
        private readonly string $createdBy,
        private readonly string $createdAt,
    ) {}

    /** @return list<Section> */
    public function sections(): array
    {
        $sections = [
            ['title' => trans('reports.section_filters'), 'rows' => $this->filterRows(), 'note' => null],
            ['title' => trans('reports.section_summary'), 'rows' => $this->summaryRows(), 'note' => null, 'numeric' => true],
            ['title' => trans('reports.section_visits_by_doctor'), 'rows' => $this->visitRows($this->report['visits_by_doctor'], 'doctor_name'), 'note' => trans('reports.completed_note')],
            ['title' => trans('reports.section_visits_by_branch'), 'rows' => $this->visitRows($this->report['visits_by_branch'], 'branch_name'), 'note' => trans('reports.completed_note')],
        ];
        if ($this->report['can_view_treatments']) {
            $rows = array_map(fn (array $row): array => [$row['treatment'], $row['visit_count']], $this->report['top_treatments']);
            // D-1031: kunjungan bertulisan bebas jadi satu baris paling akhir, tanpa isinya.
            if ($this->report['free_text_treatment_visits'] > 0) {
                $rows[] = [trans('reports.free_text_treatments'), $this->report['free_text_treatment_visits']];
            }
            $sections[] = ['title' => trans('reports.section_treatments'), 'rows' => $rows === [] ? [[trans('reports.no_data'), null]] : $rows, 'note' => null];
        }

        return $sections;
    }

    /** @return list<string> */
    public function headings(): array
    {
        return [trans('reports.column_section'), trans('reports.column_item'), trans('reports.column_value')];
    }

    /** @return list<array{0: string, 1: string, 2: int|string|null}> */
    public function array(): array
    {
        $rows = [];
        foreach ($this->sections() as $section) {
            foreach ($section['rows'] as [$item, $value]) {
                $rows[] = [$this->safe($section['title']), $this->safe($item), is_string($value) ? $this->safe($value) : $value];
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public function getCsvSettings(): array
    {
        // Excel dengan wilayah Indonesia memakai ';' sebagai pemisah daftar; BOM agar UTF-8 terbaca [D-211 (e), keputusan USER].
        return ['delimiter' => ';', 'use_bom' => true];
    }

    /** @return list<array{0: string, 1: int|string|null}> */
    private function filterRows(): array
    {
        $filters = $this->report['filters'];

        return [
            [trans('reports.filter_date_from'), $this->date($filters['date_from'])],
            [trans('reports.filter_date_to'), $this->date($filters['date_to'])],
            [trans('reports.filter_branch'), $this->branchName ?? trans('reports.all_branches')],
            [trans('reports.filter_doctor'), $this->doctorName ?? trans('reports.all_doctors')],
            [trans('reports.filter_status'), $filters['status'] === null ? trans('reports.all_statuses') : AppointmentStatus::from($filters['status'])->label()],
            [trans('reports.filter_source'), $filters['source'] === null ? trans('reports.all_sources') : AppointmentSource::from($filters['source'])->label()],
            [trans('reports.timezone'), $this->report['timezone']],
            [trans('reports.created_by'), $this->createdBy],
            [trans('reports.created_at'), $this->createdAt],
        ];
    }

    /** @return list<array{0: string, 1: int|string|null}> */
    private function summaryRows(): array
    {
        $counts = $this->report['counts'];
        $practiceTime = $this->report['practice_time'];
        $sessionDelays = $this->report['session_delays'];

        return [
            [trans('reports.card_registered'), $counts['registered']], [trans('reports.card_completed'), $counts['completed']],
            [trans('reports.card_cancelled'), $counts['cancelled']], [trans('reports.card_ever_late'), $counts['ever_late']],
            [trans('reports.card_no_show'), $counts['no_show']], [trans('reports.card_new_patients'), $counts['new_patients']],
            [trans('reports.card_returning_patients'), $counts['returning_patients']],
            // D-764, D-770: teks yang sama dengan kartu layar; menit memakai pemisah ribuan titik (design/05-ux-writing.md §15.3).
            [trans('reports.card_average_exam_minutes'), $this->minutesText($practiceTime['average_exam_minutes'])],
            [trans('reports.card_after_hours_exams'), $practiceTime['after_hours_exams']],
            [trans('reports.card_delayed_sessions'), $sessionDelays['marked_sessions']],
            [trans('reports.card_average_delay_minutes'), $this->minutesText($sessionDelays['average_minutes'])],
        ];
    }

    private function minutesText(?int $minutes): string
    {
        return $minutes === null ? trans('reports.empty_value') : trans('reports.minutes', ['count' => number_format($minutes, 0, ',', '.')]);
    }

    /**
     * @param  list<array<string, int|string>>  $visits
     * @return list<array{0: string, 1: int|string|null}>
     */
    private function visitRows(array $visits, string $nameKey): array
    {
        $rows = array_map(fn (array $row): array => [(string) $row[$nameKey], (int) $row['visit_count']], $visits);

        return $rows === [] ? [[trans('reports.empty_visits'), null]] : $rows;
    }

    private function date(string $date): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date)->translatedFormat('l, j F Y');
    }

    /** Teks dari data yang diawali = + - @ (atau tab/CR) diberi awalan kutip agar tidak dibaca Excel sebagai rumus. */
    private function safe(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
