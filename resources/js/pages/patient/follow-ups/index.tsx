import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';

import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import { PatientFollowUpTable } from '@/components/follow-ups/patient-follow-up-table';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import {
    PATIENT_LIST_SEARCH_MAX_LENGTH,
    PATIENT_LIST_SEARCH_MIN_LENGTH,
} from '@/components/list-search';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';
import { PatientHistoryTabs } from '@/components/visits-history/patient-history-tabs';
import { create as booking } from '@/routes/patient/booking';
import { index } from '@/routes/patient/follow-ups';

/** Props `patient/follow-ups/index` (domains/06-clinical-records/backend.md §5.2 (`patient/follow-ups/index`), D-189). */
type Props = {
    followUps: Paginated<PatientFollowUp>;
    /** Kata cari (D-255). */
    filters: { q: string | null };
};

/**
 * `patient/follow-ups/index` (domains/06-clinical-records/ui.md §2.7, MED-07, domains/06-clinical-records/ui.md §1 (Tindak lanjut), D-189, teks D-190 d): h1 "Jadwal kontrol",
 * tombol utama "Daftar ke dokter" (→ `patient.booking.create` tanpa prefill, D-189 c), daftar jadwal kontrol seluruh
 * keluarga berupa Data Table dengan cari otomatis (anggota, dokter, cabang; D-255) dan paginasi bawaan TanStack (D-265). Tab tautan `Kunjungan | Kontrol` (MT-T6.9-02, D-36,
 * D-192 b) di bawah header.
 */
export default function FollowUpIndex({ followUps, filters }: Props) {
    const { errors } = usePage().props;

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

                <DataTableToolbar
                    url={index().url}
                    search={{
                        id: 'follow-up-search',
                        label: 'Cari jadwal kontrol',
                        placeholder: 'Anggota keluarga, dokter, atau cabang',
                        maxLength: PATIENT_LIST_SEARCH_MAX_LENGTH,
                        minLength: PATIENT_LIST_SEARCH_MIN_LENGTH,
                        error: errors.q,
                    }}
                >
                    <PatientFollowUpTable
                        followUps={followUps}
                        emptyState={
                            filters.q === null
                                ? 'Belum ada jadwal kontrol.'
                                : 'Jadwal kontrol tidak ditemukan. Periksa ejaan kata kunci.'
                        }
                    />
                </DataTableToolbar>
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
