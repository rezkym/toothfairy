/** Jarak popover dari tepi layar (design/04-components/05-overlays-feedback.md §5 Popover); di dalam sheet atau dialog, jarak bawah dihitung dari footer. */
export const POPOVER_EDGE_PADDING = 16;

/**
 * Jarak tabrakan bawah popover di dalam sheet atau dialog: dari tepi bawah layar sampai tepi atas footer tombolnya
 * (design/04-components/01-buttons-forms.md §9 dan §12), sehingga popover tidak menutupi "Simpan" dan "Kembali". Tanpa dialog atau tanpa
 * footer, jaraknya sama dengan sisi lain.
 */
export function bottomCollisionPadding(trigger: HTMLElement | null): number {
    const footer = [
        ...(trigger
            ?.closest('[role="dialog"]')
            ?.querySelectorAll(
                '[data-slot="sheet-footer"], [data-slot="dialog-footer"], footer',
            ) ?? []),
    ].at(-1);

    if (footer === undefined) {
        return POPOVER_EDGE_PADDING;
    }

    return Math.max(
        POPOVER_EDGE_PADDING,
        window.innerHeight - footer.getBoundingClientRect().top,
    );
}
