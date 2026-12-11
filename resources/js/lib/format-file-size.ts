const KILOBYTE = 1024;
const MEGABYTE = KILOBYTE * KILOBYTE;

/**
 * Ukuran file untuk teks UI (design/05-ux-writing.md §15.3, D-187 f), basis 1024 sama dengan server (10240 KB = 10 MB, D-184 b):
 * < 1 MB → `{n} KB` dibulatkan ke atas (minimal 1 KB); ≥ 1 MB → `{n} MB` maksimal satu desimal berkoma locale `id`.
 */
export function formatFileSize(bytes: number): string {
    if (bytes < MEGABYTE) {
        const kilobytes = Math.max(1, Math.ceil(bytes / KILOBYTE));

        return `${new Intl.NumberFormat('id-ID').format(kilobytes)} KB`;
    }

    return `${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 }).format(bytes / MEGABYTE)} MB`;
}
