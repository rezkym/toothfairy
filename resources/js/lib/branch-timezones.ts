/**
 * Pilihan zona waktu form cabang (D-77, D-497): hanya tiga zona Indonesia, satu sumber di frontend.
 * Daftar yang sama dijaga server oleh enum `App\Enums\BranchTimezone`.
 */
export const BRANCH_TIMEZONES = [
    { value: 'Asia/Jakarta', label: 'WIB — Asia/Jakarta' },
    { value: 'Asia/Makassar', label: 'WITA — Asia/Makassar' },
    { value: 'Asia/Jayapura', label: 'WIT — Asia/Jayapura' },
] as const;

/** Bawaan form tambah = bawaan skema `branches.timezone` (domains/02-access-organization/data.md §1.2). */
export const DEFAULT_BRANCH_TIMEZONE = 'Asia/Jakarta';
