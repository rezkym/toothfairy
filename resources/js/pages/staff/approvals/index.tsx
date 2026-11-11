import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ApprovalFilters } from '@/components/appointments/approval-filters';
import {
    approvalRangeText,
    approvalsCountText,
    priorityAlertText,
    splitByPriority,
} from '@/components/appointments/approval-options';
import type {
    Approval,
    ApprovalFilters as Filters,
    ApprovalPaginator,
} from '@/components/appointments/approval-options';
import { ApprovalSheet } from '@/components/appointments/approval-sheet';
import { ApprovalTable } from '@/components/appointments/approval-table';
import { RejectDialog } from '@/components/appointments/reject-dialog';
import type { SessionDoctor } from '@/components/sessions/session-options';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { approve } from '@/routes/staff/appointments';
import { index } from '@/routes/staff/approvals';

/** Props `staff/approvals/index` (03-system-design §2.2, D-121). */
type Props = {
    approvals: ApprovalPaginator;
    doctors: SessionDoctor[];
    filters: Filters;
};

/**
 * Sheet/dialog dibuka lewat state, jadi fokus dikembalikan manual ke pemicu (design/04 §8.1, design/07 §5). Bila
 * pemicunya hilang (baris sudah diputuskan), fokus ke total di atas daftar (D-122 butir 9).
 */
function focusTriggerOrCount(event: Event, testId: string): void {
    event.preventDefault();
    const target =
        document.querySelector<HTMLElement>(`[data-test="${testId}"]`) ??
        document.querySelector<HTMLElement>('[data-test="approval-count"]');
    target?.focus();
}

/**
 * `staff/approvals/index` (design/06 §4, BOOK-14/16/17, teks & pola D-122): filter dokter/cabang/tanggal, grup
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
    // Disimpan sebagai ID: nilai diambil dari props terbaru; baris yang sudah diputuskan hilang dari daftar.
    const selected =
        approvals.data.find((approval) => approval.id === sheet.id) ?? null;
    const { priority, others } = splitByPriority(approvals.data);
    const { meta, links } = approvals;

    function openSheet(approval: Approval) {
        setApproveError((current) =>
            current?.id === approval.id ? current : null,
        );
        setSheet({ open: true, id: approval.id });
    }

    function approveAppointment(approval: Approval) {
        router.post(
            approve.url(approval.id),
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessingId(approval.id);
                    setApproveError(null);
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-120).
                onSuccess: () =>
                    setSheet((state) => ({ ...state, open: false })),
                // 422 aturan bisnis (sesi ditutup/keputusan ulang, D-120) → alert danger di sheet (design/04 §9.4).
                onError: (received) => {
                    setApproveError({
                        id: approval.id,
                        message: Object.values(received)[0] ?? '',
                    });
                    setSheet({ open: true, id: approval.id });
                },
                onFinish: () => setProcessingId(null),
            },
        );
    }

    const table = (rows: Approval[], testId: string) => (
        <ApprovalTable
            testId={testId}
            approvals={rows}
            processingId={processingId}
            onOpen={openSheet}
            onApprove={approveAppointment}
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

                <ApprovalFilters
                    filters={filters}
                    doctors={doctors}
                    errors={errors}
                />

                <section className="space-y-3">
                    <p
                        data-test="approval-count"
                        tabIndex={-1}
                        className="text-sm text-muted-foreground tabular-nums outline-hidden"
                    >
                        {approvalsCountText(meta.total)}
                    </p>

                    {approvals.data.length === 0 && (
                        <p
                            data-test="approval-empty"
                            className="text-sm text-muted-foreground"
                        >
                            Tidak ada pendaftaran yang menunggu persetujuan.
                        </p>
                    )}

                    {priority.length > 0 && (
                        <div className="space-y-3">
                            <Alert
                                variant="warning"
                                data-test="approval-priority-alert"
                            >
                                <AlertTitle>Sesi hari ini/berjalan</AlertTitle>
                                <AlertDescription>
                                    {priorityAlertText(priority.length)}
                                </AlertDescription>
                            </Alert>
                            {table(priority, 'approval-priority-table')}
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
                            {table(others, 'approval-table')}
                        </div>
                    )}

                    {meta.last_page > 1 &&
                        meta.from !== null &&
                        meta.to !== null && (
                            <nav
                                data-test="approval-pagination"
                                aria-label="Halaman daftar persetujuan"
                                className="flex flex-col gap-3 pt-2 md:flex-row md:items-center md:justify-between"
                            >
                                <p
                                    data-test="approval-range"
                                    className="text-sm text-muted-foreground tabular-nums"
                                >
                                    {approvalRangeText(
                                        meta.from,
                                        meta.to,
                                        meta.total,
                                    )}
                                </p>
                                <div className="flex gap-2">
                                    <PageLink
                                        href={links.prev}
                                        testId="approval-prev"
                                    >
                                        Sebelumnya
                                    </PageLink>
                                    <PageLink
                                        href={links.next}
                                        testId="approval-next"
                                    >
                                        Berikutnya
                                    </PageLink>
                                </div>
                            </nav>
                        )}
                </section>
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
                    focusTriggerOrCount(event, `view-approval-${sheet.id}`)
                }
                onApprove={() => selected && approveAppointment(selected)}
                onReject={() => setRejectOpen(true)}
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
                    focusTriggerOrCount(event, 'sheet-reject-button')
                }
            />
        </>
    );
}

/** Tombol paginasi outline; tanpa tautan (halaman pertama/terakhir) = nonaktif (D-122 butir 4). */
function PageLink({
    href,
    testId,
    children,
}: {
    href: string | null;
    testId: string;
    children: string;
}) {
    if (href === null) {
        return (
            <Button
                type="button"
                variant="outline"
                disabled
                aria-disabled="true"
                data-test={testId}
                className="h-11 flex-1 md:h-10 md:flex-none"
            >
                {children}
            </Button>
        );
    }

    return (
        <Button
            asChild
            variant="outline"
            className="h-11 flex-1 md:h-10 md:flex-none"
        >
            <Link href={href} preserveScroll data-test={testId}>
                {children}
            </Link>
        </Button>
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
