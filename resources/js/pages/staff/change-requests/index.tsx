import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import { changeRequestsCountText } from '@/components/change-requests/change-request-options';
import type {
    ChangeRequest,
    ChangeRequestFilters,
} from '@/components/change-requests/change-request-options';
import { ChangeRequestSheet } from '@/components/change-requests/change-request-sheet';
import { ChangeRequestStatusTabs } from '@/components/change-requests/change-request-status-tabs';
import { ChangeRequestTable } from '@/components/change-requests/change-request-table';
import { RejectChangeRequestDialog } from '@/components/change-requests/reject-change-request-dialog';
import { LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import type { Paginated } from '@/components/paginated';
import { SearchField } from '@/components/search-field';
import { Pagination } from '@/components/ui/pagination';
import { approve, index } from '@/routes/staff/change-requests';

/** Props `staff/change-requests/index` (03-system-design §2.2, D-176). */
type Props = {
    changeRequests: Paginated<ChangeRequest>;
    filters: ChangeRequestFilters;
};

/** Teks kosong per tab (design/04 §10, D-177 b). */
const EMPTY_TEXT: Record<ChangeRequestFilters['status'], string> = {
    pending: 'Tidak ada permintaan perubahan yang menunggu persetujuan.',
    completed: 'Belum ada permintaan perubahan yang selesai.',
};

/**
 * Sheet/dialog dibuka lewat state, jadi fokus dikembalikan manual ke pemicu (design/04 §8.1, design/07 §5). Bila
 * pemicunya hilang (permintaan sudah diputuskan), fokus ke total di atas daftar (pola D-122 butir 9).
 */
function focusTriggerOrCount(event: Event, testId: string): void {
    event.preventDefault();
    const target =
        document.querySelector<HTMLElement>(`[data-test="${testId}"]`) ??
        document.querySelector<HTMLElement>(
            '[data-test="change-request-count"]',
        );
    target?.focus();
}

/**
 * `staff/change-requests/index` (design/06 §4, MED-03..05, PRD §11.3 Approval klinis, kontrak D-176, teks D-177): tab
 * tautan `Menunggu | Selesai`, total, tabel → daftar baris di ponsel, sheet perbandingan sebelum/sesudah, dokter "Setujui"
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
    const { data, meta, links } = changeRequests;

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
                // 422 `change_request` (sudah diputuskan, D-175) → alert danger di sheet (design/04 §9.4).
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

                <SearchField
                    id="change-request-search"
                    label="Cari"
                    placeholder="Cari nama pasien, No. RM, atau pengaju"
                    url={index().url}
                    value={filters.q}
                    params={{ status: filters.status }}
                    maxLength={LIST_SEARCH_MAX_LENGTH}
                    error={errors.q}
                />

                <section className="space-y-3">
                    <p
                        data-test="change-request-count"
                        tabIndex={-1}
                        className="text-sm text-muted-foreground tabular-nums outline-hidden"
                    >
                        {changeRequestsCountText(meta.total)}
                    </p>

                    {data.length === 0 ? (
                        <p
                            data-test="change-request-empty"
                            className="text-sm text-muted-foreground"
                        >
                            {filters.q === null
                                ? EMPTY_TEXT[filters.status]
                                : 'Tidak ada permintaan perubahan yang cocok. Periksa kata kunci.'}
                        </p>
                    ) : (
                        <ChangeRequestTable
                            changeRequests={data}
                            onOpen={openSheet}
                        />
                    )}

                    <Pagination
                        meta={meta}
                        links={links}
                        label="Halaman daftar permintaan perubahan"
                        data-test="change-request-pagination"
                    />
                </section>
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
                    focusTriggerOrCount(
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
                    focusTriggerOrCount(event, 'reject-change-request-button')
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
