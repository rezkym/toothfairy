/**
 * Keterangan lingkup halaman audit log untuk Admin cabang (MT-T10.4-04, D-244 butir 5): daftar hanya memuat catatan yang berkaitan
 * dengan cabangnya. Teks bantu muted (token `text-muted-foreground`), tanpa kontrol.
 */
export function AuditLogScopeNote({ scoped }: { scoped: boolean }) {
    if (!scoped) {
        return null;
    }

    return (
        <p
            data-test="audit-log-scope-note"
            className="text-sm text-muted-foreground"
        >
            Menampilkan catatan yang berkaitan dengan cabang Anda.
        </p>
    );
}
