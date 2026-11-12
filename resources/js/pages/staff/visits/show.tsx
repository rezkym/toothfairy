import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { Grid2x2, Stethoscope } from 'lucide-react';

import type { StaffOdontogram } from '@/components/odontogram/odontogram-options';
import { OdontogramPanel } from '@/components/odontogram/odontogram-panel';

import { ChangeRequestAlerts } from '@/components/visits/change-request-alerts';
import { MedicalRecordForm } from '@/components/visits/medical-record-form';
import { MedicalRecordReadonly } from '@/components/visits/medical-record-readonly';
import type {
    LatestChangeRequest,
    MedicalRecordFieldVisibility,
    StaffMedicalRecord,
    StaffVisit,
    StaffVisitCan,
} from '@/components/visits/staff-visit';
import { VisitDetailHeader } from '@/components/visits/visit-detail-header';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes/staff';
import { show } from '@/routes/staff/visits';

/** Props `staff/visits/show` (03-system-design §2.2, D-167, D-176). */
type Props = {
    visit: StaffVisit;
    medicalRecord: StaffMedicalRecord;
    fields: MedicalRecordFieldVisibility[];
    can: StaffVisitCan;
    latestChangeRequest: LatestChangeRequest | null;
    odontogram: StaffOdontogram;
};

type VisitTab = 'examination' | 'odontogram';

/** Tab aktif dari query `?tab=` (design/03 §7); kosong/tak dikenal → tab pertama "Pemeriksaan". */
function visitTab(url: string): VisitTab {
    return new URL(url, 'http://localhost').searchParams.get('tab') ===
        'odontogram'
        ? 'odontogram'
        : 'examination';
}

/** Cincin fokus design/07 §5 (2px `--ring` berjarak 2px, D-114). */
const FOCUS_RING =
    'outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/**
 * `staff/visits/show` (design/06 §4, MED-02, MED-09, D-167, D-168): header objek kunjungan, tab pill ber-URL
 * "Pemeriksaan" | "Odontogram" (`?tab=odontogram`, D-180; Lampiran/Kontrol/Visibilitas dirender tiketnya, pola D-133).
 * Tab Odontogram = `OdontogramPanel` (design/04 §12, D-178). Tab Pemeriksaan: kartu per field. Dokter
 * pemilik/asisten berdelegasi: form + "Simpan"; asisten dengan `can.request_change`: form + "Ajukan perubahan" (utama bila
 * tanpa hak simpan, + alert info; outline sekunder bila berdelegasi) dan alert danger bila permintaan terakhirnya konflik
 * (D-176, D-177); selain itu hanya-baca. Belum ada tautan masuk (MT-T6.9-02), tanpa "Cetak PDF" (MT-T6.10).
 */
export default function StaffVisitShow({
    visit,
    medicalRecord,
    fields,
    can,
    latestChangeRequest,
    odontogram,
}: Props) {
    const editable = can.update_medical_record || can.request_change;
    const tab = visitTab(usePage().url);
    const tabs = [
        { value: 'examination', label: 'Pemeriksaan', icon: Stethoscope },
        { value: 'odontogram', label: 'Odontogram', icon: Grid2x2 },
    ] as const;
    // Alert info hanya bagi yang mengajukan perubahan di tab aktif (D-177 a1, D-180 f).
    const showInfo =
        can.request_change &&
        (tab === 'odontogram'
            ? !odontogram.can.update
            : !can.update_medical_record);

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

                {/* design/03 §7: tab pill ber-URL; di ponsel bergulir di barisnya sendiri. */}
                <nav
                    aria-label="Bagian kunjungan"
                    data-test="visit-tabs"
                    className="-mx-1 overflow-x-auto"
                >
                    <ul className="flex w-max gap-1 p-1">
                        {tabs.map((item) => {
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
                                            'inline-flex h-10 items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap',
                                            FOCUS_RING,
                                            active
                                                ? 'bg-tab-active text-primary-foreground'
                                                : 'text-muted-foreground hover:bg-accent',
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
                        canRequestChange={can.request_change}
                    />
                )}
                {tab === 'examination' &&
                    (editable ? (
                        <MedicalRecordForm
                            visitId={visit.id}
                            patientName={visit.patient_name}
                            fields={fields}
                            medicalRecord={medicalRecord}
                            canSave={can.update_medical_record}
                            canRequestChange={can.request_change}
                        />
                    ) : (
                        <MedicalRecordReadonly
                            fields={fields}
                            medicalRecord={medicalRecord}
                        />
                    ))}
            </div>
        </>
    );
}

StaffVisitShow.layout = {
    breadcrumbs: [{ title: 'Beranda', href: dashboard() }],
};
