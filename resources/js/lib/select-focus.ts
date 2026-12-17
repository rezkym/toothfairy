/**
 * Radix mengembalikan fokus ke pemicu lewat timer sesudah daftar pilihan dilepas. Bila pengguna sudah memindahkan fokus
 * ke kontrol lain (mis. membuka kalender filter Tanggal), fokus itu tidak direbut: kalau tidak, popover tertutup sendiri.
 * Daftar sudah lepas saat timer jalan, jadi `body` berarti tidak ada kontrol lain yang diberi fokus dan pemulihan tetap
 * berlaku (keyboard dan mouse).
 *
 * Satu penjaga untuk setiap `SelectContent` yang berdampingan dengan kontrol lain (design/04-components/04-data-table.md §Filter pilihan,
 * D-785): filter pilihan Data Table dan pemilih dokter ponsel kalender asisten.
 */
export function keepFocusMovedByUser(event: Event): void {
    if (document.activeElement !== document.body) {
        event.preventDefault();
    }
}
