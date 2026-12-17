import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { QueueDelayBar } from '@/components/queue/queue-delay-bar';
import type { QueueSessionDelay } from '@/components/queue/queue-options';

// Harapan dari domains/05-queue/ui.md §2 dan §4 (baris tanda di bawah header: badge "Jadwal mundur sekitar N menit", alasan, pelaku dan jam
// pemasangan, tombol "Ubah" dan "Hapus"), D-715 (05-queue/spec.md §7: letak, isi, dan ukuran baris tanda), design/04-components/02-cards-alerts-badges.md
// (§Card kartu angka `border-0 bg-muted`, §8 Badge tone warning), design/04-components/01-buttons-forms.md (§Tombol: h-11 md:h-8 di baris, aksi merusak
// = outline bertuliskan merah), design/05-ux-writing.md §15.1 (jam `HH.mm` + zona cabang) dan design/06-accessibility.md (tanpa live region untuk polling).
// 02.40Z = 09.40 WIB.
const DELAY: QueueSessionDelay = {
    minutes: 40,
    reason: 'doctor_late',
    reason_label: 'Dokter terlambat datang',
    note: null,
    set_by_name: 'Rina Petugas',
    set_at: '2036-11-10T02:40:00.000000Z',
};

const onEdit = vi.fn();
const onRemove = vi.fn();

afterEach(() => {
    cleanup();
    onEdit.mockReset();
    onRemove.mockReset();
});

function renderBar(
    delay: QueueSessionDelay = DELAY,
    canManage = true,
): ReturnType<typeof render> {
    return render(
        <QueueDelayBar
            delay={delay}
            timeZone="Asia/Jakarta"
            canManage={canManage}
            onEdit={onEdit}
            onRemove={onRemove}
        />,
    );
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (!element) {
        throw new Error(`[data-test="${id}"] tidak ditemukan`);
    }

    return element;
}

describe('QueueDelayBar — isi (domains/05-queue/ui.md §2 dan §4, D-715)', () => {
    it('kartu tanpa border berlatar --muted; badge warning dengan menit; alasan; pelaku dan jam dengan zona cabang', () => {
        renderBar();

        const bar = byTest('queue-delay-bar');

        expect(bar.getAttribute('data-slot')).toBe('card');
        expect(bar.className).toContain('border-0');
        expect(bar.className).toContain('bg-muted');

        const badge = byTest('queue-delay-badge');

        expect(badge.getAttribute('data-slot')).toBe('badge');
        expect(badge.getAttribute('data-tone')).toBe('warning');
        expect(badge.textContent).toBe('Jadwal mundur sekitar 40 menit');
        // Ikon di dalam badge hiasan: teks sudah memuat artinya.
        expect(badge.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
            'true',
        );

        expect(byTest('queue-delay-reason').textContent).toBe(
            'Dokter terlambat datang',
        );
        expect(byTest('queue-delay-set-by').textContent).toBe(
            'Dipasang Rina Petugas, 09.40 WIB',
        );
    });

    it('alasan "Pasien sebelumnya lama" memakai labelnya; catatan tidak tampil', () => {
        renderBar({
            ...DELAY,
            reason: 'previous_patient_long',
            reason_label: 'Pasien sebelumnya lama',
        });

        expect(byTest('queue-delay-reason').textContent).toBe(
            'Pasien sebelumnya lama',
        );
    });

    it('alasan Lainnya menampilkan "Lainnya: catatan" dan catatan 255 karakter dibungkus, tanpa gulir mendatar', () => {
        const note = `${'Genset mati. '.repeat(19)}Selesai.`.slice(0, 255);

        expect(note).toHaveLength(255);

        renderBar({
            ...DELAY,
            reason: 'other',
            reason_label: 'Lainnya',
            note,
        });

        const reason = byTest('queue-delay-reason');

        expect(reason.textContent).toBe(`Lainnya: ${note}`);
        expect(reason.className).toContain('break-words');
        expect(reason.className).toContain('text-sm');
    });

    it('teks pelaku 14px --muted-foreground tabular-nums; alasan 14px warna teks utama', () => {
        renderBar();

        const setBy = byTest('queue-delay-set-by');

        expect(setBy.className).toContain('text-sm');
        expect(setBy.className).toContain('text-muted-foreground');
        expect(setBy.className).toContain('tabular-nums');
        expect(byTest('queue-delay-reason').className).not.toContain(
            'text-muted-foreground',
        );
    });

    it('tanpa live region: polling tidak diumumkan ke pembaca layar', () => {
        renderBar();

        const bar = byTest('queue-delay-bar');

        expect(bar.querySelector('[aria-live]')).toBeNull();
        expect(bar.querySelector('[role="status"], [role="alert"]')).toBeNull();
    });
});

describe('QueueDelayBar — Ubah dan Hapus (D-715)', () => {
    it('"Ubah" dan "Hapus" tombol outline kecil h-11 md:h-8; "Hapus" bertuliskan merah, bukan varian destructive', () => {
        renderBar();

        const edit = byTest('queue-delay-edit');
        const remove = byTest('queue-delay-remove');

        expect(edit.textContent).toBe('Ubah');
        expect(remove.textContent).toBe('Hapus');

        for (const button of [edit, remove]) {
            expect(button.getAttribute('data-variant')).toBe('outline');
            expect(button.className).toContain('h-11');
            expect(button.className).toContain('md:h-8');
        }

        expect(remove.className).toContain('text-danger-foreground');
        expect(remove.getAttribute('data-variant')).not.toBe('destructive');
        expect(edit.className).not.toContain('text-danger-foreground');
    });

    it('menekan tombol memanggil onEdit atau onRemove', () => {
        renderBar();

        fireEvent.click(screen.getByRole('button', { name: 'Ubah' }));
        expect(onEdit).toHaveBeenCalledTimes(1);

        fireEvent.click(screen.getByRole('button', { name: 'Hapus' }));
        expect(onRemove).toHaveBeenCalledTimes(1);
    });

    it('tanpa hak mengelola: baris tanda tetap tampil, tombol "Ubah" dan "Hapus" tidak ada', () => {
        renderBar(DELAY, false);

        expect(byTest('queue-delay-badge').textContent).toBe(
            'Jadwal mundur sekitar 40 menit',
        );
        expect(
            document.querySelector('[data-test="queue-delay-edit"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="queue-delay-remove"]'),
        ).toBeNull();
        expect(screen.queryAllByRole('button')).toHaveLength(0);
    });
});

describe('QueueDelayBar — "Ubah" butuh formulir dari halaman (D-715)', () => {
    it('tanpa pengait ubah (halaman tidak punya delayForm): "Hapus" tetap ada, "Ubah" tidak', () => {
        render(
            <QueueDelayBar
                delay={DELAY}
                timeZone="Asia/Jakarta"
                canManage
                onEdit={null}
                onRemove={onRemove}
            />,
        );

        expect(
            document.querySelector('[data-test="queue-delay-edit"]'),
        ).toBeNull();

        fireEvent.click(byTest('queue-delay-remove'));

        expect(onRemove).toHaveBeenCalledTimes(1);
    });
});
