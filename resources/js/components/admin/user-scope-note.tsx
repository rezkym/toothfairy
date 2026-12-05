/**
 * Keterangan lingkup halaman Pengguna untuk Admin cabang (MT-T10.4-03, D-242 butir 3c): daftar hanya memuat akun dokter dan asisten
 * di cabangnya. Teks bantu muted (token `text-muted-foreground`), tanpa kontrol.
 */
export function UserScopeNote({ scoped }: { scoped: boolean }) {
    if (!scoped) {
        return null;
    }

    return (
        <p
            data-test="user-scope-note"
            className="text-sm text-muted-foreground"
        >
            Menampilkan akun dokter dan asisten di cabang Anda.
        </p>
    );
}
