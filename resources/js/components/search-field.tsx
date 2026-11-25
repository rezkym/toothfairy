import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useDebouncedSearch } from '@/hooks/use-debounced-search';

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
 * Kolom cari daftar (D-255) dengan cari otomatis: logika jeda, pembandingan, dan pembatalan ada di
 * `useDebouncedSearch` (dipakai juga filter "Pengguna" audit log); komponen ini hanya menyusun URL dan tampilan.
 * Kata cari kosong menghapus `q` (daftar penuh); kunjungan memakai `replace` agar tombol Kembali tidak melewati
 * tiap pencarian.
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
    const inputRef = useRef<HTMLInputElement>(null);
    const errorId = `${id}-error`;
    const { query, processing, change, submit } = useDebouncedSearch({
        value,
        minLength,
        visit: (keyword, options) => {
            const filters = Object.fromEntries(
                Object.entries(params).filter(([name]) => name !== 'page'),
            );

            router.get(
                url,
                { ...filters, ...(keyword !== '' && { q: keyword }) },
                options,
            );
        },
    });

    // Galat validasi: fokus kembali ke kolom (design/04 §2.1).
    useEffect(() => {
        if (error) {
            inputRef.current?.focus();
        }
    }, [error]);

    function onSubmit(event: FormEvent): void {
        event.preventDefault();
        submit();
    }

    return (
        <form
            role="search"
            className="grid max-w-180 gap-2"
            onSubmit={onSubmit}
        >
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
