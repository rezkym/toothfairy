import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { FormEvent } from 'react';
import { SEARCH_KEY } from '@/components/data-table/data-table-query';
import InputError from '@/components/input-error';
import { LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useDebouncedSearch } from '@/hooks/use-debounced-search';

type SearchFieldProps = {
    id: string;
    /** Nama aksesibel kolom (label tersembunyi `sr-only`; tampilan memakai ikon cari dan placeholder). */
    label: string;
    placeholder: string;
    /** Alamat halaman daftar; pencarian dikirim ke sini sebagai `?{name}=`. */
    url: string;
    /** Kunci query kata cari; bawaan `q`. Audit log memakai `causer` (filter pengguna, D-218). */
    name?: string;
    /** Kata cari yang sedang berlaku (dari props server/URL); `null` bila belum mencari. */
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
 * Kolom cari daftar (D-255) di bar atas Data Table: ikon cari di dalam kolom (berganti indikator memuat saat mengirim),
 * label `sr-only`, galat di bawah kolom. Cari otomatis: logika jeda, pembandingan, dan pembatalan ada di
 * `useDebouncedSearch` (dipakai juga filter "Pengguna" audit log); komponen ini hanya menyusun URL dan tampilan.
 * Kata cari kosong menghapus `q` (daftar penuh); kunjungan memakai `replace` agar tombol Kembali tidak melewati
 * tiap pencarian.
 */
export function SearchField({
    id,
    label,
    placeholder,
    url,
    name = SEARCH_KEY,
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
                Object.entries(params).filter(([key]) => key !== 'page'),
            );

            router.get(
                url,
                { ...filters, ...(keyword !== '' && { [name]: keyword }) },
                options,
            );
        },
    });

    // Galat validasi: fokus kembali ke kolom (design/04-components/01-buttons-forms.md §8).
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
        <form role="search" className="grid min-w-0 gap-1" onSubmit={onSubmit}>
            <Label htmlFor={id} className="sr-only">
                {label}
            </Label>
            <div className="relative">
                {/* Ikon cari dan indikator memuat bergantian di tempat yang sama agar tata letak tidak bergeser. */}
                <span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted-foreground">
                    {processing ? (
                        <Spinner aria-label="Memuat hasil" />
                    ) : (
                        <Search aria-hidden className="size-4" />
                    )}
                </span>
                <Input
                    ref={inputRef}
                    id={id}
                    type="search"
                    autoComplete="off"
                    placeholder={placeholder}
                    maxLength={maxLength}
                    value={query}
                    onChange={(event) => change(event.target.value)}
                    className="min-w-0 bg-card pl-9 text-base md:text-base"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? errorId : undefined}
                />
            </div>
            <InputError id={errorId} message={error} />
        </form>
    );
}
