import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { focusTrigger } from '@/components/form-sheet';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import type { Paginated } from '@/components/paginated';
import {
    SESSION_FILTER_KEYS,
    SessionFilters,
    useSortParams,
    visitFilters,
} from '@/components/sessions/session-filters';
import type {
    Session,
    SessionDoctor,
    SessionFilters as Filters,
    SessionStateOption,
} from '@/components/sessions/session-options';
import { SessionSheet } from '@/components/sessions/session-sheet';
import { SessionTable } from '@/components/sessions/session-table';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/staff/sessions';

/** Props `staff/sessions/index` (domains/03-schedule-sessions/backend.md §5, D-100). */
type Props = {
    sessions: Paginated<Session>;
    doctors: SessionDoctor[];
    filters: Filters;
    sessionSettings: { default_session_capacity: number };
    sessionStates: SessionStateOption[];
};

/**
 * `staff/sessions/index` (domains/03-schedule-sessions/ui.md §2, SCHED-06/08/09, teks & pola D-102): bar atas (cari, tanggal, dokter, cabang, Reset;
 * semuanya langsung berlaku), tabel tanggal/jam/dokter/cabang/terisi/status (ponsel: daftar dua baris, design/03-layout-navigation.md §6),
 * tombol utama "Buat sesi manual" dan "Ubah" per baris yang membuka sheet. Badge warning "Terdampak" di sel Status bila
 * daftar terdampak tidak kosong; daftarnya tampil di sheet Ubah sesi (SCHED-12, D-103, D-104).
 */
export default function Sessions({
    sessions,
    doctors,
    filters,
    sessionSettings,
    sessionStates,
}: Props) {
    const { errors } = usePage().props;
    const sort = useSortParams();
    const [sheet, setSheet] = useState<{ open: boolean; id: number | null }>({
        open: false,
        id: null,
    });
    // Disimpan sebagai ID: nilai diambil dari props terbaru agar tetap benar setelah props disegarkan.
    const editedSession =
        sessions.data.find((session) => session.id === sheet.id) ?? null;
    const hasPractice = doctors.length > 0;

    return (
        <>
            <Head title="Sesi" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Sesi
                    </h1>
                    <div className="flex flex-col gap-2 md:ml-auto md:items-end">
                        <Button
                            type="button"
                            data-test="add-session-button"
                            disabled={!hasPractice}
                            className="h-11 w-full md:h-10 md:w-auto"
                            onClick={() => setSheet({ open: true, id: null })}
                        >
                            <Plus aria-hidden />
                            Buat sesi manual
                        </Button>
                        {!hasPractice && (
                            <p
                                data-test="no-practice-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Belum ada praktik aktif yang dapat Anda atur.
                            </p>
                        )}
                    </div>
                </header>

                <DataTableToolbar
                    url={index().url}
                    data-test="session-filters"
                    search={{
                        id: 'session-search',
                        label: 'Cari',
                        placeholder: 'Cari nama dokter atau cabang',
                        error: errors.q,
                    }}
                    filterKeys={SESSION_FILTER_KEYS}
                    filters={
                        <SessionFilters
                            filters={filters}
                            doctors={doctors}
                            errors={errors}
                        />
                    }
                >
                    <section className="space-y-3">
                        <SessionTable
                            sessions={sessions}
                            doctors={doctors}
                            isFiltered={filters.q !== null}
                            onEdit={(id) => setSheet({ open: true, id })}
                        />
                    </section>
                </DataTableToolbar>
            </div>

            <SessionSheet
                session={editedSession}
                doctors={doctors}
                states={sessionStates}
                defaultDate={filters.date}
                defaultCapacity={sessionSettings.default_session_capacity}
                open={sheet.open}
                onOpenChange={(open) =>
                    setSheet((state) => ({ ...state, open }))
                }
                onCloseAutoFocus={(event) =>
                    focusTrigger(
                        event,
                        sheet.id === null
                            ? 'add-session-button'
                            : `edit-session-${sheet.id}`,
                    )
                }
                // Server mengalihkan ke `staff.sessions.index` tanpa query (D-100): kembali ke filter aktif (D-102 butir 9).
                onSaved={() => visitFilters(filters, sort)}
            />
        </>
    );
}

Sessions.layout = {
    breadcrumbs: [
        {
            title: 'Sesi',
            href: index(),
        },
    ],
};
