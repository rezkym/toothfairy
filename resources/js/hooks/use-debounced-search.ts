import type { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { LIST_SEARCH_DEBOUNCE_MS } from '@/components/list-search';

/** Opsi kunjungan `router.get` yang disiapkan hook; pemanggil meneruskannya apa adanya ke `router.get`. */
export type DebouncedVisitOptions = NonNullable<
    Parameters<typeof router.get>[2]
>;

type DebouncedSearchOptions = {
    /** Kata cari yang sedang berlaku (dari props server atau URL); `null`/kosong = belum mencari. */
    value: string | null;
    /** Kata cari lebih pendek dari ini tidak dikirim (halaman pasien: `PATIENT_LIST_SEARCH_MIN_LENGTH`). Bawaan 0. */
    minLength?: number;
    /** Mengirim kunjungan untuk `keyword` (sudah dipangkas; kosong = hapus kata cari); `options` dari hook dipakai apa adanya. */
    visit: (keyword: string, options: DebouncedVisitOptions) => void;
};

/** Bagian detail event `inertia:before`/`inertia:finish` yang dipakai hook (event dikirim Inertia ke `document`). */
type VisitEvent = CustomEvent<{
    visit: {
        id: string;
        method: string;
        async?: boolean;
        preserveState?: unknown;
    };
}>;

/**
 * Satu-satunya logika cari otomatis daftar (D-255, pola `DebouncedInput` contoh resmi TanStack Table): kata cari dikirim
 * `LIST_SEARCH_DEBOUNCE_MS` setelah berhenti mengetik, atau langsung lewat `submit()` (Enter). Kata cari kosong dikirim
 * sebagai `''` (pemanggil membuang parameternya); kata cari yang sama dengan yang berlaku atau sedang diminta, dan kata
 * cari tidak kosong yang lebih pendek dari `minLength`, tidak dikirim. Kunjungan Inertia biasa (sinkron) membatalkan
 * kunjungan sebelumnya yang masih berjalan, jadi hanya respons terakhir yang dipakai. Kunjungan memakai `replace`
 * supaya tombol Kembali tidak melewati tiap pencarian, dan `preserveState` menjaga fokus dan isi kolom.
 *
 * Balapan cari + filter (tahap 2): bila filter halaman berubah (kunjungan GET lain yang menjaga keadaan halaman) saat
 * jeda cari masih berjalan atau kiriman cari belum selesai, jeda dibatalkan supaya kiriman cari tidak membawa filter lama
 * dan menimpa filter baru. Setelah kunjungan filter itu selesai dan halaman dirender ulang dengan filter baru, kata cari
 * terkini dikirim sekali lagi, sehingga filter dan kata cari sama-sama berlaku. Berlaku untuk semua halaman karena
 * dikerjakan di sini, bukan di tiap filter.
 */
export function useDebouncedSearch({
    value,
    minLength = 0,
    visit,
}: DebouncedSearchOptions) {
    const [query, setQuery] = useState(value ?? '');
    const [processing, setProcessing] = useState(false);
    // Memicu kirim ulang di render setelah halaman (props dan URL baru) dipasang.
    const [resend, setResend] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    // Kata cari kunjungan yang sedang berjalan; selama itu menggantikan `value` sebagai pembanding.
    const inFlight = useRef<string | null>(null);
    // Kata cari terkini yang diketik, dan nilai props terbaru (kiriman berjeda tidak boleh memakai tangkapan lama).
    const typed = useRef(value ?? '');
    const latest = useRef({ value, minLength, visit });
    // Kunjungan filter yang ditunggu selesai sebelum kata cari dikirim ulang.
    const waitingFor = useRef<string | null>(null);
    const timerPending = useRef(false);
    // Benar hanya selama `visit` milik hook ini dipanggil (event `before` dikirim serempak), agar tidak dikira kunjungan filter.
    const ownVisit = useRef(false);

    useEffect(() => {
        latest.current = { value, minLength, visit };
    });

    useEffect(() => () => clearTimeout(timer.current), []);

    function cancel(): void {
        clearTimeout(timer.current);
        timerPending.current = false;
    }

    function send(text: string): void {
        const keyword = text.trim();
        const { value: current, minLength: min, visit: go } = latest.current;

        if (
            keyword === (inFlight.current ?? current ?? '') ||
            (keyword !== '' && keyword.length < min)
        ) {
            return;
        }

        ownVisit.current = true;
        go(keyword, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                inFlight.current = keyword;
                setProcessing(true);
            },
            // Kunjungan yang dibatalkan kunjungan lebih baru tidak mematikan indikator milik kunjungan baru.
            onFinish: () => {
                if (inFlight.current === keyword) {
                    inFlight.current = null;
                    setProcessing(false);
                }
            },
        });
        ownVisit.current = false;
    }

    // Filter halaman berubah: batalkan jeda, lalu kirim ulang kata cari terkini setelah kunjungan filter selesai.
    useEffect(() => {
        function onBefore(event: Event): void {
            const { visit: pending } = (event as VisitEvent).detail;
            const isFilterVisit =
                pending.method === 'get' &&
                !pending.async &&
                pending.preserveState === true;
            const hasUnsentKeyword =
                timerPending.current || inFlight.current !== null;

            if (ownVisit.current || !isFilterVisit || !hasUnsentKeyword) {
                return;
            }

            cancel();
            inFlight.current = null;
            setProcessing(false);
            waitingFor.current = pending.id;
        }

        function onFinish(event: Event): void {
            const { visit: finished } = (event as VisitEvent).detail;

            if (
                waitingFor.current !== null &&
                finished.id === waitingFor.current
            ) {
                waitingFor.current = null;
                setResend(true);
            }
        }

        document.addEventListener('inertia:before', onBefore);
        document.addEventListener('inertia:finish', onFinish);

        return () => {
            document.removeEventListener('inertia:before', onBefore);
            document.removeEventListener('inertia:finish', onFinish);
        };
    }, []);

    useEffect(() => {
        if (resend) {
            setResend(false);
            send(typed.current);
        }
    }, [resend]);

    function change(text: string): void {
        setQuery(text);
        typed.current = text;
        cancel();
        timerPending.current = true;
        timer.current = setTimeout(() => {
            timerPending.current = false;
            send(text);
        }, LIST_SEARCH_DEBOUNCE_MS);
    }

    function submit(): void {
        cancel();
        send(query);
    }

    return { query, processing, change, submit, cancel };
}
