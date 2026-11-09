import type { ReactNode } from 'react';
import { Card } from '@/components/ui/card';

/**
 * Satu seksi halaman pengaturan (design/06 §5, TASTE §8.2, teks D-109): baris label di kiri (judul + deskripsi abu)
 * dan panel field di kanan (kartu design/04 §3: radius 16, padding 20, ponsel 16, tanpa bayangan). Mulai 768px dua
 * kolom, di bawahnya bertumpuk. `id` membentuk `data-test` dan id judul; isi panel (field + satu tombol Simpan) dari pemanggil.
 */
export function SettingsSection({
    id,
    title,
    description,
    children,
}: {
    id: string;
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <section
            data-test={`settings-section-${id}`}
            aria-labelledby={`settings-section-${id}-title`}
            className="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] md:gap-8"
        >
            <div data-test="settings-section-label" className="space-y-1">
                <h2
                    id={`settings-section-${id}-title`}
                    className="text-base font-semibold"
                >
                    {title}
                </h2>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            <Card
                data-test="settings-section-panel"
                className="gap-0 rounded-2xl p-4 shadow-none md:p-5"
            >
                {children}
            </Card>
        </section>
    );
}
