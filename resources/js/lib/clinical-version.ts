import type { Page } from '@inertiajs/core';
import { router } from '@inertiajs/react';

import type { SavedVersion } from '@/types/ui';

/** Identitas baris yang disimpan; harus sama persis dengan identitas pada flash `saved_version`. */
export type SavedVersionTarget = Omit<SavedVersion, 'version'>;

/** Teks saat simpanan terlihat sukses tetapi versi barunya tidak ikut datang (design/05-ux-writing-galat.md §10). */
export const UNCERTAIN_SAVE_TEXT =
    'Belum pasti tersimpan. Salin isian Anda bila masih diperlukan, lalu muat ulang untuk memeriksanya.';

/**
 * Versi baru milik permintaan ini dari flash `saved_version` (domains/06-clinical-records/backend.md §3.5); null bila
 * flash tidak ada atau milik permintaan lain, karena flash dititipkan di sesi dan bisa terambil jawaban lain.
 */
export function savedVersion(
    page: Pick<Page, 'flash'>,
    target: SavedVersionTarget,
): number | null {
    // Kunci flash lain milik fiturnya masing-masing, jadi tipenya dipasang di titik baca ini saja.
    const saved = page.flash.saved_version as SavedVersion | undefined;
    const isOwn =
        saved !== undefined &&
        saved.kind === target.kind &&
        saved.visit_id === target.visit_id &&
        saved.tooth_number === target.tooth_number &&
        saved.follow_up_id === target.follow_up_id;

    return isOwn ? saved.version : null;
}

/**
 * "Muat ulang" halaman kunjungan (D-985): hanya dari klik. Halaman dipasang ulang dari data terbaru, tab tetap karena
 * URL sama, lalu fokus ke tab aktif.
 */
export function reloadVisitPage(): void {
    router.visit(window.location.href, {
        preserveState: false,
        preserveScroll: true,
        replace: true,
        onSuccess: () => {
            requestAnimationFrame(() =>
                document
                    .querySelector<HTMLElement>(
                        '[data-test="visit-tabs"] [aria-current="page"]',
                    )
                    ?.focus(),
            );
        },
    });
}
