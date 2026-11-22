import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { focusTrigger } from '@/components/form-sheet';
import { LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import type { Paginated } from '@/components/paginated';
import { SearchField } from '@/components/search-field';
import {
    filterParams,
    SessionFilters,
    visitFilters,
} from '@/components/sessions/session-filters';
import { sessionsCountText } from '@/components/sessions/session-options';
import type {
    Session,
    SessionDoctor,
    SessionFilters as Filters,
    SessionStateOption,
} from '@/components/sessions/session-options';
import { SessionSheet } from '@/components/sessions/session-sheet';
import { SessionTable } from '@/components/sessions/session-table';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { index } from '@/routes/staff/sessions';

/** Props `staff/sessions/index` (03-system-design §2.2, D-100). */
type Props = {
    sessions: Paginated<Session>;
    doctors: SessionDoctor[];
    filters: Filters;
    sessionSettings: { default_session_capacity: number };
    sessionStates: SessionStateOption[];
};

/**
 * `staff/sessions/index` (design/06 §4, SCHED-06/08/09, teks & pola D-102): filter tanggal/dokter/cabang yang
 * langsung diterapkan, total, tabel tanggal/jam/dokter/cabang/terisi/status (ponsel: daftar dua baris, design/03 §6),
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

                <SessionFilters
                    filters={filters}
                    doctors={doctors}
                    errors={errors}
                />

                <SearchField
                    id="session-search"
                    label="Cari"
                    placeholder="Cari nama dokter atau cabang"
                    url={index().url}
                    value={filters.q}
                    params={filterParams(filters)}
                    maxLength={LIST_SEARCH_MAX_LENGTH}
                    error={errors.q}
                />

                <section className="space-y-3">
                    <p
                        data-test="session-count"
                        className="text-sm text-muted-foreground tabular-nums"
                    >
                        {sessionsCountText(sessions.meta.total)}
                    </p>
                    <SessionTable
                        sessions={sessions.data}
                        doctors={doctors}
                        onEdit={(id) => setSheet({ open: true, id })}
                    />
                    {sessions.data.length === 0 && (
                        <p
                            data-test="session-empty"
                            className="text-sm text-muted-foreground"
                        >
                            {filters.q === null
                                ? 'Belum ada sesi pada tanggal ini.'
                                : 'Tidak ada sesi yang cocok. Periksa kata kunci.'}
                        </p>
                    )}
                    <Pagination
                        meta={sessions.meta}
                        links={sessions.links}
                        label="Halaman daftar sesi"
                    />
                </section>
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
                onSaved={() => visitFilters(filters)}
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
