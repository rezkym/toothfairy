import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import {
    remainingText,
    sessionRowSentence,
} from '@/components/dashboard/needs-attention-text';
import type {
    NeedsAttention,
    NeedsAttentionSessionRow,
} from '@/types/needs-attention';

type Props = {
    sessions: NonNullable<NeedsAttention['sessions']>;
    /** Tombol aksi per baris; dashboard memakai "Lihat sesi", panel kalender "Buka tanggal". */
    action: (row: NeedsAttentionSessionRow) => ReactNode;
    /** Kelas tambahan tiap baris (panel kalender memberi permukaan netral seperti baris panel lain). */
    rowClassName?: string;
};

/** Daftar baris sesi "perlu ditangani" jenis 1, dipakai kartu dashboard dan panel kalender; kalimat sisa bila total melebihi baris. */
export function NeedsAttentionSessionList({
    sessions,
    action,
    rowClassName,
}: Props) {
    const remaining = sessions.total - sessions.rows.length;

    return (
        <div className="space-y-3">
            <ul className="space-y-3">
                {sessions.rows.map((row) => (
                    <li
                        key={row.session_id}
                        className={cn(
                            'flex flex-col gap-2 md:flex-row md:items-center md:justify-between md:gap-4',
                            rowClassName,
                        )}
                    >
                        <p className="text-sm">{sessionRowSentence(row)}</p>
                        {action(row)}
                    </li>
                ))}
            </ul>
            {remaining > 0 && (
                <p className="text-sm text-muted-foreground">
                    {remainingText(remaining)}
                </p>
            )}
        </div>
    );
}
