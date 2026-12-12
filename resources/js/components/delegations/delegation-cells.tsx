import {
    useOpenRequest,
    useRevokeDelegation,
} from '@/components/delegations/delegation-actions-context';
import { delegationChips } from '@/components/delegations/delegation-options';
import type {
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
 * Tanggal + jam + singkatan zona cabang; di ponsel diberi awalan "Berlaku sampai:" (design/05-ux-writing.md §15.1). Mulai 768px baris boleh
 * terpotong di antara tanggal dan jam ("20 Nov 2036," / "17.00 WITA"), tidak di antara jam dan zona (R5 P3): masing-masing
 * dibungkus `md:whitespace-nowrap`. Teks sel identik dengan `formatDateTimeWithZone` (helper tidak diubah).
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
    const nowrap = 'md:whitespace-nowrap';

    return (
        <>
            <span className="md:hidden">Berlaku sampai: </span>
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
                className="text-base font-semibold break-words md:text-sm md:font-medium"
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
