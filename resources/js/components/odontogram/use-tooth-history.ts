import { useEffect, useRef, useState } from 'react';

import { history } from '@/routes/staff/visits/odontogram';

/** Bentuk jawaban: domains/07-odontogram/backend.md §5.6. */
export type ToothHistoryVisit = {
    id: number;
    started_at: string;
    branch_timezone: string;
    doctor_name: string;
    is_current: boolean;
    unchanged: boolean;
    entries: {
        surface: string | null;
        surface_label: string;
        tooth_condition_id: number;
        condition_label: string;
        note: string | null;
    }[];
};

type ToothHistoryPage = {
    visits: ToothHistoryVisit[];
    next_before: number | null;
};

/** Jawaban yang bukan JSON (mis. redirect ke halaman HTML) melempar galat, sama seperti status gagal. */
async function fetchPage(url: string): Promise<ToothHistoryPage> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    return (await response.json()) as ToothHistoryPage;
}

/**
 * Riwayat satu gigi: bagian pertama diambil saat dipasang dan setiap `version` berubah (daftar lama tetap tampil sampai
 * yang baru datang), bagian berikutnya ditempel di bawah. Tidak pernah mengulang sendiri karena tiap permintaan dicatat
 * server sebagai pembacaan. Pemanggil memberi `key` per gigi. Jawaban permintaan yang sudah digantikan diabaikan.
 */
export function useToothHistory(
    visitId: number,
    tooth: number,
    version: number,
) {
    const [page, setPage] = useState<ToothHistoryPage | null>(null);
    const [attempt, setAttempt] = useState(0);
    const [settled, setSettled] = useState<{
        request: string;
        failed: boolean;
    } | null>(null);
    const [older, setOlder] = useState<{
        request: string;
        failed: boolean;
    } | null>(null);
    const [focusId, setFocusId] = useState<number | null>(null);
    const generation = useRef(0);
    const request = `${version}:${attempt}`;

    useEffect(() => {
        const current = generation.current;

        fetchPage(history.url({ visit: visitId, tooth })).then(
            (first) => {
                if (generation.current === current) {
                    setPage(first);
                    setFocusId(null);
                    setSettled({ request, failed: false });
                }
            },
            () => {
                if (generation.current === current) {
                    setSettled({ request, failed: true });
                }
            },
        );

        return () => {
            generation.current += 1;
        };
    }, [visitId, tooth, request]);

    const loadOlder = (before: number) => {
        const current = generation.current;
        setOlder({ request, failed: false });
        fetchPage(
            history.url({ visit: visitId, tooth }, { query: { before } }),
        ).then(
            (next) => {
                if (generation.current !== current || page === null) {
                    return;
                }

                const known = new Set(page.visits.map((visit) => visit.id));
                const added = next.visits.filter(
                    (visit) => !known.has(visit.id),
                );
                setPage({
                    visits: [...page.visits, ...added],
                    next_before: next.next_before,
                });
                setFocusId(added[0]?.id ?? null);
                setOlder(null);
            },
            () => {
                if (generation.current === current) {
                    setOlder({ request, failed: true });
                }
            },
        );
    };

    const pending = settled?.request !== request;
    const olderNow = older?.request === request ? older : null;

    return {
        page,
        pending,
        failed: !pending && settled.failed,
        olderPending: olderNow !== null && !olderNow.failed,
        olderFailed: olderNow?.failed === true,
        /** Kunjungan pertama dari bagian berikutnya yang baru datang. */
        focusId,
        reload: () => setAttempt((count) => count + 1),
        loadOlder,
    };
}
