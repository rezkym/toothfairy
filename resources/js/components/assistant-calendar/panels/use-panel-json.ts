import { useEffect, useRef, useState } from 'react';

const HTTP_NOT_FOUND = 404;

export type PanelJson<T> = {
    /** `loading` = belum ada data (skeleton); muat ulang mempertahankan data lama tanpa skeleton (design/04-components/05-overlays-feedback.md §8). */
    status: 'loading' | 'error' | 'ready';
    data: T | null;
    reload: () => void;
};

/**
 * GET JSON panel saat dibuka (pola `doctors/doctor-invites-sheet.tsx`, D-310 butir 7): `same-origin`, `no-store`,
 * `Accept: application/json`. 404 (di luar scope, tidak membocorkan keberadaan) diteruskan ke `onNotFound`; galat lain =
 * keadaan `error` dengan "Coba lagi". `url` null = tidak memuat (tumpukan tanpa pendaftaran). Respons yang datang sesudah URL berganti atau panel ditutup diabaikan.
 */
export function usePanelJson<T>(
    url: string | null,
    onNotFound: () => void,
): PanelJson<T> {
    const [loaded, setLoaded] = useState<{ url: string; data: T } | null>(null);
    const [failedUrl, setFailedUrl] = useState<string | null>(null);
    const [attempt, setAttempt] = useState(0);
    const notFoundRef = useRef(onNotFound);

    useEffect(() => {
        notFoundRef.current = onNotFound;
    });

    useEffect(() => {
        if (url === null) {
            return;
        }

        let isCurrent = true;

        fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json' },
        })
            .then(async (response) => {
                if (response.status === HTTP_NOT_FOUND) {
                    if (isCurrent) {
                        notFoundRef.current();
                    }

                    return;
                }

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const payload = (await response.json()) as T;

                if (isCurrent) {
                    setFailedUrl(null);
                    setLoaded({ url, data: payload });
                }
            })
            .catch(() => {
                if (isCurrent) {
                    setFailedUrl(url);
                }
            });

        return () => {
            isCurrent = false;
        };
    }, [url, attempt]);

    const data = loaded !== null && loaded.url === url ? loaded.data : null;
    const status = statusOf(url !== null && failedUrl === url, data);

    return {
        status,
        data,
        reload: () => {
            setFailedUrl(null);
            setAttempt((count) => count + 1);
        },
    };
}

function statusOf<T>(
    isFailed: boolean,
    data: T | null,
): PanelJson<T>['status'] {
    if (isFailed) {
        return 'error';
    }

    return data === null ? 'loading' : 'ready';
}
