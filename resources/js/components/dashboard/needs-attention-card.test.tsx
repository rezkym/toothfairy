import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { NeedsAttentionCard } from '@/components/dashboard/needs-attention-card';
import {
    NO_SHOW_REMAINING_NOTICE,
    needsAttention,
    needsAttentionAppointments,
    needsAttentionRow,
    remainingRow,
} from '@/test-support/dashboard/needs-attention-fixtures';
import { resetRecipientsHook } from '@/test-support/whatsapp/whatsapp-test-fixtures';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    router: { post },
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

afterEach(() => {
    resetRecipientsHook();
    cleanup();
    post.mockReset();
});

// Harapan: project_doc/domains/04-booking/ui.md §2.7 (kartu "Perlu ditangani": Alert warning, subjudul, baris jenis sesi tanpa nama pasien,
// tombol outline "Lihat sesi" penuh lebar di ponsel, kalimat sisa) dan project_doc/domains/04-booking/spec.md §4.13 butir 6 (PK-26, D-529).
const card = () =>
    document.querySelector('[data-test="dashboard-needs-attention"]');

describe('NeedsAttentionCard (PK-26, D-529)', () => {
    it('PK-26, D-529: tanpa baris tidak merender apa pun (tanpa placeholder)', () => {
        const { container } = render(
            <NeedsAttentionCard needsAttention={needsAttention(0)} />,
        );

        expect(container.firstChild).toBeNull();
    });

    it('PK-26, D-529: Alert warning berjudul "Perlu ditangani" dengan subjudul dan daftar ul/li', () => {
        render(<NeedsAttentionCard needsAttention={needsAttention(2)} />);

        const alert = card();

        expect(alert?.getAttribute('data-slot')).toBe('alert');
        expect(alert?.getAttribute('data-variant')).toBe('warning');
        expect(alert?.getAttribute('role')).toBe('status');
        expect(
            within(alert as HTMLElement).getByText('Perlu ditangani'),
        ).toBeTruthy();
        expect(
            within(alert as HTMLElement).getByText(
                'Sesi berpasien terdampak perubahan jadwal',
            ),
        ).toBeTruthy();
        expect(alert?.querySelectorAll('ul > li')).toHaveLength(2);
    });

    it('PK-26, D-529: isi baris satu kalimat persis tanpa nama pasien', () => {
        render(<NeedsAttentionCard needsAttention={needsAttention(1)} />);

        expect(
            screen.getByText(
                'Rabu, 12 November 2036 · 09.00–10.00 WIB · drg. Sari · Padang · 2 pendaftaran · Jadwal rutin diubah',
            ),
        ).toBeTruthy();
    });

    it('PK-26, D-529: tombol outline "Lihat sesi" per baris menuju Sesi dengan saringan tanggal, dokter, dan cabang baris itu', () => {
        render(
            <NeedsAttentionCard
                needsAttention={{
                    sessions: {
                        rows: [
                            needsAttentionRow(1),
                            needsAttentionRow(2, {
                                date: '2036-11-13',
                                doctor_id: 9,
                                branch_id: 4,
                            }),
                        ],
                        total: 2,
                    },
                }}
            />,
        );

        const links = screen.getAllByRole('link', { name: 'Lihat sesi' });
        const first = new URL(
            links[0].getAttribute('href') as string,
            'http://x',
        );
        const second = new URL(
            links[1].getAttribute('href') as string,
            'http://x',
        );

        expect(first.pathname).toBe('/staff/sessions');
        expect(Object.fromEntries(first.searchParams)).toEqual({
            date: '2036-11-12',
            doctor_id: '7',
            branch_id: '3',
        });
        expect(Object.fromEntries(second.searchParams)).toEqual({
            date: '2036-11-13',
            doctor_id: '9',
            branch_id: '4',
        });
        expect(links[0].getAttribute('data-variant')).toBe('outline');
        expect(links[0].className).toContain('w-full');
        expect(links[0].className).toContain('md:w-auto');
    });

    it('PK-26, D-529: sisa baris ditulis satu kalimat bila total melebihi baris yang tampil', () => {
        render(<NeedsAttentionCard needsAttention={needsAttention(5, 8)} />);

        expect(
            screen.getByText(
                '3 lainnya tampil setelah baris di atas ditangani.',
            ),
        ).toBeTruthy();
    });

    it('PK-26, D-529: tanpa sisa tidak ada kalimat sisa', () => {
        render(<NeedsAttentionCard needsAttention={needsAttention(5, 5)} />);

        expect(card()?.textContent).not.toContain('lainnya tampil');
    });

    it('PK-26: Alert tidak memuat gaya mentah (token saja) dan tidak memuat tautan selain "Lihat sesi"', () => {
        render(<NeedsAttentionCard needsAttention={needsAttention(3)} />);

        expect(card()?.querySelectorAll('a')).toHaveLength(3);
        expect(card()?.innerHTML).not.toMatch(/#[0-9a-fA-F]{3,8}\b|style=/);
    });
});

// Harapan jenis 2 (pasien tersisa setelah sesi lewat): project_doc/domains/04-booking/ui.md §2.7 butir 1b (D-698, D-699), project_doc/domains/04-booking/spec.md §4.13 butir 6, 05-queue/spec.md §Sisa pasien
// (aksi hanya Tandai Tidak Hadir atau Pindah jadwal; D-536, D-539, D-561), design/04-components/02-cards-alerts-badges.md §Badge (status = teks + warna)
// dan design/05-ux-writing.md §4 (kata baku "Tandai Tidak Hadir"), §8.2 (dialog konfirmasi) (PK-38).
const REMAINING_SUBTITLE = 'Pasien yang tersisa setelah sesi lewat';
const SESSIONS_SUBTITLE = 'Sesi berpasien terdampak perubahan jadwal';

describe('NeedsAttentionCard jenis 2: pasien tersisa setelah sesi lewat (PK-38, D-698, D-699)', () => {
    it('PK-38, D-698: hanya jenis 2 (tanpa kunci sessions) tetap menampilkan satu Alert dengan subjudul jenisnya saja', () => {
        render(
            <NeedsAttentionCard
                needsAttention={needsAttentionAppointments(2)}
            />,
        );

        const alert = card() as HTMLElement;

        expect(alert.getAttribute('data-variant')).toBe('warning');
        expect(within(alert).getByText('Perlu ditangani')).toBeTruthy();
        expect(within(alert).getByText(REMAINING_SUBTITLE)).toBeTruthy();
        expect(within(alert).queryByText(SESSIONS_SUBTITLE)).toBeNull();
        expect(alert.querySelectorAll('ul > li')).toHaveLength(2);
    });

    it('PK-38, D-698: kedua jenis menjadi dua bagian di dalam Alert yang sama, masing-masing bersubjudul; satu Alert, tanpa kartu kedua', () => {
        render(
            <NeedsAttentionCard
                needsAttention={{
                    ...needsAttention(1),
                    ...needsAttentionAppointments(1),
                }}
            />,
        );

        expect(document.querySelectorAll('[data-slot="alert"]')).toHaveLength(
            1,
        );
        expect(card()?.querySelectorAll('section')).toHaveLength(2);
        expect(
            within(card() as HTMLElement).getByText(SESSIONS_SUBTITLE),
        ).toBeTruthy();
        expect(
            within(card() as HTMLElement).getByText(REMAINING_SUBTITLE),
        ).toBeTruthy();
    });

    it('PK-38, D-698: bagian tanpa baris tidak tampil dan kartu tidak ada bila kedua jenis kosong', () => {
        const { container, rerender } = render(
            <NeedsAttentionCard
                needsAttention={{
                    ...needsAttention(0),
                    ...needsAttentionAppointments(1),
                }}
            />,
        );

        expect(card()?.textContent).not.toContain(SESSIONS_SUBTITLE);
        expect(card()?.textContent).toContain(REMAINING_SUBTITLE);

        rerender(
            <NeedsAttentionCard
                needsAttention={{
                    ...needsAttention(0),
                    ...needsAttentionAppointments(0),
                }}
            />,
        );

        expect(container.firstChild).toBeNull();
    });

    it('PK-38: baris memuat nama pasien, "No. {n}", Badge status berteks dan satu baris tanggal · jam · dokter · cabang', () => {
        render(
            <NeedsAttentionCard
                needsAttention={{
                    appointments: {
                        rows: [
                            remainingRow(1, {
                                patient_name: 'Budi Santoso',
                                queue_number: 12,
                                status: 'waiting',
                                status_label: 'Menunggu',
                            }),
                        ],
                        total: 1,
                        no_show_notice: NO_SHOW_REMAINING_NOTICE,
                    },
                }}
            />,
        );

        const row = card()?.querySelector('ul > li') as HTMLElement;
        const name = within(row).getByText('Budi Santoso');
        const badge = within(row).getByText('Menunggu');

        expect(name.className).toContain('font-medium');
        expect(within(row).getByText('No. 12').className).toContain(
            'tabular-nums',
        );
        expect(
            badge.closest('[data-slot="badge"]')?.getAttribute('data-tone'),
        ).not.toBeNull();
        expect(
            within(row).getByText(
                'Rabu, 12 November 2036 · 09.00–10.00 WIB · drg. Sari · Padang',
            ),
        ).toBeTruthy();
    });

    it('PK-38: "Pindah jadwal" = tautan outline ke halaman ubah jadwal petugas hanya bila can_reschedule; "Tandai Tidak Hadir" selalu ada', () => {
        render(
            <NeedsAttentionCard
                needsAttention={{
                    appointments: {
                        rows: [
                            remainingRow(1, { can_reschedule: true }),
                            remainingRow(2, { can_reschedule: false }),
                        ],
                        total: 2,
                        no_show_notice: NO_SHOW_REMAINING_NOTICE,
                    },
                }}
            />,
        );

        const links = screen.getAllByRole('link', { name: 'Pindah jadwal' });
        const url = new URL(
            links[0].getAttribute('href') as string,
            'http://x',
        );

        expect(links).toHaveLength(1);
        expect(url.pathname).toBe('/staff/walk-in/create');
        expect(Object.fromEntries(url.searchParams)).toEqual({
            reschedule_appointment_id: '1',
        });
        expect(links[0].getAttribute('data-variant')).toBe('outline');
        expect(
            screen.getAllByRole('button', { name: 'Tandai Tidak Hadir' }),
        ).toHaveLength(2);
    });

    it('PK-38: "Tandai Tidak Hadir" = tombol outline bertuliskan merah (pola layar Antrean, queue-selected-actions.tsx:25), "Pindah jadwal" lebih dulu; penuh lebar di ponsel, berdampingan mulai md', () => {
        render(
            <NeedsAttentionCard
                needsAttention={needsAttentionAppointments(1)}
            />,
        );

        const move = screen.getByRole('link', { name: 'Pindah jadwal' });
        const noShow = screen.getByRole('button', {
            name: 'Tandai Tidak Hadir',
        });

        expect(noShow.getAttribute('data-variant')).toBe('outline');
        expect(noShow.className).toContain('text-danger-foreground');
        expect(
            move.compareDocumentPosition(noShow) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        for (const control of [move, noShow]) {
            expect(control.className).toContain('w-full');
            expect(control.className).toContain('md:w-auto');
        }
    });

    it('PK-38, D-699: "Tandai Tidak Hadir" membuka dialog dengan kalimat akibat dari server (kalimat lama "dapat dipulihkan nanti" tidak tampil), fokus awal "Kembali"', async () => {
        render(
            <NeedsAttentionCard
                needsAttention={{
                    appointments: {
                        rows: [
                            remainingRow(1, { patient_name: 'Siti Aminah' }),
                        ],
                        total: 1,
                        no_show_notice: NO_SHOW_REMAINING_NOTICE,
                    },
                }}
            />,
        );

        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        const dialog = await screen.findByRole('dialog', {
            name: 'Tandai Siti Aminah tidak hadir?',
        });

        expect(
            within(dialog).getByText(
                `Tempat pasien di kuota sesi langsung dibuka kembali. ${NO_SHOW_REMAINING_NOTICE}`,
            ),
        ).toBeTruthy();
        expect(dialog.textContent).not.toContain(
            'bisa dipulihkan ke antrean nanti',
        );
        expect(document.activeElement).toBe(
            within(dialog).getByRole('button', { name: 'Kembali' }),
        );
    });

    it('PK-38: konfirmasi mengirim POST no-show pendaftaran baris itu; tidak ada POST sebelum konfirmasi', async () => {
        render(
            <NeedsAttentionCard
                needsAttention={needsAttentionAppointments(2)}
            />,
        );

        fireEvent.click(
            screen.getAllByRole('button', { name: 'Tandai Tidak Hadir' })[1],
        );

        const dialog = await screen.findByRole('dialog');

        expect(post).not.toHaveBeenCalled();

        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/appointments/2/no-show');
    });

    it('PK-38: kalimat sisa jenis 2 bila total melebihi baris; tanpa sisa tidak ada kalimatnya', () => {
        const { rerender } = render(
            <NeedsAttentionCard
                needsAttention={needsAttentionAppointments(5, 8)}
            />,
        );

        expect(
            screen.getByText(
                '3 lainnya tampil setelah baris di atas ditangani.',
            ),
        ).toBeTruthy();

        rerender(
            <NeedsAttentionCard
                needsAttention={needsAttentionAppointments(5, 5)}
            />,
        );

        expect(card()?.textContent).not.toContain('lainnya tampil');
    });

    it('PK-38: jenis 2 tanpa gaya mentah dan tanpa tautan selain "Pindah jadwal"', () => {
        render(
            <NeedsAttentionCard
                needsAttention={needsAttentionAppointments(3)}
            />,
        );

        expect(card()?.querySelectorAll('a')).toHaveLength(3);
        expect(card()?.innerHTML).not.toMatch(/#[0-9a-fA-F]{3,8}\b|style=/);
    });
});
