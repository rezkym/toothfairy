/**
 * Nomor HP tampil: mulai `0`, dikelompokkan 4-4-sisa (design/05-ux-writing.md §15.3, contoh 0812 3456 7890).
 * Masukan = format server `62…` (D-49, D-80); kelompok terakhir menampung sisa digit.
 */
export function formatPhone(normalized: string): string {
    const local = `0${normalized.replace(/^62/, '')}`;

    return [local.slice(0, 4), local.slice(4, 8), local.slice(8)]
        .filter((group) => group !== '')
        .join(' ');
}
