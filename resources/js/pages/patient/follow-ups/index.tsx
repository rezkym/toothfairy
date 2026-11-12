import { Head, Link } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';

import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import { PatientFollowUpList } from '@/components/follow-ups/patient-follow-up-list';
import { Button } from '@/components/ui/button';
import { PatientHistoryTabs } from '@/components/visits-history/patient-history-tabs';
import { create as booking } from '@/routes/patient/booking';
import { index } from '@/routes/patient/follow-ups';

/** Props `patient/follow-ups/index` (03-system-design §2.2 "Data kontrol", D-189). */
type Props = {
    followUps: PatientFollowUp[];
};

/**
 * `patient/follow-ups/index` (design/06 §3, MED-07, PRD §11.1 Tindak lanjut, D-189, teks D-190 d): h1 "Jadwal kontrol",
 * tombol utama "Daftar ke dokter" (→ `patient.booking.create` tanpa prefill, D-189 c), daftar jadwal kontrol seluruh
 * keluarga. Tab tautan `Kunjungan | Kontrol` (MT-T6.9-02, D-36, D-192 b) di bawah header.
 */
export default function FollowUpIndex({ followUps }: Props) {
    return (
        <>
            <Head title="Jadwal kontrol" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* Ponsel/tablet: h1 ada di top bar pasien (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Jadwal kontrol
                    </h1>

                    <Button
                        asChild
                        className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                    >
                        <Link
                            href={booking()}
                            data-test="patient-follow-ups-register"
                        >
                            <CalendarPlus aria-hidden />
                            Daftar ke dokter
                        </Link>
                    </Button>
                </header>

                <PatientHistoryTabs active="follow-ups" />

                <PatientFollowUpList followUps={followUps} />
            </div>
        </>
    );
}

FollowUpIndex.layout = {
    breadcrumbs: [
        {
            title: 'Jadwal kontrol',
            href: index(),
        },
    ],
};
