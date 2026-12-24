import { Head, usePage } from '@inertiajs/react';
import {
    ReportFilters,
    isManualRange,
} from '@/components/reports/report-filters';
import type {
    ReportFilterValues,
    ReportOptions,
} from '@/components/reports/report-filters';
import { ReportExportMenu } from '@/components/reports/report-export-menu';
import { ReportTable } from '@/components/reports/report-table';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { index } from '@/routes/staff/reports';

type ReportCounts = {
    registered: number;
    completed: number;
    cancelled: number;
    ever_late: number;
    no_show: number;
    new_patients: number;
    returning_patients: number;
};

/** Prop `report` (OperationalReportResource, domains/10-reports-audit/backend.md §5.1, D-208/D-209). */
type Report = {
    timezone: string;
    counts: ReportCounts;
    practice_time: {
        average_exam_minutes: number | null;
        after_hours_exams: number;
    };
    session_delays: {
        marked_sessions: number;
        average_minutes: number | null;
    };
    status_counts: Record<string, { label: string; count: number }>;
    visits_by_doctor: {
        doctor_id: number;
        doctor_name: string;
        visit_count: number;
    }[];
    visits_by_branch: {
        branch_id: number;
        branch_name: string;
        visit_count: number;
    }[];
    top_treatments: { treatment: string; visit_count: number }[];
    free_text_treatment_visits: number;
    can_view_treatments: boolean;
};

type Props = {
    filters: ReportFilterValues;
    report: Report;
    options: ReportOptions;
};

type CountCard = { key: keyof ReportCounts; label: string };
type StatCard = { key: string; label: string; value: string };

/** Kartu angka domains/10-reports-audit/ui.md §2.1 dalam dua kelompok (D-210 a); "Terlambat" = `ever_late` (D-208 b). */
const REGISTRATION_CARDS: CountCard[] = [
    { key: 'registered', label: 'Terdaftar' },
    { key: 'completed', label: 'Selesai' },
    { key: 'cancelled', label: 'Dibatalkan' },
    { key: 'ever_late', label: 'Terlambat' },
    { key: 'no_show', label: 'Tidak Hadir' },
];
const PATIENT_CARDS: CountCard[] = [
    { key: 'new_patients', label: 'Pasien baru' },
    { key: 'returning_patients', label: 'Kunjungan ulang' },
];

const AVERAGE_EXAM_LABEL = 'Rata-rata lama pemeriksaan';
const AFTER_HOURS_LABEL = 'Diperiksa setelah jam praktik';
const DELAYED_SESSIONS_LABEL = 'Sesi jadwal mundur';
const AVERAGE_DELAY_LABEL = 'Rata-rata jadwal mundur';
const NO_AVERAGE = '—';
const FREE_TEXT_LABEL = 'Ditulis bebas (dari teks bebas, belum sah)';

/** Menit bulat dengan pemisah ribuan id-ID; "—" bila tanpa data. */
const formatMinutes = (minutes: number | null): string =>
    minutes === null ? NO_AVERAGE : `${minutes.toLocaleString('id-ID')} menit`;

const VISIT_NOTE = 'Dihitung dari kunjungan yang selesai.';
const VISIT_EMPTY = 'Belum ada kunjungan selesai pada rentang ini.';

/** D-1031: tindakan bank, lalu satu baris kunjungan yang tindakannya hanya ditulis bebas, bila ada. */
function treatmentRows(report: Report) {
    const rows = report.top_treatments.map((row) => ({
        key: `bank:${row.treatment}`,
        name: row.treatment,
        count: row.visit_count,
    }));

    if (report.free_text_treatment_visits > 0) {
        rows.push({
            key: 'free-text',
            name: FREE_TEXT_LABEL,
            count: report.free_text_treatment_visits,
        });
    }

    return rows;
}

/**
 * `staff/reports/index` (domains/10-reports-audit/ui.md §2.1, REPORT-01..05/07/08, kontrak D-209, susunan & teks D-210): bar filter yang langsung
 * diterapkan, tujuh kartu angka dua kelompok ("Pendaftaran", "Pasien"), kelompok ketiga "Waktu praktik" berisi empat kartu
 * (rata-rata lama pemeriksaan dalam menit bulat, jumlah pemeriksaan setelah jam praktik, jumlah sesi jadwal mundur, dan rata-rata menit jadwal mundur, D-763/D-764/D-770), tabel kunjungan per dokter/cabang dan
 * "Tindakan terbanyak" (tidak dirender bila `can_view_treatments=false`, D-208). Tanpa grafik. Aksi utama halaman = menu
 * "Ekspor" (D-212), hanya bila `auth.user.permissions` memuat `reports.export`.
 */
export default function Reports({ filters, report, options }: Props) {
    const { url, props } = usePage();
    const showTreatments = report.can_view_treatments;
    const manualRange = isManualRange(url);
    const canExport = props.auth.user.permissions.includes('reports.export');
    const practiceTime = report.practice_time;
    const sessionDelays = report.session_delays;
    const countCards = (cards: CountCard[]): StatCard[] =>
        cards.map(({ key, label }) => ({
            key: `count-${key}`,
            label,
            value: report.counts[key].toLocaleString('id-ID'),
        }));
    const timeCards: StatCard[] = [
        {
            key: 'time-average_exam_minutes',
            label: AVERAGE_EXAM_LABEL,
            value: formatMinutes(practiceTime.average_exam_minutes),
        },
        {
            key: 'time-after_hours_exams',
            label: AFTER_HOURS_LABEL,
            value: practiceTime.after_hours_exams.toLocaleString('id-ID'),
        },
        {
            key: 'time-marked_sessions',
            label: DELAYED_SESSIONS_LABEL,
            value: sessionDelays.marked_sessions.toLocaleString('id-ID'),
        },
        {
            key: 'time-average_delay_minutes',
            label: AVERAGE_DELAY_LABEL,
            value: formatMinutes(sessionDelays.average_minutes),
        },
    ];

    return (
        <>
            <Head title="Laporan" />

            <div className="space-y-6 md:space-y-8">
                {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. Ekspor = aksi utama di kanan header (design/03-layout-navigation.md §5);
                    di ponsel baris sendiri selebar penuh (D-212 a). */}
                <div className="flex justify-end lg:justify-between">
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Laporan
                    </h1>
                    {canExport && (
                        <ReportExportMenu
                            filters={filters}
                            manualRange={manualRange}
                        />
                    )}
                </div>

                <ReportFilters
                    filters={filters}
                    manualRange={manualRange}
                    options={options}
                    errors={props.errors}
                />

                {/* Kartu angka (design/04-components/02-cards-alerts-badges.md §5): ≥1024px kedua kelompok satu baris (5:2), tanpa kartu yatim. */}
                <div className="grid gap-6 lg:grid-cols-[5fr_2fr] lg:gap-4">
                    <CountGroup
                        testId="report-group-registrations"
                        title="Pendaftaran"
                        cards={countCards(REGISTRATION_CARDS)}
                        className="md:grid-cols-5"
                    />
                    <CountGroup
                        testId="report-group-patients"
                        title="Pasien"
                        cards={countCards(PATIENT_CARDS)}
                    />
                </div>

                <CountGroup
                    testId="report-group-practice-time"
                    title="Waktu praktik"
                    cards={timeCards}
                    className="md:grid-cols-4"
                />

                <div
                    className={cn(
                        'grid gap-4 md:grid-cols-2',
                        showTreatments && 'xl:grid-cols-3',
                    )}
                >
                    <ReportTable
                        testId="report-doctors"
                        title="Kunjungan per dokter"
                        note={VISIT_NOTE}
                        nameHeader="Dokter"
                        rows={report.visits_by_doctor.map((row) => ({
                            key: row.doctor_id,
                            name: row.doctor_name,
                            count: row.visit_count,
                        }))}
                        emptyText={VISIT_EMPTY}
                    />
                    <ReportTable
                        testId="report-branches"
                        title="Kunjungan per cabang"
                        note={VISIT_NOTE}
                        nameHeader="Cabang"
                        rows={report.visits_by_branch.map((row) => ({
                            key: row.branch_id,
                            name: row.branch_name,
                            count: row.visit_count,
                        }))}
                        emptyText={VISIT_EMPTY}
                    />
                    {showTreatments && (
                        <ReportTable
                            testId="report-treatments"
                            title="Tindakan terbanyak"
                            nameHeader="Tindakan"
                            rows={treatmentRows(report)}
                            emptyText="Tidak ada data"
                            className="md:col-span-2 xl:col-span-1"
                        />
                    )}
                </div>
            </div>
        </>
    );
}

/** Satu kelompok kartu angka (gaya kartu dashboard D-162: latar muted, tanpa ikon/sparkline); `key` kartu = akhiran `data-test` setelah `report-`. */
function CountGroup({
    testId,
    title,
    cards,
    className,
}: {
    testId: string;
    title: string;
    cards: StatCard[];
    className?: string;
}) {
    const titleId = `${testId}-title`;

    return (
        <section
            data-test={testId}
            aria-labelledby={titleId}
            className="min-w-0 space-y-3"
        >
            <h2 id={titleId} className="text-base font-semibold">
                {title}
            </h2>
            <div className={cn('grid grid-cols-2 gap-3 md:gap-4', className)}>
                {cards.map(({ key, label, value }) => (
                    <Card
                        key={key}
                        data-test={`report-${key}`}
                        className="min-w-0 gap-0 border-0 bg-muted p-4 max-md:last:odd:col-span-2 md:p-4"
                    >
                        <p className="text-sm text-muted-foreground">{label}</p>
                        <p
                            data-test={`report-${key}-value`}
                            className="text-2xl font-bold tabular-nums"
                        >
                            {value}
                        </p>
                    </Card>
                ))}
            </div>
        </section>
    );
}

Reports.layout = {
    breadcrumbs: [
        {
            title: 'Laporan',
            href: index(),
        },
    ],
};
