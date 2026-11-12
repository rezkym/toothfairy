import { ClipboardList, Printer } from 'lucide-react';

import { CONTROL_SIZE } from '@/components/form-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { StaffVisit } from '@/components/visits/staff-visit';
import { formatLongDate } from '@/lib/format-date';
import { summaryPdf } from '@/routes/staff/visits';

/**
 * Header objek `staff/visits/show` (design/06 §4, design/03 §5, D-168 butir h, pola D-142): kotak ikon netral, h1 nama
 * pasien + badge netral No. RM, meta "tanggal lengkap zona cabang · dokter · cabang". <1024px judul top bar "Kunjungan"
 * (D-46), jadi nama pasien tampil sebagai paragraf di sini. Tombol sekunder "Cetak PDF" di kanan (design/06 §4, ODONTO-09,
 * D-193 f): tautan biasa (respons PDF, bukan halaman Inertia) ke tab baru; ponsel turun ke baris sendiri penuh lebar.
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
            className="flex flex-wrap items-start justify-between gap-3"
        >
            <div className="flex min-w-0 items-start gap-3">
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
            </div>
            <Button
                asChild
                variant="outline"
                className={`${CONTROL_SIZE} w-full sm:w-auto`}
            >
                <a
                    href={summaryPdf(visit.id).url}
                    target="_blank"
                    rel="noopener"
                    data-test="visit-print-button"
                >
                    <Printer aria-hidden />
                    Cetak PDF
                </a>
            </Button>
        </header>
    );
}
