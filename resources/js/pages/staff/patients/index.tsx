import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { CONTROL_SIZE } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { PatientTable } from '@/components/patients/patient-table';
import type { StaffPatientListItem } from '@/components/patients/patient-options';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/staff/patients';
import { create as walkIn } from '@/routes/staff/walk-in';

/** Props `staff/patients/index` (03-system-design §2.2, D-132): array langsung, `[]` bila belum mencari/tidak ada hasil. */
type Props = {
    filters: { q: string | null };
    patients: StaffPatientListItem[];
};

/** Batas hasil backend (D-132): tanpa pagination; tepat 20 berarti mungkin masih ada yang lain. */
const RESULT_LIMIT = 20;

/**
 * `staff/patients/index` (design/06 §4, AUTH-18, D-132, teks & pola D-133): kolom cari (nama, HP, No. RM, NIK) di atas
 * tabel → daftar dua baris di ponsel. Pencarian = `router.get ?q=` (tanpa endpoint JSON); `filters.q === null` berarti
 * belum mencari. Tanpa tombol utama (halaman pencarian). Baris tanpa `can_view_detail` tidak bisa dibuka.
 */
export default function PatientsIndex({ filters, patients }: Props) {
    const { errors, auth } = usePage().props;
    const [query, setQuery] = useState(filters.q ?? '');
    const [processing, setProcessing] = useState(false);
    const inputRef = useRef<HTMLInputElement>(null);
    // Pintasan "Daftarkan walk-in" hanya bagi yang boleh membukanya (syarat menu sidebar D-129 butir 3).
    const canWalkIn =
        auth.user.permissions.includes('appointments.manage') &&
        auth.user.permissions.includes('patients.manage');
    const searched = filters.q !== null;
    const hasError = Boolean(errors.q);

    // Galat validasi (q < 2 huruf): fokus kembali ke kolom (design/04 §2.1).
    useEffect(() => {
        if (errors.q) {
            inputRef.current?.focus();
        }
    }, [errors]);

    function search(event: FormEvent): void {
        event.preventDefault();
        router.get(
            index().url,
            { q: query },
            {
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <Head title="Pasien" />

            <div className="space-y-6">
                <header>
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Pasien
                    </h1>
                </header>

                <form
                    role="search"
                    className="grid max-w-180 gap-2"
                    onSubmit={search}
                >
                    <Label htmlFor="patient-search">Cari pasien</Label>
                    <div className="flex gap-2">
                        <Input
                            ref={inputRef}
                            id="patient-search"
                            type="search"
                            autoComplete="off"
                            placeholder="Nama, nomor HP, No. RM, atau NIK"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            className={`${CONTROL_SIZE} min-w-0 flex-1 bg-card`}
                            aria-invalid={hasError ? true : undefined}
                            aria-describedby={
                                hasError ? 'patient-search-error' : undefined
                            }
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            data-test="patient-search-submit"
                            disabled={processing}
                            className={CONTROL_SIZE}
                        >
                            {processing && <Spinner />}
                            Cari
                        </Button>
                    </div>
                    <InputError id="patient-search-error" message={errors.q} />
                </form>

                <section className="space-y-3">
                    {!searched && !hasError && (
                        <p
                            data-test="patient-prompt"
                            className="text-muted-foreground"
                        >
                            Cari pasien dengan nama, nomor HP, No. RM, atau NIK.
                        </p>
                    )}

                    {searched && patients.length === 0 && !hasError && (
                        <p
                            data-test="patient-empty"
                            className="text-muted-foreground"
                        >
                            {canWalkIn ? (
                                <>
                                    Pasien tidak ditemukan. Periksa ejaan atau{' '}
                                    <TextLink
                                        href={walkIn()}
                                        data-test="patient-empty-walk-in-link"
                                    >
                                        Daftarkan walk-in
                                    </TextLink>
                                </>
                            ) : (
                                'Pasien tidak ditemukan. Periksa ejaan kata kunci.'
                            )}
                        </p>
                    )}

                    {searched && patients.length > 0 && (
                        <>
                            <p
                                data-test="patient-count"
                                className="text-sm text-muted-foreground tabular-nums"
                            >
                                {patients.length} pasien
                            </p>
                            {patients.length === RESULT_LIMIT && (
                                <p
                                    data-test="patient-limit-note"
                                    className="text-sm text-muted-foreground"
                                >
                                    Menampilkan 20 pasien pertama. Persempit
                                    kata kunci bila pasien belum ketemu.
                                </p>
                            )}
                            {patients.some(
                                (patient) => !patient.can_view_detail,
                            ) && (
                                <p
                                    data-test="patient-no-detail-note"
                                    className="text-sm text-muted-foreground"
                                >
                                    Detail hanya tersedia untuk pasien dari
                                    praktik Anda atau yang Anda daftarkan.
                                </p>
                            )}
                            <PatientTable patients={patients} />
                        </>
                    )}
                </section>
            </div>
        </>
    );
}

PatientsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Pasien',
            href: index(),
        },
    ],
};
