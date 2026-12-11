import { Head, setLayoutProps } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';

import { Alert, AlertDescription } from '@/components/ui/alert';
import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import type {
    PatientVisit,
    PatientVisitFile,
} from '@/components/visits-history/patient-visit';
import { PatientVisitFields } from '@/components/visits-history/patient-visit-fields';
import { PatientVisitFileList } from '@/components/visits-history/patient-visit-file-list';
import { PatientVisitFollowUps } from '@/components/visits-history/patient-visit-follow-ups';
import type { OdontogramDetail } from '@/components/odontogram/periodontal-data';
import { PatientVisitOdontogram } from '@/components/visits-history/patient-visit-odontogram';
import { formatLongDate } from '@/lib/format-date';
import { index, show } from '@/routes/patient/visits';

/** Props `patient/visits/show` (domains/06-clinical-records/backend.md §5.2 (`patient/visits/show`), D-181, D-191 a, D-192 d2). */
type Props = {
    visit: PatientVisit;
    /** Data periodontal kunjungan; hanya ada bila odontogram kunjungan terlihat. */
    odontogram_detail?: OdontogramDetail | null;
    files: PatientVisitFile[];
    follow_ups: PatientFollowUp[];
};

/**
 * `patient/visits/show` (domains/06-clinical-records/ui.md §2.7, MED-07, FILE-05, ODONTO-07, D-192 d): header objek (tanggal kunjungan + pasien ·
 * dokter · cabang), kartu per field yang ditandai terlihat pasien, odontogram hanya-baca bila terlihat, lampiran terlihat
 * + "Unduh", jadwal kontrol kunjungan ini. Field tersembunyi tidak disebut sama sekali; `internal_note` tidak pernah dikirim
 * (04-security-privacy.md §Privasi (medis)). Alert info MED-12 di bawah header (MT-T6.11-01, D-194). Tanpa tombol utama.
 */
export default function VisitShow({
    visit,
    files,
    follow_ups,
    odontogram_detail: odontogramDetail = null,
}: Props) {
    const date = formatLongDate(visit.started_at, visit.branch_timezone);

    // Breadcrumb "Riwayat kunjungan › Kunjungan"; <1024px h1 top bar "Kunjungan" + tombol Kembali ke Riwayat (D-46, D-139).
    setLayoutProps({
        breadcrumbs: [
            { title: 'Riwayat kunjungan', href: index() },
            { title: 'Kunjungan', href: show(visit.id) },
        ],
        backHref: index(),
    });

    return (
        <>
            <Head title={`Kunjungan ${date}`} />

            <div className="space-y-6">
                <header
                    data-test="patient-visit-header"
                    className="flex items-start gap-3"
                >
                    <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                        <ClipboardList aria-hidden className="size-5" />
                    </div>
                    <div className="min-w-0 space-y-1">
                        <p className="text-lg font-semibold break-words tabular-nums lg:hidden">
                            {date}
                        </p>
                        <h1 className="hidden text-2xl font-semibold break-words tabular-nums lg:block">
                            {date}
                        </h1>
                        <p
                            data-test="patient-visit-meta"
                            className="text-sm break-words text-muted-foreground"
                        >
                            {[
                                visit.patient_name,
                                visit.doctor_name,
                                visit.branch_name,
                            ].join(' · ')}
                        </p>
                    </div>
                </header>

                {/* MED-12: arahan tetap; prosedur formal menunggu OQ-10, tanpa tombol atau alur permintaan data. */}
                <Alert variant="info" data-test="patient-visit-info-notice">
                    <AlertDescription>
                        Untuk informasi medis lengkap, silakan minta ke petugas
                        klinik.
                    </AlertDescription>
                </Alert>

                <PatientVisitFields fields={visit.fields} />

                {visit.odontogram !== null && (
                    <PatientVisitOdontogram
                        entries={visit.odontogram.entries}
                        measurements={
                            odontogramDetail?.periodontal.measurements
                        }
                    />
                )}

                <PatientVisitFileList
                    files={files}
                    timeZone={visit.branch_timezone}
                />

                <PatientVisitFollowUps followUps={follow_ups} />
            </div>
        </>
    );
}

VisitShow.layout = {
    breadcrumbs: [
        {
            title: 'Riwayat kunjungan',
            href: index(),
        },
    ],
};
