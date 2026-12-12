/**
 * Pilihan zona waktu form cabang (D-77): tiga zona Indonesia, satu sumber di frontend.
 * Server menerima zona IANA mana pun tetapi belum mengirim daftar opsi; bila daftar opsi dikirim
 * server kelak, konstanta ini diganti dengan props.
 */
export const BRANCH_TIMEZONES = [
    { value: 'Asia/Jakarta', label: 'WIB — Asia/Jakarta' },
    { value: 'Asia/Makassar', label: 'WITA — Asia/Makassar' },
    { value: 'Asia/Jayapura', label: 'WIT — Asia/Jayapura' },
] as const;

/** Bawaan form tambah = bawaan skema `branches.timezone` (domains/02-access-organization/data.md §1.2). */
export const DEFAULT_BRANCH_TIMEZONE = 'Asia/Jakarta';

/**
 * Opsi untuk satu cabang: tiga zona di atas, ditambah nilai cabang bila di luar tiga itu
 * agar nilainya tidak hilang saat form dibuka.
 */
export function branchTimezoneOptions(
    current: string,
): { value: string; label: string }[] {
    const options: { value: string; label: string }[] = [...BRANCH_TIMEZONES];

    return options.some((option) => option.value === current)
        ? options
        : [...options, { value: current, label: current }];
}
