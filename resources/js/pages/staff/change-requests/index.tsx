import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import type {
    ChangeRequest,
    ChangeRequestFilters,
} from '@/components/change-requests/change-request-options';
import { ChangeRequestSheet } from '@/components/change-requests/change-request-sheet';
import { ChangeRequestStatusTabs } from '@/components/change-requests/change-request-status-tabs';
import { ChangeRequestTable } from '@/components/change-requests/change-request-table';
import { RejectChangeRequestDialog } from '@/components/change-requests/reject-change-request-dialog';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import type { Paginated } from '@/components/paginated';
import { approve, index } from '@/routes/staff/change-requests';

/** Props `staff/change-requests/index` (domains/06-clinical-records/backend.md §5.2, D-176). */
type Props = {
    changeRequests: Paginated<ChangeRequest>;
    filters: ChangeRequestFilters;
};

/** Teks kosong per tab (design/04-components/05-overlays-feedback.md §8, D-177 b). */
const EMPTY_TEXT: Record<ChangeRequestFilters['status'], string> = {
    pending: 'Tidak ada permintaan perubahan yang menunggu persetujuan.',
    completed: 'Belum ada permintaan perubahan yang selesai.',
};

/**
 * Sheet/dialog dibuka lewat state, jadi fokus dikembalikan manual ke pemicu (design/04-components/05-overlays-feedback.md §1, design/06-accessibility.md §Fokus keyboard). Bila
 * pemicunya hilang (permintaan sudah diputuskan), fokus ke daftar (`change-request-list`, menggantikan total di atas daftar).
 */
function focusTriggerOrList(event: Event, testId: string): void {
    event.preventDefault();
    const target =
        document.querySelector<HTMLElement>(`[data-test="${testId}"]`) ??
        document.querySelector<HTMLElement>(
            '[data-test="change-request-list"]',
        );
    target?.focus();
}

/**
 * `staff/change-requests/index` (domains/06-clinical-records/ui.md §2.5, MED-03..05, domains/06-clinical-records/ui.md §1 (Approval klinis), kontrak D-176, teks D-177): tab
 * tautan `Menunggu | Selesai`, tabel → daftar baris di ponsel, sheet perbandingan sebelum/sesudah, dokter "Setujui"
 * (di sheet) + "Tolak" (outline merah → dialog catatan); asisten hanya melihat pengajuannya beserta alasan penolakan.
 * Toast dari flash server (termasuk warning konflik, D-175); redirect memperbarui daftar dan hitungan sidebar.
 */
export default function ChangeRequests({ changeRequests, filters }: Props) {
    const { errors } = usePage().props;
    // Salinan item saat sheet dibuka (pola D-158/D-174): bila sudah diputuskan di tempat lain, baris hilang dari props
    // tetapi sheet tetap menampilkan isinya beserta alert 422.
    const [sheet, setSheet] = useState<{
        open: boolean;
        changeRequest: ChangeRequest | null;
    }>({ open: false, changeRequest: null });
    const [rejectOpen, setRejectOpen] = useState(false);
    const [approveError, setApproveError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const selected = sheet.changeRequest;
    const { data } = changeRequests;

    function openSheet(id: number) {
        const item = data.find((row) => row.id === id) ?? null;
        setApproveError((current) =>
            sheet.changeRequest?.id === id ? current : null,
        );
        setSheet({ open: true, changeRequest: item });
    }

    function approveChangeRequest(item: ChangeRequest) {
        router.post(
            approve.url(item.id),
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setApproveError(null);
                },
                // Toast success/warning (konflik) dari flash server (D-175); keduanya keputusan sah.
                onSuccess: () =>
                    setSheet((state) => ({ ...state, open: false })),
                // 422 `change_request` (sudah diputuskan, D-175) → alert danger di sheet (design/04-components/05-overlays-feedback.md §7).
                onError: (received) =>
                    setApproveError(Object.values(received)[0] ?? null),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <Head title="Permintaan perubahan" />

            <div className="space-y-6">
                <header>
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Permintaan perubahan
                    </h1>
                </header>

                <ChangeRequestStatusTabs status={filters.status} />

                <DataTableToolbar
                    url={index({ query: { status: filters.status } }).url}
                    search={{
                        id: 'change-request-search',
                        label: 'Cari',
                        placeholder: 'Cari nama pasien, No. RM, atau pengaju',
                        error: errors.q,
                    }}
                >
                    <section
                        data-test="change-request-list"
                        tabIndex={-1}
                        aria-label="Daftar permintaan perubahan"
                        className="space-y-3 outline-hidden"
                    >
                        <ChangeRequestTable
                            changeRequests={changeRequests}
                            onOpen={openSheet}
                            emptyState={
                                <p data-test="change-request-empty">
                                    {filters.q === null
                                        ? EMPTY_TEXT[filters.status]
                                        : 'Tidak ada permintaan perubahan yang cocok. Periksa kata kunci.'}
                                </p>
                            }
                        />
                    </section>
                </DataTableToolbar>
            </div>

            <ChangeRequestSheet
                changeRequest={selected}
                open={sheet.open && selected !== null}
                error={approveError}
                processing={processing}
                onOpenChange={(open) =>
                    setSheet((state) => ({ ...state, open }))
                }
                onCloseAutoFocus={(event) =>
                    focusTriggerOrList(
                        event,
                        `view-change-request-${selected?.id}`,
                    )
                }
                onApprove={() => selected && approveChangeRequest(selected)}
                onReject={() => setRejectOpen(true)}
            />

            <RejectChangeRequestDialog
                target={selected}
                open={rejectOpen}
                onOpenChange={setRejectOpen}
                onRejected={() =>
                    setSheet((state) => ({ ...state, open: false }))
                }
                onCloseAutoFocus={(event) =>
                    focusTriggerOrList(event, 'reject-change-request-button')
                }
            />
        </>
    );
}

ChangeRequests.layout = {
    breadcrumbs: [
        {
            title: 'Permintaan perubahan',
            href: index(),
        },
    ],
};
