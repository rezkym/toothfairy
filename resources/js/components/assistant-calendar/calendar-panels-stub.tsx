import { useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';
import type { CalendarPanelsProps } from '@/types/assistant-calendar';

/**
 * STUB SEMENTARA untuk `CalendarPanels` (milik worker P, `panels/calendar-panels.tsx`; 03 §2.2, design/04 §16): memenuhi
 * antarmuka `CalendarPanelsProps` supaya halaman kalender bisa dijalankan selama F1. Hanya menampilkan jenis panel teratas
 * dan tombol "Tutup". Cara menukar (F2): di `pages/staff/assistant-dashboard.tsx` ganti satu impor
 * `CalendarPanelsStub` dari berkas ini menjadi
 * `import { CalendarPanels } from '@/components/assistant-calendar/panels/calendar-panels'`, lalu hapus berkas ini.
 */
export function CalendarPanelsStub({ state, onClose }: CalendarPanelsProps) {
    const top = state.stack[state.stack.length - 1];
    const heading = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        heading.current?.focus();
    }, [top]);

    if (top === undefined) {
        return null;
    }

    return (
        <div
            role="dialog"
            aria-labelledby="calendar-panels-stub-title"
            data-test="calendar-panels-stub"
            className="fixed top-4 right-4 bottom-4 z-50 w-135 max-w-full rounded-2xl bg-card p-6 shadow-float"
        >
            <h2
                ref={heading}
                id="calendar-panels-stub-title"
                tabIndex={-1}
                className="text-lg font-semibold outline-none"
            >
                Panel {top.type}
            </h2>
            <Button type="button" variant="outline" onClick={onClose}>
                Tutup
            </Button>
        </div>
    );
}
