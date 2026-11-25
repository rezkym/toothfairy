import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import {
    LIST_SEARCH_DEBOUNCE_MS,
    LIST_SEARCH_MAX_LENGTH,
} from '@/components/list-search';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

type SearchFieldProps = {
    id: string;
    label: string;
    placeholder: string;
    /** Alamat halaman daftar; pencarian dikirim ke sini sebagai `?q=`. */
    url: string;
    /** `q` yang sedang berlaku (dari props server); `null` bila belum mencari. */
    value: string | null;
    /** Filter lain yang dipertahankan; `page` selalu dibuang sehingga hasil kembali ke halaman 1. */
    params?: Record<string, string | number>;
    /** Bawaan: batas daftar admin dan operasional (`LIST_SEARCH_MAX_LENGTH`); halaman pasien memberi batasnya sendiri. */
    maxLength?: number;
    /** Kata cari lebih pendek dari ini tidak dikirim (halaman pasien: `PATIENT_LIST_SEARCH_MIN_LENGTH`). Bawaan 0. */
    minLength?: number;
    /** Galat validasi server untuk `q` (mis. "Ketik minimal 2 huruf."). */
    error?: string;
};

/**
 * Kolom cari daftar (D-255) dengan cari otomatis: pola `DebouncedInput` contoh resmi TanStack Table. Kata cari dikirim
 * `LIST_SEARCH_DEBOUNCE_MS` setelah berhenti mengetik, atau langsung dengan Enter; tanpa tombol "Cari". Kata cari kosong
 * menghapus `q` (daftar penuh); kata cari yang sama dengan yang berlaku (atau sedang diminta) tidak dikirim. Kunjungan
 * Inertia biasa (sinkron) membatalkan kunjungan sebelumnya yang masih berjalan, jadi hanya respons terakhir yang dipakai.
 * `preserveState` menjaga fokus dan isi kolom saat respons datang.
 */
export function SearchField({
    id,
    label,
    placeholder,
    url,
    value,
    params = {},
    maxLength = LIST_SEARCH_MAX_LENGTH,
    minLength = 0,
    error,
}: SearchFieldProps) {
    const [query, setQuery] = useState(value ?? '');
    const [processing, setProcessing] = useState(false);
    const inputRef = useRef<HTMLInputElement>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    // Kata cari kunjungan yang sedang berjalan; selama itu menggantikan `value` sebagai pembanding.
    const inFlight = useRef<string | null>(null);
    const errorId = `${id}-error`;

    // Galat validasi: fokus kembali ke kolom (design/04 §2.1).
    useEffect(() => {
        if (error) {
            inputRef.current?.focus();
        }
    }, [error]);

    useEffect(() => () => clearTimeout(timer.current), []);

    function send(text: string): void {
        const keyword = text.trim();
        const current = inFlight.current ?? value ?? '';

        if (
            keyword === current ||
            (keyword !== '' && keyword.length < minLength)
        ) {
            return;
        }

        const filters = Object.fromEntries(
            Object.entries(params).filter(([name]) => name !== 'page'),
        );

        router.get(
            url,
            { ...filters, ...(keyword !== '' && { q: keyword }) },
            {
                preserveState: true,
                preserveScroll: true,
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
            },
        );
    }

    function change(text: string): void {
        setQuery(text);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => send(text), LIST_SEARCH_DEBOUNCE_MS);
    }

    function submit(event: FormEvent): void {
        event.preventDefault();
        clearTimeout(timer.current);
        send(query);
    }

    return (
        <form role="search" className="grid max-w-180 gap-2" onSubmit={submit}>
            <div className="flex items-center gap-2">
                <Label htmlFor={id}>{label}</Label>
                {/* Ruang tetap untuk indikator memuat agar tata letak tidak bergeser. */}
                <span className="flex size-4 items-center">
                    {processing && <Spinner aria-label="Memuat hasil" />}
                </span>
            </div>
            <Input
                ref={inputRef}
                id={id}
                type="search"
                autoComplete="off"
                placeholder={placeholder}
                maxLength={maxLength}
                value={query}
                onChange={(event) => change(event.target.value)}
                className="min-w-0 bg-card"
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? errorId : undefined}
            />
            <InputError id={errorId} message={error} />
        </form>
    );
}
