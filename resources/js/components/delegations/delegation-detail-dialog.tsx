import type { ComponentProps, ReactNode } from 'react';
import {
    DELEGATION_REQUEST_STATUS_TONE,
    DELEGATION_STATUS_TONE,
    delegationChips,
} from '@/components/delegations/delegation-options';
import type {
    AssistantDelegation,
    Delegation,
    DelegationFieldOption,
    DelegationRequest,
} from '@/components/delegations/delegation-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatDateTimeWithZone } from '@/lib/format-date';

/**
 * Isi dialog detail yang seragam untuk tiga sumber (delegasi dokter/asisten dan permintaan milik asisten, D-332): kolom yang
 * tidak muat di bentuk tabel (Field, Cabang, Alasan, ...) pindah ke sini lewat tombol "Detail".
 */
export type DelegationDetail = {
    /** Judul = nama lawan (asisten untuk dokter, dokter untuk asisten). */
    title: string;
    description: string;
    statusLabel: string;
    statusTone: ComponentProps<typeof Badge>['tone'];
    validUntil: string;
    timezone: string;
    branchName: string;
    fields: DelegationFieldOption[];
    canManageVisibility: boolean;
    reason: string | null;
    reviewNote: string | null;
};

/** Delegasi dokter (`assistant_name`) atau milik asisten (`doctor_name`, D-173). */
export function delegationDetail(
    item: Delegation | AssistantDelegation,
): DelegationDetail {
    return {
        title: 'doctor_name' in item ? item.doctor_name : item.assistant_name,
        description: `Delegasi edit · ${item.branch_name}`,
        statusLabel: item.status_label,
        statusTone: DELEGATION_STATUS_TONE[item.status],
        validUntil: item.valid_until,
        timezone: item.branch_timezone,
        branchName: item.branch_name,
        fields: item.allowed_fields,
        canManageVisibility: item.can_manage_visibility,
        reason: null,
        reviewNote: null,
    };
}

/** Permintaan; `audience` menentukan nama lawan pada judul (dokter melihat asisten, asisten melihat dokter). */
export function requestDetail(
    request: DelegationRequest,
    audience: 'doctor' | 'assistant',
): DelegationDetail {
    return {
        title:
            audience === 'assistant'
                ? request.doctor_name
                : request.assistant_name,
        description: `Permintaan delegasi edit · ${request.branch_name}`,
        statusLabel: request.status_label,
        statusTone: DELEGATION_REQUEST_STATUS_TONE[request.status],
        validUntil: request.requested_valid_until,
        timezone: request.branch_timezone,
        branchName: request.branch_name,
        fields: request.requested_fields,
        canManageVisibility: request.can_manage_visibility,
        reason: request.reason,
        reviewNote: request.review_note,
    };
}

/** Satu baris keterangan: label abu di kiri, nilai di kanan; garis tipis antarbaris (tanpa kartu bersarang). */
function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid grid-cols-[6.5rem_minmax(0,1fr)] items-baseline gap-x-4 border-b border-rule py-3 text-sm last:border-b-0 sm:grid-cols-[8rem_minmax(0,1fr)]">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="min-w-0 break-words">{children}</dd>
        </div>
    );
}

function DelegationDetailBody({ detail }: { detail: DelegationDetail }) {
    const chips = delegationChips(detail.fields, detail.canManageVisibility);

    return (
        <>
            <DialogHeader className="text-left">
                <DialogTitle className="break-words">
                    {detail.title}
                </DialogTitle>
                <DialogDescription className="break-words">
                    {detail.description}
                </DialogDescription>
            </DialogHeader>

            <dl data-test="delegation-detail-list">
                <Row label="Status">
                    <Badge tone={detail.statusTone}>{detail.statusLabel}</Badge>
                </Row>
                <Row label="Berlaku sampai">
                    <span className="tabular-nums">
                        {formatDateTimeWithZone(
                            detail.validUntil,
                            detail.timezone,
                        )}
                    </span>
                </Row>
                <Row label="Cabang">{detail.branchName}</Row>
                <Row label="Field">
                    {chips.length === 0 ? (
                        <span className="text-muted-foreground">—</span>
                    ) : (
                        <ul className="flex flex-wrap gap-1.5">
                            {chips.map((label) => (
                                <li key={label} className="max-w-full min-w-0">
                                    <Badge
                                        tone="neutral"
                                        className="h-auto min-h-6 max-w-full rounded-lg py-0.5 whitespace-normal"
                                    >
                                        {label}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                </Row>
                {detail.reason !== null && (
                    <Row label="Alasan">
                        <span className="whitespace-pre-wrap">
                            {detail.reason}
                        </span>
                    </Row>
                )}
                {detail.reviewNote !== null && (
                    <Row label="Catatan penolakan">
                        <span className="whitespace-pre-wrap">
                            {detail.reviewNote}
                        </span>
                    </Row>
                )}
            </dl>
        </>
    );
}

/**
 * Dialog detail delegasi/permintaan (D-332, keputusan user 2 Des 2026): memuat keterangan yang disembunyikan tabel bentuk
 * tabel. Hanya baca: satu tombol "Tutup", tanpa Cabut/Setujui (aksi tetap di baris/sheet). Halaman menyimpan ID dan
 * memberikan `detail` dari props terbaru (pola D-87); fokus kembali ke tombol "Detail" pemicu lewat `onCloseAutoFocus`.
 */
export function DelegationDetailDialog({
    detail,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    detail: DelegationDetail | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    if (detail === null) {
        return null;
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="delegation-detail-dialog"
                onCloseAutoFocus={onCloseAutoFocus}
            >
                <DelegationDetailBody detail={detail} />
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="close-delegation-detail-button"
                        onClick={() => onOpenChange(false)}
                    >
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
