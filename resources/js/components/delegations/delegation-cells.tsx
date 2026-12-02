import {
    useDelegationDetail,
    useOpenRequest,
    useRevokeDelegation,
} from '@/components/delegations/delegation-actions-context';
import { delegationChips } from '@/components/delegations/delegation-options';
import type {
    AssistantDelegation,
    Delegation,
    DelegationFieldOption,
    DelegationRequest,
} from '@/components/delegations/delegation-options';
import { ExpandableText } from '@/components/expandable-text';
import { RowOpenButton } from '@/components/row-open-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTimeWithZone } from '@/lib/format-date';

/** Chip neutral per field + chip izin tampilan (D-171, D-174). */
export function DelegationChipsCell({
    fields,
    canManageVisibility,
}: {
    fields: DelegationFieldOption[];
    canManageVisibility: boolean;
}) {
    return (
        <ul className="flex flex-wrap gap-1.5">
            {delegationChips(fields, canManageVisibility).map((label) => (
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
    );
}

/**
 * Tanggal + jam + singkatan zona cabang; di ponsel diberi awalan "Berlaku sampai:" (design/07 §3). Di bentuk tabel baris boleh
 * terpotong di antara tanggal dan jam ("20 Nov 2036," / "17.00 WITA"), tidak di antara jam dan zona (R5 P3): masing-masing
 * dibungkus `@table:whitespace-nowrap`. Teks sel identik dengan `formatDateTimeWithZone` (helper tidak diubah).
 */
export function ValidUntilCell({
    value,
    timezone,
}: {
    value: string;
    timezone: string;
}) {
    const text = formatDateTimeWithZone(value, timezone);
    const split = text.indexOf(', ');
    const nowrap = '@table:whitespace-nowrap';

    return (
        <>
            <span className="@table:hidden">Berlaku sampai: </span>
            {split === -1 ? (
                text
            ) : (
                <>
                    <span className={nowrap}>{text.slice(0, split + 1)}</span>{' '}
                    <span className={nowrap}>{text.slice(split + 2)}</span>
                </>
            )}
        </>
    );
}

/**
 * Tombol teks "Detail" (D-332, A3): hanya di bentuk tabel (kolom ≥ 35rem), tempat Field/Cabang/Alasan disembunyikan; dialog atau
 * sheetnya diurus halaman. Di bentuk ringkas semua data sudah tampil, jadi tombol ini tersembunyi.
 */
function DetailButton({
    label,
    testId,
    onClick,
}: {
    label: string;
    testId: string;
    onClick: () => void;
}) {
    return (
        <Button
            type="button"
            variant="outline"
            aria-label={label}
            data-test={testId}
            className="hidden h-11 md:h-8 @table:inline-flex"
            onClick={onClick}
        >
            Detail
        </Button>
    );
}

/** Detail delegasi (dokter: nama asisten; asisten: nama dokter) → dialog detail (D-332). */
export function DelegationDetailButton({
    delegation,
}: {
    delegation: Delegation | AssistantDelegation;
}) {
    const onDetail = useDelegationDetail();
    const name =
        'doctor_name' in delegation
            ? delegation.doctor_name
            : delegation.assistant_name;

    return (
        <DetailButton
            label={`Lihat detail delegasi ${name}`}
            testId={`view-delegation-detail-${delegation.id}`}
            onClick={() => onDetail(delegation.id)}
        />
    );
}

/** Detail permintaan dokter → sheet D-174 yang sama dengan nama (D-332, A5 a); fokus kembali ke tombol ini. */
export function RequestDetailButton({
    request,
}: {
    request: DelegationRequest;
}) {
    const onOpen = useOpenRequest();

    return (
        <DetailButton
            label={`Lihat detail permintaan ${request.assistant_name}`}
            testId={`view-delegation-request-detail-${request.id}`}
            onClick={() => onOpen(request.id, 'detail')}
        />
    );
}

/** Detail permintaan milik asisten → dialog detail (D-332). */
export function MyRequestDetailButton({
    request,
}: {
    request: DelegationRequest;
}) {
    const onDetail = useDelegationDetail();

    return (
        <DetailButton
            label={`Lihat detail permintaan ${request.doctor_name}`}
            testId={`view-my-delegation-request-detail-${request.id}`}
            onClick={() => onDetail(request.id)}
        />
    );
}

/** Aksi baris delegasi dokter: "Detail" (di kiri, hanya bentuk tabel) lalu "Cabut" (D-332, A3). */
export function DelegationActionsCell({
    delegation,
}: {
    delegation: Delegation;
}) {
    return (
        <div className="flex items-center justify-end gap-1">
            <DelegationDetailButton delegation={delegation} />
            <DelegationRevokeCell delegation={delegation} />
        </div>
    );
}

/** "Cabut" hanya untuk delegasi yang belum Dicabut (D-170); dialognya diurus halaman. */
export function DelegationRevokeCell({
    delegation,
}: {
    delegation: Delegation;
}) {
    const onRevoke = useRevokeDelegation();

    return (
        delegation.status !== 'revoked' && (
            <Button
                type="button"
                variant="outline"
                aria-label={`Cabut delegasi ${delegation.assistant_name}`}
                data-test={`revoke-delegation-${delegation.id}`}
                className="h-11 text-danger-foreground md:h-8"
                onClick={() => onRevoke(delegation.id)}
            >
                Cabut
            </Button>
        )
    );
}

/** Nama asisten pada permintaan = tombol pembuka sheet detail (pola D-122); keyboard membuka lewat tombol ini. */
export function RequestOpenCell({ request }: { request: DelegationRequest }) {
    const onOpen = useOpenRequest();

    return (
        <RowOpenButton
            data-test={`view-delegation-request-${request.id}`}
            aria-label={`Lihat permintaan ${request.assistant_name}`}
            onClick={() => onOpen(request.id)}
        >
            {request.assistant_name}
        </RowOpenButton>
    );
}

/** Dokter pada permintaan milik asisten; permintaan Ditolak menampilkan "Catatan penolakan: …" di bawahnya. */
export function MyRequestDoctorCell({
    request,
}: {
    request: DelegationRequest;
}) {
    const prefix = `my-delegation-request-${request.id}`;

    return (
        <>
            <p
                data-test={`${prefix}-doctor`}
                className="text-base font-semibold break-words @table:text-sm @table:font-medium"
            >
                {request.doctor_name}
            </p>
            {request.status === 'rejected' && request.review_note !== null && (
                <div
                    data-test={`${prefix}-review-note`}
                    className="mt-1 text-sm text-muted-foreground"
                >
                    <ExpandableText>
                        {`Catatan penolakan: ${request.review_note}`}
                    </ExpandableText>
                </div>
            )}
        </>
    );
}
