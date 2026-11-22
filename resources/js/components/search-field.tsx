import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import { Button } from '@/components/ui/button';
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
    /** Galat validasi server untuk `q` (mis. "Ketik minimal 2 huruf."). */
    error?: string;
};

/**
 * Kolom cari daftar (D-255): kirim saat tombol/Enter, tanpa debounce (pola `staff/patients/index`, D-133 butir 2).
 * Kata kunci kosong menghapus `q` dari query sehingga daftar penuh tampil kembali.
 */
export function SearchField({
    id,
    label,
    placeholder,
    url,
    value,
    params = {},
    maxLength = LIST_SEARCH_MAX_LENGTH,
    error,
}: SearchFieldProps) {
    const [query, setQuery] = useState(value ?? '');
    const [processing, setProcessing] = useState(false);
    const inputRef = useRef<HTMLInputElement>(null);
    const errorId = `${id}-error`;

    // Galat validasi: fokus kembali ke kolom (design/04 §2.1).
    useEffect(() => {
        if (error) {
            inputRef.current?.focus();
        }
    }, [error]);

    function search(event: FormEvent): void {
        event.preventDefault();
        const keyword = query.trim();
        const filters = Object.fromEntries(
            Object.entries(params).filter(([name]) => name !== 'page'),
        );

        router.get(
            url,
            { ...filters, ...(keyword !== '' && { q: keyword }) },
            {
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <form role="search" className="grid max-w-180 gap-2" onSubmit={search}>
            <Label htmlFor={id}>{label}</Label>
            <div className="flex gap-2">
                <Input
                    ref={inputRef}
                    id={id}
                    type="search"
                    autoComplete="off"
                    placeholder={placeholder}
                    maxLength={maxLength}
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    className="min-w-0 flex-1 bg-card"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? errorId : undefined}
                />
                <Button type="submit" variant="outline" disabled={processing}>
                    {processing && <Spinner />}
                    Cari
                </Button>
            </div>
            <InputError id={errorId} message={error} />
        </form>
    );
}
