/**
 * Pengganti `window.matchMedia` untuk test jsdom (jsdom tidak menyediakannya). Dipakai test yang merender komponen berhook
 * `useIsPhone` (mis. `DataTableToolbar` yang membungkus tabel, D-331): panggil di `beforeAll(() => { stubMatchMedia(); })`.
 * Tidak menimpa `matchMedia` yang sudah ada; `matches` bawaan false = layar lebar (≥768px). Test yang perlu ponsel
 * memasang `vi.stubGlobal('matchMedia', …)` sendiri per test.
 */
export function stubMatchMedia(matches = false): void {
    window.matchMedia ??= ((query: string) => ({
        matches,
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
        onchange: null,
    })) as unknown as typeof window.matchMedia;
}
