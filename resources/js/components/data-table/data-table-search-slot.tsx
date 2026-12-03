import { createContext, useContext } from 'react';
import type { ReactNode } from 'react';

/**
 * Kelompok cari yang "dipinjamkan" `DataTableToolbar` (yang membungkus tabel) kepada baris atas tabel di bawahnya (D-331):
 * kolom cari milik halaman, tetapi letaknya di baris yang sama dengan "Baris per halaman" milik tabel, dan urutan Tab harus
 * mengikuti urutan tampilan (filter → Reset → Baris per halaman → Cari). `null` = tidak ada kelompok cari untuk baris atas
 * (toolbar tanpa children, atau ponsel yang menaruh kolom cari di baris sendiri). Dikonsumsi hanya `DataTableTopRow`; satu
 * toolbar membungkus satu tabel berpaginasi (dua pemilik kolom cari yang sama akan membuat id ganda).
 */
const SearchSlotContext = createContext<ReactNode>(null);

export const SearchSlotProvider = SearchSlotContext.Provider;

export function useSearchSlot(): ReactNode {
    return useContext(SearchSlotContext);
}
