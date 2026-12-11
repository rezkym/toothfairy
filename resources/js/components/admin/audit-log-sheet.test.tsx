import { cleanup, render } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { AuditLogSheet } from '@/components/admin/audit-log-sheet';
import type { AuditLogEntry } from '@/components/admin/audit-log-options';

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const LOG: AuditLogEntry = {
    id: 1,
    created_at: '2026-11-14T02:00:00.000000Z',
    log_name: 'tooth-conditions',
    log_label: 'Kondisi gigi',
    description: 'update_tooth_condition',
    action_label: 'Ubah kondisi gigi',
    causer: { id: 9, name: 'Rina Superadmin' },
    subject: { type_label: 'Kondisi gigi', id: 5 },
    detail: {
        restricted: false,
        info: { code: 'C01' },
        before: { label: 'Karies' },
        after: { label: 'Karies dalam' },
        changed_fields: null,
    },
};

function renderSheet(log: AuditLogEntry | null = LOG) {
    return render(
        <AuditLogSheet
            log={log}
            propertyLabels={{ code: 'Kode', label: 'Label' }}
            timezone="Asia/Jakarta"
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function text(selector: string): string | null | undefined {
    return document.querySelector(selector)?.textContent;
}

/** Nilai baris `dd` yang berpasangan dengan label `dt` di sheet. */
function field(label: string): string | null | undefined {
    const term = [
        ...document.querySelectorAll('[data-test="audit-log-sheet"] dt'),
    ].find((item) => item.textContent === label);

    return term?.nextElementSibling?.textContent;
}

// Harapan dipindah dari Browser (D-402; semula AuditLogFlowTest "OPS-05, D-219 b" dan "NFR-15, D-218 K1/K6"): sheet detail
// audit log (design/04-components/05-overlays-feedback.md §2, D-219 b) read-only: judul = nama aksi, deskripsi = jenis log, baris Waktu (zona klinik + singkatan),
// Pengguna, Objek; log tamu "Tanpa pengguna (tamu)"; tanpa tombol selain Tutup dan tanpa isian. Isi Keterangan/Sebelum/Sesudah:
// `audit-log-detail.test.tsx`.
describe('AuditLogSheet (OPS-05, D-219 b)', () => {
    it('judul = action_label dan deskripsi = log_label', () => {
        renderSheet();

        expect(text('[data-slot="sheet-title"]')).toBe('Ubah kondisi gigi');
        expect(text('[data-slot="sheet-description"]')).toBe('Kondisi gigi');
    });

    it('baris Waktu memakai zona klinik dengan singkatan zona', () => {
        renderSheet();

        expect(field('Waktu')).toBe('14 Nov 2026, 09.00 WIB');
    });

    it('baris Pengguna = nama pelaku dan Objek = jenis objek + nomor', () => {
        renderSheet();

        expect(field('Pengguna')).toBe('Rina Superadmin');
        expect(field('Objek')).toBe('Kondisi gigi #5');
    });

    it('log tanpa pelaku = "Tanpa pengguna (tamu)", tanpa objek = "—"', () => {
        renderSheet({ ...LOG, causer: null, subject: null });

        expect(field('Pengguna')).toBe('Tanpa pengguna (tamu)');
        expect(field('Objek')).toBe('—');
    });

    it('hanya-baca: satu-satunya tombol adalah Tutup dan tidak ada isian', () => {
        renderSheet();

        expect(
            [
                ...document.querySelectorAll(
                    '[data-test="audit-log-sheet"] button',
                ),
            ].map((button) => button.textContent?.trim()),
        ).toEqual(['Tutup']);
        expect(
            document.querySelectorAll(
                '[data-test="audit-log-sheet"] input, [data-test="audit-log-sheet"] textarea',
            ),
        ).toHaveLength(0);
    });

    it('isi detail ikut dirender di dalam sheet', () => {
        renderSheet();

        expect(
            document.querySelector(
                '[data-test="audit-log-sheet"] [data-test="audit-log-detail"]',
            ),
        ).not.toBeNull();
    });

    it('tanpa log (null) sheet kosong tanpa judul', () => {
        renderSheet(null);

        expect(document.querySelector('[data-slot="sheet-title"]')).toBeNull();
    });
});
