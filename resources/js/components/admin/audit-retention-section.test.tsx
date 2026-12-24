import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { AuditRetentionSection } from '@/components/admin/audit-retention-section';
import type { AuditRetentionRow } from '@/components/admin/audit-retention-section';

const patch = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { patch } }));

// Harapan dari domains/11-admin-settings/ui.md §2.A, §4.A (seksi "Masa simpan catatan aktivitas": baris menurut urutan prop; fixture 16
// baris, baris ke-17 "Pengiriman WhatsApp" dibuktikan test lain; empat kelompok terkunci = "Selamanya" + badge "Terkunci" tanpa
// Select, dua belas lainnya Select dengan enam pilihan; memperpanjang langsung terkirim, memperpendek (termasuk dari Selamanya)
// membuka dialog dan baru terkirim dengan `confirm_shorten`), kontrak PK-16a (PATCH admin/settings/audit-retention; `estimates`
// objek per tahun) dan D-605 (teks akhir).
const LABELS: Record<string, string> = {
    'medical-records': 'Rekam medis',
    'medical-files': 'Berkas rekam medis',
    'medical-edit-rights': 'Hak ubah rekam medis',
    'system-settings': 'Pengaturan sistem',
    auth: 'Akun & login',
    access: 'Hak akses',
    schedules: 'Jadwal',
    'doctor-settings': 'Pengaturan dokter',
    appointments: 'Pendaftaran',
    patients: 'Pasien',
    branches: 'Cabang',
    'tooth-conditions': 'Jenis kondisi gigi',
    treatments: 'Bank tindakan',
    consents: 'Persetujuan data',
    whatsapp: 'WhatsApp',
    reports: 'Laporan',
};

const LOCKED = [
    'medical-records',
    'medical-files',
    'medical-edit-rights',
    'system-settings',
];

function buildRows(
    overrides: Record<string, Partial<AuditRetentionRow>> = {},
): AuditRetentionRow[] {
    return Object.keys(LABELS).map((logName) => {
        const locked = LOCKED.includes(logName);
        const base = locked
            ? {
                  log_name: logName,
                  label: LABELS[logName],
                  locked: true,
                  retention: 'forever',
              }
            : {
                  log_name: logName,
                  label: LABELS[logName],
                  locked: false,
                  retention: 5,
                  estimates: { '1': 120, '2': 40, '3': 0 },
              };

        return { ...base, ...overrides[logName] } as AuditRetentionRow;
    });
}

beforeEach(() => {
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
    patch.mockReset();
    vi.unstubAllGlobals();
});

type Callbacks = {
    onStart: () => void;
    onSuccess: () => void;
    onError: (errors: Record<string, string>) => void;
    onFinish: () => void;
};

/** Callback Inertia yang diberikan komponen pada permintaan PATCH ke-`call` (menirukan server menjawab). */
function callbacks(call: number): Callbacks {
    return patch.mock.calls[call][2];
}

function row(logName: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(
        `[data-test="audit-retention-row-${logName}"]`,
    );
    if (element === null) {
        throw new Error(`baris ${logName} tidak ada`);
    }

    return element;
}

function trigger(logName: string): HTMLElement {
    return screen.getByRole('combobox', {
        name: `Masa simpan ${LABELS[logName]}`,
    });
}

function choose(logName: string, option: string) {
    fireEvent.keyDown(trigger(logName), { key: 'Enter' });
    fireEvent.keyDown(screen.getByRole('option', { name: option }), {
        key: 'Enter',
    });
}

describe('AuditRetentionSection: tampilan (D-605, ui.md §2.A, §4.A)', () => {
    it('D-605: judul dan deskripsi seksi memakai teks akhir; id seksi audit-retention', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        const section = document.querySelector(
            '[data-test="settings-section-audit-retention"]',
        );
        expect(section?.querySelector('h2')?.textContent).toBe(
            'Masa simpan catatan aktivitas',
        );
        expect(
            section?.querySelector('[data-test="settings-section-label"]')
                ?.textContent,
        ).toContain(
            'Catatan aktivitas yang lebih lama dari masa simpannya dihapus setiap hari pukul 03.00. Empat kelompok disimpan selamanya dan tidak dapat diubah.',
        );
    });

    it('ui.md §2.A, §4.A: 15 baris dalam urutan prop, daftar <ul>/<li>', () => {
        const { container } = render(
            <AuditRetentionSection rows={buildRows()} />,
        );

        const items = [
            ...container.querySelectorAll<HTMLElement>(
                'ul > li[data-test^="audit-retention-row-"]',
            ),
        ];
        expect(items.map((item) => item.dataset.test)).toEqual(
            Object.keys(LABELS).map(
                (logName) => `audit-retention-row-${logName}`,
            ),
        );
        expect(
            items.map((item) => item.querySelector('span')?.textContent),
        ).toEqual(Object.values(LABELS));
    });

    it.each(LOCKED)(
        'D-605: kelompok terkunci %s = "Selamanya" + badge netral "Terkunci", tanpa Select',
        (logName) => {
            render(<AuditRetentionSection rows={buildRows()} />);

            const item = row(logName);
            expect(item.textContent).toContain('Selamanya');
            const badge = within(item).getByText('Terkunci');
            expect(badge.getAttribute('data-tone')).toBe('neutral');
            expect(within(item).queryByRole('combobox')).toBeNull();
        },
    );

    it('D-605: dua belas kelompok lain memakai Select berlabel "Masa simpan {kelompok}", empat terkunci tanpa Select', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        expect(screen.getAllByRole('combobox')).toHaveLength(12);
        expect(screen.getAllByText('Terkunci')).toHaveLength(4);
        expect(trigger('whatsapp')).not.toBeNull();
    });

    it('D-605: Select menampilkan nilai sekarang ("5 tahun") dan "Selamanya" untuk nilai forever', () => {
        render(
            <AuditRetentionSection
                rows={buildRows({
                    auth: { retention: 5 },
                    access: {
                        retention: 'forever',
                        estimates: { '1': 1, '2': 1, '3': 1, '5': 1, '10': 1 },
                    },
                })}
            />,
        );

        expect(trigger('auth').textContent).toContain('5 tahun');
        expect(trigger('access').textContent).toContain('Selamanya');
    });

    it('D-605: tepat enam pilihan dalam urutan tetap', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        fireEvent.keyDown(trigger('auth'), { key: 'Enter' });

        expect(
            screen.getAllByRole('option').map((option) => option.textContent),
        ).toEqual([
            '1 tahun',
            '2 tahun',
            '3 tahun',
            '5 tahun',
            '10 tahun',
            'Selamanya',
        ]);
    });

    it('design/04-components/01-buttons-forms.md §11: Select memakai CONTROL_SIZE dan item min-h-11 md:min-h-10', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        expect(trigger('auth').className).toContain('h-11');
        expect(trigger('auth').className).toContain('md:h-10');
        fireEvent.keyDown(trigger('auth'), { key: 'Enter' });
        const option = screen.getAllByRole('option')[0];
        expect(option.className).toContain('min-h-11');
        expect(option.className).toContain('md:min-h-10');
    });

    it('DESIGN.md butir 6: angka pilihan masa simpan sejajar (tabular-nums) di pemicu dan item', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        expect(trigger('auth').className).toContain('tabular-nums');
        fireEvent.keyDown(trigger('auth'), { key: 'Enter' });
        for (const option of screen.getAllByRole('option')) {
            expect(option.className).toContain('tabular-nums');
        }
    });

    it('D-605: tanpa tombol utama di seksi (tiap pengaturan terkirim saat dipilih)', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        const panel = document.querySelector(
            '[data-test="settings-section-audit-retention"] [data-test="settings-section-panel"]',
        ) as HTMLElement;
        expect(
            within(panel).queryAllByRole('button').length,
            'hanya pemicu Select (combobox), tanpa tombol Simpan',
        ).toBe(0);
        expect(panel.querySelector('button[type="submit"]')).toBeNull();
    });

    it('D-605: baris "Pengiriman WhatsApp" tidak ada (milik PK-44.13)', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        expect(screen.queryByText('Pengiriman WhatsApp')).toBeNull();
    });
});

describe('AuditRetentionSection: memperpanjang langsung terkirim (D-605)', () => {
    it('D-605: 5 → 10 tahun: PATCH tanpa dialog dan tanpa confirm_shorten, preserveScroll', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '10 tahun');

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(patch).toHaveBeenCalledTimes(1);
        expect(patch.mock.calls[0][0]).toBe('/admin/settings/audit-retention');
        expect(patch.mock.calls[0][1]).toEqual({
            log_name: 'auth',
            retention: 10,
        });
        expect(patch.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('D-605: 5 tahun → Selamanya dikirim sebagai "forever" tanpa dialog', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', 'Selamanya');

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(patch.mock.calls[0][1]).toEqual({
            log_name: 'auth',
            retention: 'forever',
        });
    });

    it('D-605: memilih nilai yang sama tidak mengirim apa pun', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '5 tahun');

        expect(patch).not.toHaveBeenCalled();
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('D-605: selama permintaan berjalan semua Select nonaktif; selesai → aktif lagi', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '10 tahun');
        act(() => {
            callbacks(0).onStart();
        });

        for (const select of screen.getAllByRole('combobox')) {
            expect((select as HTMLButtonElement).disabled).toBe(true);
        }

        act(() => {
            callbacks(0).onFinish();
        });

        for (const select of screen.getAllByRole('combobox')) {
            expect((select as HTMLButtonElement).disabled).toBe(false);
        }
    });

    it('design/04-components/01-buttons-forms.md §5: galat server di bawah baris dengan aria-invalid dan aria-describedby; hilang saat permintaan berikutnya mulai', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '10 tahun');
        act(() => {
            callbacks(0).onError({
                retention:
                    'Pilih masa simpan: 1, 2, 3, 5, 10 tahun atau Selamanya.',
            });
        });

        const error = document.querySelector('#audit-retention-auth-error');
        expect(error?.textContent).toContain(
            'Pilih masa simpan: 1, 2, 3, 5, 10 tahun atau Selamanya.',
        );
        expect(row('auth').contains(error)).toBe(true);
        expect(trigger('auth').getAttribute('aria-invalid')).toBe('true');
        expect(trigger('auth').getAttribute('aria-describedby')).toBe(
            'audit-retention-auth-error',
        );
        expect(
            document.querySelector('#audit-retention-access-error'),
        ).toBeNull();

        choose('auth', 'Selamanya');
        act(() => {
            callbacks(1).onStart();
        });

        expect(
            document.querySelector('#audit-retention-auth-error'),
        ).toBeNull();
        expect(trigger('auth').getAttribute('aria-invalid')).toBeNull();
    });
});

describe('AuditRetentionSection: memperpendek membuka dialog (D-605)', () => {
    it('D-605: 5 → 3 tahun: dialog terbuka dengan judul, perkiraan 0 dari estimates["3"], dan belum ada permintaan', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '3 tahun');

        expect(patch).not.toHaveBeenCalled();
        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            screen.getByText('Perpendek masa simpan Akun & login?'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="audit-retention-dialog-body"]')
                ?.textContent,
        ).toContain('Tidak ada catatan yang saat ini lebih lama dari 3 tahun.');
    });

    it('D-605: 5 → 1 tahun: perkiraan memakai estimates["1"] berformat id-ID', () => {
        render(
            <AuditRetentionSection
                rows={buildRows({
                    auth: { estimates: { '1': 12345, '2': 40, '3': 0 } },
                })}
            />,
        );

        choose('auth', '1 tahun');

        expect(
            document.querySelector('[data-test="audit-retention-dialog-body"]')
                ?.textContent,
        ).toContain('Sekitar 12.345 catatan yang lebih lama dari 1 tahun');
    });

    it('D-605: dari Selamanya ke 10 tahun juga memperpendek: dialog terbuka, belum terkirim', () => {
        render(
            <AuditRetentionSection
                rows={buildRows({
                    access: {
                        retention: 'forever',
                        estimates: { '1': 9, '2': 8, '3': 7, '5': 6, '10': 5 },
                    },
                })}
            />,
        );

        choose('access', '10 tahun');

        expect(patch).not.toHaveBeenCalled();
        expect(
            document.querySelector('[data-test="audit-retention-dialog-body"]')
                ?.textContent,
        ).toContain('Sekitar 5 catatan yang lebih lama dari 10 tahun');
    });

    it('D-605: Kembali menutup dialog, Select tetap di nilai lama, fokus kembali ke Select, tidak ada permintaan', async () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '3 tahun');
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(patch).not.toHaveBeenCalled();
        expect(trigger('auth').textContent).toContain('5 tahun');
        // Radix mengembalikan fokus lewat setTimeout setelah isi dialog dilepas.
        await waitFor(() =>
            expect(document.activeElement).toBe(trigger('auth')),
        );
    });

    it('D-605: Esc menutup dialog dengan hasil yang sama seperti Kembali', async () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '3 tahun');
        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(patch).not.toHaveBeenCalled();
        expect(trigger('auth').textContent).toContain('5 tahun');
        await waitFor(() =>
            expect(document.activeElement).toBe(trigger('auth')),
        );
    });

    it('D-605: konfirmasi mengirim PATCH dengan confirm_shorten: true dan preserveScroll', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '3 tahun');
        fireEvent.click(
            screen.getByRole('button', { name: 'Perpendek masa simpan' }),
        );

        expect(patch).toHaveBeenCalledTimes(1);
        expect(patch.mock.calls[0][0]).toBe('/admin/settings/audit-retention');
        expect(patch.mock.calls[0][1]).toEqual({
            log_name: 'auth',
            retention: 3,
            confirm_shorten: true,
        });
        expect(patch.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('D-605: berhasil → dialog menutup; toast datang dari server (tidak ada toast klien)', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '3 tahun');
        fireEvent.click(
            screen.getByRole('button', { name: 'Perpendek masa simpan' }),
        );
        act(() => {
            callbacks(0).onStart();
            callbacks(0).onSuccess();
            callbacks(0).onFinish();
        });

        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('D-605: saat dialog memproses, Select nonaktif dan tombol konfirmasi nonaktif dengan spinner', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '3 tahun');
        fireEvent.click(
            screen.getByRole('button', { name: 'Perpendek masa simpan' }),
        );
        act(() => {
            callbacks(0).onStart();
        });

        // Spinner (role status, "Loading") ikut masuk nama aksesibel tombol, jadi dicari lewat data-test.
        const confirm = document.querySelector(
            '[data-test="audit-retention-dialog-confirm"]',
        ) as HTMLButtonElement;
        expect(confirm.disabled).toBe(true);
        expect(confirm.querySelector('[role="status"]')).not.toBeNull();
        // Dialog modal menyembunyikan isi halaman dari pohon aksesibilitas, jadi Select dicari lewat data-test.
        expect(
            (
                document.querySelector(
                    '[data-test="audit-retention-select-auth"]',
                ) as HTMLButtonElement
            ).disabled,
            'Select ikut nonaktif',
        ).toBe(true);
    });

    it('D-605: galat server saat konfirmasi tampil sebagai alert danger di dalam dialog, dialog tetap terbuka', () => {
        render(<AuditRetentionSection rows={buildRows()} />);

        choose('auth', '3 tahun');
        fireEvent.click(
            screen.getByRole('button', { name: 'Perpendek masa simpan' }),
        );
        act(() => {
            callbacks(0).onError({
                confirm_shorten: 'Konfirmasi dulu: contoh galat.',
            });
        });

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            document.querySelector('[data-test="audit-retention-dialog-error"]')
                ?.textContent,
        ).toContain('Konfirmasi dulu: contoh galat.');
    });

    it('keputusan mandor: kunci estimates untuk pilihan yang lebih pendek tidak ada → Error keras saat render (tidak menebak 0, tidak teks umum)', () => {
        const consoleError = vi
            .spyOn(console, 'error')
            .mockImplementation(() => {});

        expect(() =>
            render(
                <AuditRetentionSection
                    rows={buildRows({ auth: { estimates: { '1': 10 } } })}
                />,
            ),
        ).toThrow(/estimates.*auth.*2/s);
        consoleError.mockRestore();
    });

    it('keputusan mandor: estimates kosong pada nilai 1 tahun (tidak ada pilihan lebih pendek) sah', () => {
        render(
            <AuditRetentionSection
                rows={buildRows({
                    auth: { retention: 1, estimates: {} },
                })}
            />,
        );

        expect(trigger('auth').textContent).toContain('1 tahun');
    });
});
