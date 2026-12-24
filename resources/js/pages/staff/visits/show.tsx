import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import {
    CalendarClock,
    Eye,
    Grid2x2,
    Paperclip,
    Stethoscope,
} from 'lucide-react';

import type { StaffFollowUp } from '@/components/follow-ups/follow-up';
import { VisitFollowUpsPanel } from '@/components/follow-ups/visit-follow-ups-panel';

import type { StaffMedicalFile } from '@/components/medical-files/medical-file';
import { VisitFilesPanel } from '@/components/medical-files/visit-files-panel';

import type { OdontogramDentition } from '@/components/odontogram/dentition';
import type { StaffOdontogram } from '@/components/odontogram/odontogram-options';
import type { OdontogramDetail } from '@/components/odontogram/periodontal-data';
import { OdontogramPanel } from '@/components/odontogram/odontogram-panel';

import { ChangeRequestAlerts } from '@/components/visits/change-request-alerts';
import { MedicalRecordForm } from '@/components/visits/medical-record-form';
import { MedicalRecordReadonly } from '@/components/visits/medical-record-readonly';
import type {
    LatestChangeRequest,
    MedicalRecordFieldVisibility,
    StaffMedicalRecord,
    StaffVisibility,
    StaffVisit,
    StaffVisitCan,
    TreatmentChoice,
} from '@/components/visits/staff-visit';
import { VisibilityPanel } from '@/components/visits/visibility-panel';
import type { StaffVisitHistoryItem } from '@/components/visits-history/patient-visit';
import { StaffVisitHistoryList } from '@/components/visits-history/staff-visit-history-list';
import { VisitDetailHeader } from '@/components/visits/visit-detail-header';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes/staff';
import { show } from '@/routes/staff/visits';

/** Props `staff/visits/show` (domains/06-clinical-records/backend.md §5.1, D-167, D-176, D-182, D-186, D-189, D-191 e). */
type Props = {
    visit: StaffVisit;
    medicalRecord: StaffMedicalRecord;
    treatmentOptions: TreatmentChoice[];
    fields: MedicalRecordFieldVisibility[];
    can: StaffVisitCan;
    latestChangeRequest: LatestChangeRequest | null;
    odontogram: StaffOdontogram;
    /** Permukaan tambahan + data periodontal (jalur B). */
    odontogram_detail: OdontogramDetail;
    /** Jenis gigi tersimpan per pasien + saran dari umur (jalur B). */
    odontogram_dentition: OdontogramDentition;
    visibility: StaffVisibility;
    files: StaffMedicalFile[];
    can_view_files: boolean;
    can_manage_files: boolean;
    follow_ups: StaffFollowUp[];
    can_update_follow_ups: boolean;
    history: StaffVisitHistoryItem[];
};

const TABS = [
    { value: 'examination', label: 'Pemeriksaan', icon: Stethoscope },
    { value: 'odontogram', label: 'Odontogram', icon: Grid2x2 },
    { value: 'files', label: 'Lampiran', icon: Paperclip },
    { value: 'follow-ups', label: 'Kontrol', icon: CalendarClock },
    { value: 'visibility', label: 'Visibilitas', icon: Eye },
] as const;

type VisitTab = (typeof TABS)[number]['value'];

/** Tab aktif dari query `?tab=` (design/03-layout-navigation-tab.md §7); kosong/tak dikenal → tab pertama "Pemeriksaan". */
function visitTab(url: string): VisitTab {
    const value = new URL(url, 'http://localhost').searchParams.get('tab');

    return TABS.find((item) => item.value === value)?.value ?? 'examination';
}

/** Cincin fokus design/06-accessibility.md §Fokus keyboard (2px `--ring` berjarak 2px, D-114). */
const FOCUS_RING =
    'outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/**
 * `staff/visits/show` (domains/06-clinical-records/ui.md §2.1, MED-02, MED-09, D-167, D-168): header objek kunjungan, tab pill ber-URL
 * "Pemeriksaan" | "Odontogram" (`?tab=odontogram`, D-180) | "Lampiran" (`?tab=files`, D-187) | "Kontrol"
 * (`?tab=follow-ups`, D-190: `VisitFollowUpsPanel`) | "Visibilitas" (`?tab=visibility`, D-183). Tab Odontogram = `OdontogramPanel` (domains/07-odontogram/ui.md §2.1,
 * D-178); tab Lampiran = `VisitFilesPanel` (D-186, D-187); tab Visibilitas = `VisibilityPanel` (D-182, D-183). Tab Pemeriksaan: kartu per field. Dokter
 * pemilik/asisten berdelegasi: form + "Simpan"; asisten dengan `can.request_change`: form + "Ajukan perubahan" (utama bila
 * tanpa hak simpan, + alert info; outline sekunder bila berdelegasi) dan alert danger bila permintaan terakhirnya konflik
 * (D-176, D-177); selain itu hanya-baca. Di bawah isi Pemeriksaan: tabel "Riwayat kunjungan dari dokter lain" (dokter dan Superadmin,
 * bila `history` berisi; ACCESS-12, D-191 e, D-192 e). Tombol sekunder "Cetak PDF" ada di `VisitDetailHeader` (ODONTO-09, D-193).
 */
export default function StaffVisitShow({
    visit,
    medicalRecord,
    treatmentOptions,
    fields,
    can,
    latestChangeRequest,
    odontogram,
    odontogram_detail: odontogramDetail,
    odontogram_dentition: odontogramDentition,
    visibility,
    files,
    can_view_files,
    can_manage_files,
    follow_ups,
    can_update_follow_ups,
    history,
}: Props) {
    const editable = can.update_medical_record || can.request_change;
    const tab = visitTab(usePage().url);
    // Alert info hanya bagi yang mengajukan perubahan di tab aktif (D-177 a1, D-180 f); tab Lampiran dan Visibilitas tidak
    // memakai permintaan perubahan (lampiran lewat `medical-files.manage`, DL-05; Visibilitas punya alertnya sendiri).
    const canSaveActiveTab =
        tab === 'odontogram'
            ? odontogram.can.update
            : can.update_medical_record;
    const showInfo =
        (tab === 'examination' || tab === 'odontogram') &&
        can.request_change &&
        !canSaveActiveTab;

    // Breadcrumb "Beranda › Kunjungan" (D-168 butir h, pola D-142); h1 <1024px di top bar = judul terakhir (D-46).
    setLayoutProps({
        breadcrumbs: [
            { title: 'Beranda', href: dashboard() },
            { title: 'Kunjungan', href: show(visit.id) },
        ],
    });

    return (
        <>
            <Head title={`Kunjungan ${visit.patient_name}`} />

            <div className="space-y-6">
                <VisitDetailHeader visit={visit} />

                {/* design/03-layout-navigation-tab.md §7: tab pill ber-URL; di ponsel bergulir di barisnya sendiri. */}
                <nav
                    aria-label="Bagian kunjungan"
                    data-test="visit-tabs"
                    className="overflow-x-auto rounded-tab-strip bg-tab-strip"
                >
                    <ul className="flex w-max gap-1 p-1.5">
                        {TABS.map((item) => {
                            const active = item.value === tab;
                            const Icon = item.icon;

                            return (
                                <li key={item.value}>
                                    <Link
                                        href={
                                            item.value === 'examination'
                                                ? show(visit.id)
                                                : show(visit.id, {
                                                      query: {
                                                          tab: item.value,
                                                      },
                                                  })
                                        }
                                        preserveScroll
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'inline-flex h-11 items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap md:h-10',
                                            FOCUS_RING,
                                            active
                                                ? 'bg-tab-active text-primary-foreground shadow-tab'
                                                : 'text-muted-foreground hover:bg-card hover:text-foreground',
                                        )}
                                    >
                                        <Icon aria-hidden className="size-4" />
                                        {item.label}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </nav>

                <ChangeRequestAlerts
                    showInfo={showInfo}
                    latestChangeRequest={latestChangeRequest}
                    patientName={visit.patient_name}
                />

                {tab === 'odontogram' && (
                    <OdontogramPanel
                        visitId={visit.id}
                        patientName={visit.patient_name}
                        branchTimezone={visit.branch_timezone}
                        odontogram={odontogram}
                        detail={odontogramDetail}
                        dentition={odontogramDentition}
                        canRequestChange={can.request_change}
                    />
                )}
                {tab === 'files' && (
                    <VisitFilesPanel
                        visitId={visit.id}
                        branchTimezone={visit.branch_timezone}
                        files={files}
                        canViewFiles={can_view_files}
                        canManageFiles={can_manage_files}
                    />
                )}
                {tab === 'follow-ups' && (
                    <VisitFollowUpsPanel
                        visitId={visit.id}
                        patientName={visit.patient_name}
                        branchTimezone={visit.branch_timezone}
                        followUps={follow_ups}
                        canUpdate={can_update_follow_ups}
                    />
                )}
                {tab === 'visibility' && (
                    <VisibilityPanel
                        visitId={visit.id}
                        patientName={visit.patient_name}
                        visibility={visibility}
                    />
                )}
                {tab === 'examination' &&
                    (editable ? (
                        <MedicalRecordForm
                            visitId={visit.id}
                            patientName={visit.patient_name}
                            fields={fields}
                            medicalRecord={medicalRecord}
                            treatmentOptions={treatmentOptions}
                            canSave={can.update_medical_record}
                            canRequestChange={can.request_change}
                        />
                    ) : (
                        <MedicalRecordReadonly
                            fields={fields}
                            medicalRecord={medicalRecord}
                        />
                    ))}
                {tab === 'examination' && history.length > 0 && (
                    <StaffVisitHistoryList
                        testId="visit-history"
                        heading="Riwayat kunjungan dari dokter lain"
                        emptyText=""
                        visits={history}
                    />
                )}
            </div>
        </>
    );
}

StaffVisitShow.layout = {
    breadcrumbs: [{ title: 'Beranda', href: dashboard() }],
};
