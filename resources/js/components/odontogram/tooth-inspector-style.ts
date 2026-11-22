/**
 * Kartu kategori/kondisi dan kartu situs: 3 kolom bila lebar isi panel kanan ≥ 17,5rem (kartu ≥ 89px), selain itu
 * 2 kolom (panel sempit 1024–±1200px) agar teks tidak keluar kartu. Wadah kueri `inspector` dipasang di `ToothInspector`.
 */
export const INSPECTOR_CARD_GRID =
    'grid grid-cols-2 gap-2 @min-[17.5rem]/inspector:grid-cols-3';
