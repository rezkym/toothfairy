import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Stethoscope } from 'lucide-react';

import { MedicalRecordForm } from '@/components/visits/medical-record-form';
import { MedicalRecordReadonly } from '@/components/visits/medical-record-readonly';
import type {
    MedicalRecordFieldVisibility,
    StaffMedicalRecord,
    StaffVisit,
} from '@/components/visits/staff-visit';
import { VisitDetailHeader } from '@/components/visits/visit-detail-header';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes/staff';
import { show } from '@/routes/staff/visits';

/** Props `staff/visits/show` (03-system-design §2.2, D-167). */
type Props = {
    visit: StaffVisit;
    medicalRecord: StaffMedicalRecord;
    fields: MedicalRecordFieldVisibility[];
    can: { update_medical_record: boolean };
};

/** Cincin fokus design/07 §5 (2px `--ring` berjarak 2px, D-114). */
const FOCUS_RING =
    'outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/**
 * `staff/visits/show` tab Pemeriksaan (design/06 §4, MED-02, MED-09, D-167, D-168): header objek kunjungan, tab pill
 * tunggal "Pemeriksaan" (Odontogram/Lampiran/Kontrol/Visibilitas dirender tiketnya, pola D-133), kartu per field. Dokter
 * pemilik: form + "Simpan"; asisten: hanya-baca. Belum ada tautan masuk (MT-T6.9-02), tanpa "Cetak PDF" (MT-T6.10).
 */
export default function StaffVisitShow({
    visit,
    medicalRecord,
    fields,
    can,
}: Props) {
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

                {/* design/03 §7: tab pill ber-URL; baru "Pemeriksaan" yang ada (D-168 butir a). */}
                <nav
                    aria-label="Bagian kunjungan"
                    data-test="visit-tabs"
                    className="-mx-1 overflow-x-auto"
                >
                    <ul className="flex w-max gap-1 p-1">
                        <li>
                            <Link
                                href={show(visit.id)}
                                preserveScroll
                                aria-current="page"
                                className={cn(
                                    'inline-flex h-10 items-center rounded-full bg-tab-active px-4 text-sm font-medium whitespace-nowrap text-primary-foreground',
                                    FOCUS_RING,
                                )}
                            >
                                <Stethoscope
                                    aria-hidden
                                    className="mr-2 size-4"
                                />
                                Pemeriksaan
                            </Link>
                        </li>
                    </ul>
                </nav>

                {can.update_medical_record ? (
                    <MedicalRecordForm
                        visitId={visit.id}
                        fields={fields}
                        medicalRecord={medicalRecord}
                    />
                ) : (
                    <MedicalRecordReadonly
                        fields={fields}
                        medicalRecord={medicalRecord}
                    />
                )}
            </div>
        </>
    );
}

StaffVisitShow.layout = {
    breadcrumbs: [{ title: 'Beranda', href: dashboard() }],
};
