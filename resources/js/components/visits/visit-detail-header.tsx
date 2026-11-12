import { ClipboardList } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import type { StaffVisit } from '@/components/visits/staff-visit';
import { formatLongDate } from '@/lib/format-date';

/**
 * Header objek `staff/visits/show` (design/06 §4, design/03 §5, D-168 butir h, pola D-142): kotak ikon netral, h1 nama
 * pasien + badge netral No. RM, meta "tanggal lengkap zona cabang · dokter · cabang". <1024px judul top bar "Kunjungan"
 * (D-46), jadi nama pasien tampil sebagai paragraf di sini. Tanpa tombol ("Cetak PDF" = MT-T6.10).
 */
export function VisitDetailHeader({ visit }: { visit: StaffVisit }) {
    const meta = [
        formatLongDate(visit.started_at, visit.branch_timezone),
        visit.doctor_name,
        visit.branch_name,
    ].join(' · ');

    return (
        <header
            data-test="visit-detail-header"
            className="flex items-start gap-3"
        >
            <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                <ClipboardList aria-hidden className="size-5" />
            </div>
            <div className="min-w-0 space-y-1">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <p
                        data-test="visit-patient-name"
                        className="text-lg font-semibold break-words lg:hidden"
                    >
                        {visit.patient_name}
                    </p>
                    <h1 className="hidden text-2xl font-semibold break-words lg:block">
                        {visit.patient_name}
                    </h1>
                    <Badge
                        tone="neutral"
                        data-test="visit-rm-badge"
                        className="tabular-nums"
                    >
                        {visit.medical_record_number}
                    </Badge>
                </div>
                <p
                    data-test="visit-meta"
                    className="text-sm break-words text-muted-foreground"
                >
                    {meta}
                </p>
            </div>
        </header>
    );
}
