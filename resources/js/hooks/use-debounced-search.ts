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

/**
 * Satu-satunya logika cari otomatis daftar (D-255, pola `DebouncedInput` contoh resmi TanStack Table): kata cari dikirim
 * `LIST_SEARCH_DEBOUNCE_MS` setelah berhenti mengetik, atau langsung lewat `submit()` (Enter). Kata cari kosong dikirim
 * sebagai `''` (pemanggil membuang parameternya); kata cari yang sama dengan yang berlaku atau sedang diminta, dan kata
 * cari tidak kosong yang lebih pendek dari `minLength`, tidak dikirim. Kunjungan Inertia biasa (sinkron) membatalkan
 * kunjungan sebelumnya yang masih berjalan, jadi hanya respons terakhir yang dipakai. Kunjungan memakai `replace`
 * supaya tombol Kembali tidak melewati tiap pencarian, dan `preserveState` menjaga fokus dan isi kolom.
 */
export function useDebouncedSearch({
    value,
    minLength = 0,
    visit,
}: DebouncedSearchOptions) {
    const [query, setQuery] = useState(value ?? '');
    const [processing, setProcessing] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    // Kata cari kunjungan yang sedang berjalan; selama itu menggantikan `value` sebagai pembanding.
    const inFlight = useRef<string | null>(null);

    useEffect(() => () => clearTimeout(timer.current), []);

    function cancel(): void {
        clearTimeout(timer.current);
    }

    function send(text: string): void {
        const keyword = text.trim();
        const current = inFlight.current ?? value ?? '';

        if (
            keyword === current ||
            (keyword !== '' && keyword.length < minLength)
        ) {
            return;
        }

        visit(keyword, {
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
    }

    function change(text: string): void {
        setQuery(text);
        cancel();
        timer.current = setTimeout(() => send(text), LIST_SEARCH_DEBOUNCE_MS);
    }

    function submit(): void {
        cancel();
        send(query);
    }

    return { query, processing, change, submit, cancel };
}
