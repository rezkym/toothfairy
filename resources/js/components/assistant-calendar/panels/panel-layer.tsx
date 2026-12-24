import * as DialogPrimitive from '@radix-ui/react-dialog';
import { ChevronRight, X } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type PanelKind =
    | 'detail'
    | 'wizard'
    | 'history'
    | 'walk-in'
    | 'session-list'
    | 'needs-attention';

/** Lapisan dalam tumpukan: `index` 0 = paling bawah; `depth` = jumlah panel terbuka di atasnya. */
export type PanelLayerProps = {
    kind: PanelKind;
    index: number;
    depth: number;
    open: boolean;
    onEscape: () => void;
    onPointerDownOutside: (event: Event) => void;
    /** Panel tertutup; `opener` = elemen yang fokus saat panel ini dibuka (pemicunya). */
    onCloseAutoFocus: (opener: HTMLElement | null) => void;
    onExited: () => void;
    children: ReactNode;
};

// Ukuran dan gerak domains/08-assistant-calendar/ui.md §2.8, §3.8, design/02-design-tokens-ukuran.md §7.5 dan design/02-design-tokens.md §10: 540px (`w-135`) di ≥768px, penuh layar di ponsel; ±300ms dengan
// `--motion-panel-*`; reduced motion mematikan geser dan memudar.
const BASE =
    'fixed inset-0 z-50 flex flex-col overflow-hidden bg-card text-card-foreground shadow-float outline-none md:inset-auto md:top-4 md:right-4 md:bottom-4 md:w-135 md:rounded-2xl';
const MOTION =
    'transition-transform duration-(--motion-panel-duration) ease-(--motion-panel-ease) data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 motion-reduce:animate-none motion-reduce:transition-none';
// Panel pertama masuk dari kanan; panel bertumpuk masuk dari kiri panel di bawahnya dan keluar ke kiri (ponsel: dari
// kanan, menutupi panel di bawahnya).
const FIRST_ENTER =
    'data-[state=open]:slide-in-from-right-full data-[state=closed]:slide-out-to-right-full';
const STACKED_ENTER =
    'data-[state=open]:slide-in-from-right-full data-[state=closed]:slide-out-to-right-full md:data-[state=open]:slide-in-from-left-full md:data-[state=closed]:slide-out-to-left-full';
// Posisi ≥768px: panel tepat di bawah teratas terdorong ke kanan 428px (540 + 16 − 128) sehingga hanya tepi kiri
// 112px (`w-28`) terlihat; panel lebih dalam keluar layar (540 + 16 = 556px). Teratas bergeser ke kiri selebar intip +
// celah 12px (`--spacing(3)`, D-321 (10), domains/08-assistant-calendar/ui.md §3.8): 28 + 3 = 31 satuan (124px), jadi tepinya tidak bersentuhan.
const POSITION_BY_DEPTH = [
    'md:-translate-x-31',
    'md:translate-x-107',
    'md:translate-x-139',
];

function positionClass(index: number, depth: number): string | null {
    if (depth === 0) {
        return index === 0 ? null : POSITION_BY_DEPTH[0];
    }

    return POSITION_BY_DEPTH[Math.min(depth, 2)];
}

/**
 * Satu panel tumpukan (domains/08-assistant-calendar/ui.md §2.8, §3.8): satu `Dialog` Radix modal per panel; overlay `--overlay` hanya dipasang panel
 * pertama (panel di atasnya memasang lapisan bening untuk gulir). Panel di bawah panel teratas tetap terpasang tetapi
 * `inert` (intip tidak interaktif). Fokus awal ke judul `h2`.
 */
export function PanelLayer({
    kind,
    index,
    depth,
    open,
    onEscape,
    onPointerDownOutside,
    onCloseAutoFocus,
    onExited,
    children,
}: PanelLayerProps) {
    const isTop = depth === 0;
    // Radix Dialog tanpa `Dialog.Trigger` tidak mengembalikan fokus ke mana pun; pemicu dicatat saat panel dipasang.
    const [opener] = useState(() =>
        document.activeElement instanceof HTMLElement
            ? document.activeElement
            : null,
    );

    return (
        <DialogPrimitive.Root open={open} modal>
            <DialogPrimitive.Portal>
                {index === 0 ? (
                    <DialogPrimitive.Overlay
                        data-test="calendar-panels-overlay"
                        className="fixed inset-0 z-50 bg-overlay data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 motion-reduce:animate-none"
                    />
                ) : (
                    // Lapisan bening: kunci gulir Radix menempel pada Overlay dan hanya mengecualikan panelnya sendiri, jadi
                    // tanpa ini roda dan sentuhan di panel kedua ke atas dibatalkan (D-1033). `style` karena Radix menulis
                    // `pointer-events: auto` inline.
                    <DialogPrimitive.Overlay
                        style={{ pointerEvents: 'none' }}
                    />
                )}
                <DialogPrimitive.Content
                    data-test={`calendar-panel-${kind}`}
                    aria-describedby={undefined}
                    inert={!isTop || !open}
                    className={cn(
                        BASE,
                        MOTION,
                        index === 0 ? FIRST_ENTER : STACKED_ENTER,
                        positionClass(index, depth),
                    )}
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        (event.currentTarget as HTMLElement)
                            .querySelector<HTMLElement>('h2')
                            ?.focus();
                    }}
                    onEscapeKeyDown={(event) => {
                        event.preventDefault();

                        if (isTop && open) {
                            onEscape();
                        }
                    }}
                    onPointerDownOutside={(event) => {
                        event.preventDefault();

                        if (isTop && open) {
                            onPointerDownOutside(event);
                        }
                    }}
                    onInteractOutside={(event) => event.preventDefault()}
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        onCloseAutoFocus(opener);
                    }}
                    onAnimationEnd={(event) => {
                        if (!open && event.target === event.currentTarget) {
                            onExited();
                        }
                    }}
                >
                    {children}
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}

/**
 * Kepala panel (domains/08-assistant-calendar/ui.md §2.10, §3.8): judul `h2` (`tabIndex=-1`, nama dialog) + tombol tutup. Panel pertama: "×"
 * "Tutup" (seluruh tumpukan); panel bertumpuk: `>` "Tutup panel" (hanya panel teratas).
 */
export function PanelHeader({
    title,
    isFirst,
    onClose,
    children,
}: {
    title: ReactNode;
    isFirst: boolean;
    onClose: () => void;
    children?: ReactNode;
}) {
    return (
        <header className="flex items-start gap-3 border-b border-border px-4 py-3 md:px-6 md:py-4">
            <div className="min-w-0 flex-1">
                <DialogPrimitive.Title asChild>
                    <h2
                        tabIndex={-1}
                        className="text-xl font-semibold break-words outline-none"
                    >
                        {title}
                    </h2>
                </DialogPrimitive.Title>
                {children}
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                className="shrink-0 rounded-full"
                aria-label={isFirst ? PANEL_TEXT.close : PANEL_TEXT.closePanel}
                onClick={onClose}
            >
                {isFirst ? (
                    <X aria-hidden className="size-5" />
                ) : (
                    <ChevronRight aria-hidden className="size-5" />
                )}
            </Button>
        </header>
    );
}
