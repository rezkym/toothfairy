import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    APPROVAL_FILTER_KEYS,
    ApprovalFilters,
} from '@/components/appointments/approval-filters';
import {
    priorityAlertText,
    splitByPriority,
} from '@/components/appointments/approval-options';
import type {
    Approval,
    ApprovalFilters as Filters,
} from '@/components/appointments/approval-options';
import { ApprovalSelectedActions } from '@/components/appointments/approval-selected-actions';
import { ApprovalSheet } from '@/components/appointments/approval-sheet';
import {
    ApprovalTable,
    useApprovalTable,
} from '@/components/appointments/approval-table';
import { RejectDialog } from '@/components/appointments/reject-dialog';
import {
    DataTableSelectionSummary,
    DataTableTopRow,
} from '@/components/data-table/data-table';
import { DataTablePagination } from '@/components/data-table/data-table-pagination';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import type { Paginated } from '@/components/paginated';
import type { SessionDoctor } from '@/components/sessions/session-options';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { whatsappError } from '@/components/whatsapp/whatsapp-send-choice';
import type { WhatsappFields } from '@/components/whatsapp/whatsapp-send-choice';
import { WhatsappSendDialog } from '@/components/whatsapp/whatsapp-send-dialog';
import { approve } from '@/routes/staff/appointments';
import { index } from '@/routes/staff/approvals';

/** Props `staff/approvals/index` (domains/04-booking/backend.md §5, D-121). */
type Props = {
    approvals: Paginated<Approval>;
    doctors: SessionDoctor[];
    filters: Filters;
};

/**
 * Sheet/dialog dibuka lewat state, jadi fokus dikembalikan manual ke pemicu (design/04-components/05-overlays-feedback.md §1, design/06-accessibility.md §Fokus keyboard). Bila
 * pemicunya hilang (baris sudah diputuskan), fokus ke daftar (`approval-list`, menggantikan total di atas daftar).
 */
function focusTriggerOrList(event: Event, testId: string): void {
    event.preventDefault();
    const target =
        document.querySelector<HTMLElement>(`[data-test="${testId}"]`) ??
        document.querySelector<HTMLElement>('[data-test="approval-list"]');
    target?.focus();
}

/**
 * `staff/approvals/index` (domains/04-booking/ui.md §2.5, BOOK-14/16/17, teks & pola D-122): filter dokter/cabang/tanggal, grup
 * "Sesi hari ini/berjalan" di atas (alert warning) per halaman, tabel → daftar dua baris di ponsel, sheet detail,
 * "Setujui" (outline sm per baris; utama di sheet) dan "Tolak" (outline merah → dialog alasan). Toast dari flash
 * server (D-120); redirect GET memperbarui daftar dan badge sidebar.
 */
export default function Approvals({ approvals, doctors, filters }: Props) {
    const { errors } = usePage().props;
    const [sheet, setSheet] = useState<{ open: boolean; id: number | null }>({
        open: false,
        id: null,
    });
    const [rejectOpen, setRejectOpen] = useState(false);
    const [approveError, setApproveError] = useState<{
        id: number;
        message: string;
    } | null>(null);
    const [processingId, setProcessingId] = useState<number | null>(null);
    // Dialog setujui (Kirim WhatsApp, D-847): baris yang disetujui dan `data-test` pemicunya untuk fokus kembali.
    const [approveDialog, setApproveDialog] = useState<{
        approval: Approval;
        triggerTestId: string;
        open: boolean;
    } | null>(null);
    const [approveDialogErrors, setApproveDialogErrors] = useState<
        Record<string, string>
    >({});
    // Disimpan sebagai ID: nilai diambil dari props terbaru; baris yang sudah diputuskan hilang dari daftar.
    const selected =
        approvals.data.find((approval) => approval.id === sheet.id) ?? null;
    const { priority, others } = splitByPriority(approvals.data);
    // Satu paginator untuk kedua tabel: baris atas `DataTableTopRow` ("Urutkan menurut" ponsel, "Baris per halaman", kolom cari
    // dari toolbar, ringkasan pilihan; D-331) dan `DataTablePagination` (bawah) dipasang sekali memakai model `othersTable`.
    const priorityTable = useApprovalTable(priority, approvals);
    const othersTable = useApprovalTable(others, approvals);
    // Aksi massal (D-271): pilihan kedua tabel digabung; prioritas dulu, urutan baris.
    const selectedIds = [priorityTable, othersTable]
        .flatMap((table) => table.select?.ids ?? [])
        .map(Number);

    function openSheet(approval: Approval) {
        setApproveError((current) =>
            current?.id === approval.id ? current : null,
        );
        setSheet({ open: true, id: approval.id });
    }

    function setApproveDialogOpen(open: boolean): void {
        setApproveDialog((current) => current && { ...current, open });
    }

    /** Setujui (baris atau sheet) membuka dialog setujui berisi pilihan Kirim WhatsApp lebih dulu (D-847). */
    function requestApprove(approval: Approval, triggerTestId: string) {
        setApproveDialogErrors({});
        setApproveDialog({ approval, triggerTestId, open: true });
    }

    function approveAppointment(approval: Approval, fields: WhatsappFields) {
        router.post(approve.url(approval.id), fields, {
            preserveScroll: true,
            onStart: () => {
                setProcessingId(approval.id);
                setApproveError(null);
                setApproveDialogErrors({});
            },
            // Toast sukses datang dari flash server (`page.flash.toast`, D-120).
            onSuccess: () => {
                setApproveDialogOpen(false);
                setSheet((state) => ({ ...state, open: false }));
            },
            onError: (received) => {
                // Galat `whatsapp_*` (mis. penerima belum dipilih) tampil di dalam dialog yang tetap terbuka (D-847).
                if (whatsappError(received) !== undefined) {
                    setApproveDialogErrors(received);

                    return;
                }

                // 422 aturan bisnis (sesi ditutup/keputusan ulang, D-120) → alert danger di sheet (design/04-components/05-overlays-feedback.md §7).
                setApproveDialogOpen(false);
                setApproveError({
                    id: approval.id,
                    message: Object.values(received)[0] ?? '',
                });
                setSheet({ open: true, id: approval.id });
            },
            onFinish: () => setProcessingId(null),
        });
    }

    const emptyState = (
        <p data-test="approval-empty">
            {filters.q === null
                ? 'Tidak ada pendaftaran yang menunggu persetujuan.'
                : 'Tidak ada pendaftaran yang cocok. Periksa kata kunci.'}
        </p>
    );

    // "Urutkan menurut" (ponsel) cukup sekali, di baris atas; kedua tabel tidak memasangnya.
    const table = (model: typeof priorityTable, testId: string) => (
        <ApprovalTable
            testId={testId}
            table={model}
            processingId={processingId}
            onOpen={openSheet}
            onApprove={(approval) =>
                requestApprove(approval, `approve-approval-${approval.id}`)
            }
            showSortSelect={false}
            emptyState={emptyState}
        />
    );

    return (
        <>
            <Head title="Persetujuan pendaftaran" />

            <div className="space-y-6">
                <header>
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Persetujuan pendaftaran
                    </h1>
                </header>

                <DataTableToolbar
                    url={index().url}
                    data-test="approval-toolbar"
                    search={{
                        id: 'approval-search',
                        label: 'Cari',
                        placeholder: 'Cari nama pasien atau No. RM',
                        error: errors.q,
                    }}
                    filterKeys={APPROVAL_FILTER_KEYS}
                    filters={
                        <ApprovalFilters
                            filters={filters}
                            doctors={doctors}
                            errors={errors}
                        />
                    }
                >
                    <section
                        data-test="approval-list"
                        tabIndex={-1}
                        aria-label="Daftar persetujuan"
                        className="space-y-3 outline-hidden"
                    >
                        <DataTableTopRow
                            table={othersTable}
                            showSortSelect={approvals.data.length > 0}
                            summary={
                                approvals.data.length > 0 ? (
                                    <DataTableSelectionSummary
                                        data-test="approval-selection"
                                        selected={selectedIds.length}
                                        total={approvals.data.length}
                                    />
                                ) : undefined
                            }
                        />

                        {/* D-331: kartu aksi massal SESUDAH baris atas (bar atas dua baris tetap utuh saat baris dicentang). */}
                        <ApprovalSelectedActions
                            ids={selectedIds}
                            onDone={() => {
                                priorityTable.select?.clear();
                                othersTable.select?.clear();
                            }}
                        />

                        {approvals.data.length === 0 &&
                            table(othersTable, 'approval-table')}

                        {priority.length > 0 && (
                            <div className="space-y-3">
                                <Alert
                                    variant="warning"
                                    data-test="approval-priority-alert"
                                >
                                    <AlertTitle>
                                        Sesi hari ini/berjalan
                                    </AlertTitle>
                                    <AlertDescription>
                                        {priorityAlertText(priority.length)}
                                    </AlertDescription>
                                </Alert>
                                {table(
                                    priorityTable,
                                    'approval-priority-table',
                                )}
                            </div>
                        )}

                        {others.length > 0 && (
                            <div className="space-y-3">
                                {priority.length > 0 && (
                                    <h2
                                        data-test="approval-other-heading"
                                        className="pt-3 text-base font-semibold"
                                    >
                                        Sesi lainnya
                                    </h2>
                                )}
                                {table(othersTable, 'approval-table')}
                            </div>
                        )}

                        <DataTablePagination
                            table={othersTable}
                            label="Halaman daftar persetujuan"
                            data-test="approval-pagination"
                        />
                    </section>
                </DataTableToolbar>
            </div>

            <ApprovalSheet
                approval={selected}
                open={sheet.open && selected !== null}
                error={
                    approveError !== null && approveError.id === sheet.id
                        ? approveError.message
                        : null
                }
                processing={processingId !== null && processingId === sheet.id}
                onOpenChange={(open) =>
                    setSheet((state) => ({ ...state, open }))
                }
                onCloseAutoFocus={(event) =>
                    focusTriggerOrList(event, `view-approval-${sheet.id}`)
                }
                onApprove={() =>
                    selected && requestApprove(selected, 'sheet-approve-button')
                }
                onReject={() => setRejectOpen(true)}
            />

            <WhatsappSendDialog
                target={
                    approveDialog && {
                        kind: 'approve',
                        appointmentId: approveDialog.approval.id,
                        patientName: approveDialog.approval.patient.name,
                    }
                }
                open={approveDialog?.open === true}
                onOpenChange={setApproveDialogOpen}
                onCloseAutoFocus={(event) =>
                    focusTriggerOrList(
                        event,
                        approveDialog?.triggerTestId ?? 'approval-list',
                    )
                }
                onConfirm={(fields) =>
                    approveDialog &&
                    approveAppointment(approveDialog.approval, fields)
                }
                processing={
                    processingId !== null &&
                    processingId === approveDialog?.approval.id
                }
                errors={approveDialogErrors}
            />

            <RejectDialog
                target={
                    selected && {
                        id: selected.id,
                        patientName: selected.patient.name,
                    }
                }
                open={rejectOpen}
                onOpenChange={setRejectOpen}
                onRejected={() =>
                    setSheet((state) => ({ ...state, open: false }))
                }
                onCloseAutoFocus={(event) =>
                    focusTriggerOrList(event, 'sheet-reject-button')
                }
            />
        </>
    );
}

Approvals.layout = {
    breadcrumbs: [
        {
            title: 'Persetujuan pendaftaran',
            href: index(),
        },
    ],
};
