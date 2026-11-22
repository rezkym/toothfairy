import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AuditLogTable } from '@/components/admin/audit-log-table';
import type { AuditLogEntry } from '@/components/admin/audit-log-options';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
}));

afterEach(cleanup);

// Harapan: design/06 §5 baris `admin/audit-log` (tabel: waktu, pengguna, aksi, objek; tanpa tombol utama), kontrak D-218 (`logs[]`:
// `causer` null = "Tanpa pengguna (tamu)", `subject` {type_label, id}), keputusan D-219 (a)/(b) (jawaban orchestrator): Waktu
// `d MMM yyyy, HH.mm` zona klinik (design/07 §3, D-73); Aksi = action_label + subline log_label; Objek "{type_label} #{id}" / "—";
// tombol ghost "Detail" ber-aria-label "Lihat detail {aksi}, {waktu}" sebagai pemicu keyboard, baris juga bisa diklik (pola
// approval-table); hanya tombol Detail (tanpa ubah/hapus); design/03 §6 (ponsel: field pindah ke baris 2, tidak hilang).
function entry(overrides: Partial<AuditLogEntry> = {}): AuditLogEntry {
    return {
        id: 41,
        created_at: '2026-11-14T02:00:00.000000Z',
        log_name: 'consents',
        log_label: 'Teks persetujuan',
        description: 'publish_consent_text',
        action_label: 'Aktifkan teks persetujuan',
        causer: { id: 3, name: 'Rina Superadmin' },
        subject: { type_label: 'Teks persetujuan', id: 7 },
        detail: {
            restricted: false,
            info: [],
            before: null,
            after: null,
            changed_fields: null,
        },
        ...overrides,
    };
}

function cell(id: number, name: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(
        `[data-test="audit-log-${id}-${name}"]`,
    );

    if (element === null) {
        throw new Error(`sel ${name} tidak ditemukan`);
    }

    return element;
}

describe('AuditLogTable (D-219 a, b)', () => {
    it('kepala kolom Waktu, Pengguna, Aksi, Objek, dan kolom tombol hanya untuk pembaca layar', () => {
        render(<AuditLogTable logs={[entry()]} onOpen={vi.fn()} />);

        const heads = within(screen.getByRole('table'))
            .getAllByRole('columnheader')
            .map((head) => [
                head.textContent,
                head.querySelector('.sr-only') !== null,
            ]);

        expect(heads).toEqual([
            ['Waktu', false],
            ['Pengguna', false],
            ['Aksi', false],
            ['Objek', false],
            ['Detail', true],
        ]);
    });

    it('baris: waktu zona klinik, pelaku, aksi + jenis log, objek "{tipe} #{id}"', () => {
        render(<AuditLogTable logs={[entry()]} onOpen={vi.fn()} />);

        expect(cell(41, 'time').textContent).toBe('14 Nov 2026, 09.00');
        expect(cell(41, 'causer').textContent).toBe('Rina Superadmin');
        expect(cell(41, 'action').textContent).toContain(
            'Aktifkan teks persetujuan',
        );
        expect(cell(41, 'action').textContent).toContain('Teks persetujuan');
        expect(cell(41, 'subject').textContent).toBe('Teks persetujuan #7');
    });

    it('tanpa pelaku = "Tanpa pengguna (tamu)"; tanpa objek = "—"', () => {
        render(
            <AuditLogTable
                logs={[entry({ id: 9, causer: null, subject: null })]}
                onOpen={vi.fn()}
            />,
        );

        expect(cell(9, 'causer').textContent).toBe('Tanpa pengguna (tamu)');
        expect(cell(9, 'subject').textContent).toBe('—');
    });

    it('tombol "Detail" aksesibel membuka detail baris itu; klik tombol tidak memicu dua kali; klik baris juga membuka', () => {
        const onOpen = vi.fn();

        render(
            <AuditLogTable
                logs={[entry(), entry({ id: 42, action_label: 'Masuk' })]}
                onOpen={onOpen}
            />,
        );

        const button = screen.getByRole('button', {
            name: 'Lihat detail Aktifkan teks persetujuan, 14 Nov 2026, 09.00',
        });

        expect(button.textContent).toBe('Detail');
        expect(button.getAttribute('data-test')).toBe('audit-log-41-detail');

        fireEvent.click(button);
        expect(onOpen).toHaveBeenCalledTimes(1);
        expect(onOpen.mock.calls[0][0].id).toBe(41);

        fireEvent.click(cell(42, 'action'));
        expect(onOpen).toHaveBeenCalledTimes(2);
        expect(onOpen.mock.calls[1][0].id).toBe(42);
    });

    it('hanya tombol Detail: tanpa tombol ubah, hapus, atau tombol lain', () => {
        render(
            <AuditLogTable
                logs={[entry(), entry({ id: 42 })]}
                onOpen={vi.fn()}
            />,
        );

        expect(
            screen.getAllByRole('button').map((button) => button.textContent),
        ).toEqual(['Detail', 'Detail']);
    });
});

describe('AuditLogTable memakai komponen tabel bersama (D-255)', () => {
    it('tabel dan kepala kolom berasal dari ui/table; baris bisa dibuka (interactive)', () => {
        render(<AuditLogTable logs={[entry()]} onOpen={vi.fn()} />);

        const table = screen.getByRole('table');

        expect(table.getAttribute('data-slot')).toBe('table');
        expect(
            table.querySelectorAll('th[data-slot="table-head"][scope="col"]')
                .length,
        ).toBe(5);
        expect(
            document
                .querySelector('[data-test="audit-log-41"]')
                ?.getAttribute('data-slot'),
        ).toBe('table-row');
    });
});
