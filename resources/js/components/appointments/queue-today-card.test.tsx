import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { MyAppointmentStatus } from '@/components/appointments/queue-today';
import {
    QueueTodayCard,
    QueueTodaySection,
} from '@/components/appointments/queue-today-card';
import type { PollingResult } from '@/hooks/use-polling';

// Harapan dari domains/05-queue/ui.md §3 (kartu "Antrean hari ini": latar `--brand-pink-soft`, "Nomor Anda" + "Sedang dilayani"
// 32px/700, nama pasien, status, indikator kesegaran), design/02-design-tokens.md §6.2 (32px/40px 700 `tabular-nums`, satu-satunya ukuran
// > 24px), design/04-components/02-cards-alerts-badges.md §9 dan design/04-components/05-overlays-feedback.md §8 (memuat pertama = balok skeleton, basi = alert + angka lama tetap), design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis
// (`aria-live="polite"` hanya nilai penting) dan D-158 butir 1/3/6/7. 04-security-privacy.md §Privasi (di layar): tanpa identitas pasien lain.
const APPOINTMENT = {
    id: 42,
    patient_name: 'Dodi Pemilik',
    branch_timezone: 'Asia/Jakarta',
    status: 'registered',
    status_label: 'Terdaftar',
};
const STATUS: MyAppointmentStatus = {
    session_id: 9,
    queue_version: 3,
    capacity: 10,
    remaining_capacity: 4,
    current_queue_number: 4,
    server_time: '2026-11-11T07:32:00.000000Z',
    status: 'waiting',
    status_label: 'Menunggu',
    queue_number: 7,
    delay_minutes: null,
};

function polling(
    overrides: Partial<PollingResult<MyAppointmentStatus>> = {},
): PollingResult<MyAppointmentStatus> {
    return {
        data: STATUS,
        isStale: false,
        // 07.32.05Z = 14.32.05 WIB.
        lastUpdatedAt: '2026-11-11T07:32:05.000Z',
        error: null,
        refresh: vi.fn(),
        ...overrides,
    };
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (!element) {
        throw new Error(`[data-test="${id}"] tidak ditemukan`);
    }

    return element;
}

afterEach(() => cleanup());

describe('QueueTodayCard — isi (domains/05-queue/ui.md §3)', () => {
    it('latar pink lembut tanpa border/bayangan; nama pasien, badge status dari polling, Nomor Anda + Sedang dilayani 32px/700 tabular-nums', () => {
        render(
            <QueueTodayCard appointment={APPOINTMENT} polling={polling()} />,
        );

        const card = byTest('queue-today-card-42');

        expect(card.className).toContain('bg-brand-pink-soft');
        expect(card.getAttribute('data-slot')).toBe('card');
        expect(card.className).toContain('border-0');
        expect(card.className).toContain('shadow-none');
        expect(card.textContent).toContain('Dodi Pemilik');
        // Status terbaru dari polling menggantikan status props (QUEUE-09).
        expect(card.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Menunggu',
        );
        expect(screen.getByText('Nomor Anda')).toBeTruthy();
        expect(screen.getByText('Sedang dilayani')).toBeTruthy();

        for (const [id, value] of [
            ['queue-today-number-42', '7'],
            ['queue-today-serving-42', '4'],
        ]) {
            const element = byTest(id);

            expect(element.textContent).toBe(value);
            expect(element.className).toContain('text-[length:--spacing(8)]');
            expect(element.className).toContain('leading-10');
            expect(element.className).toContain('font-bold');
            expect(element.className).toContain('tabular-nums');
        }
    });

    it('design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: hanya "Sedang dilayani" yang live region polite; indikator kesegaran segar di kaki kartu', () => {
        render(
            <QueueTodayCard appointment={APPOINTMENT} polling={polling()} />,
        );

        const card = byTest('queue-today-card-42');
        const live = card.querySelectorAll('[aria-live]');

        expect(live).toHaveLength(1);
        expect(live[0].getAttribute('aria-live')).toBe('polite');
        expect(live[0].getAttribute('data-test')).toBe(
            'queue-today-serving-42',
        );
        expect(
            card
                .querySelector('[data-test="freshness-indicator"]')
                ?.getAttribute('data-state'),
        ).toBe('fresh');
        expect(card.textContent).toContain('Diperbarui 14.32.05');
    });

    it('nilai null = "—" (belum ada yang dilayani / belum bernomor)', () => {
        render(
            <QueueTodayCard
                appointment={APPOINTMENT}
                polling={polling({
                    data: {
                        ...STATUS,
                        current_queue_number: null,
                        queue_number: null,
                    },
                })}
            />,
        );

        expect(byTest('queue-today-number-42').textContent).toBe('—');
        expect(byTest('queue-today-serving-42').textContent).toBe('—');
    });

    it('design/04-components/05-overlays-feedback.md §8: memuat pertama — angka berupa balok skeleton, badge dari props, indikator memuat; Nomor Anda dari props bila ada', () => {
        render(
            <QueueTodayCard
                appointment={{ ...APPOINTMENT, queue_number: 7 }}
                polling={polling({ data: null, lastUpdatedAt: null })}
            />,
        );

        const card = byTest('queue-today-card-42');

        expect(card.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Terdaftar',
        );
        expect(byTest('queue-today-number-42').textContent).toBe('7');
        expect(
            byTest('queue-today-serving-42').querySelector(
                '[data-slot="skeleton"]',
            ),
        ).not.toBeNull();
        expect(
            card
                .querySelector('[data-test="freshness-indicator"]')
                ?.getAttribute('data-state'),
        ).toBe('loading');
    });

    it('LIVE-06: basi — angka lama tetap tampil + alert basi "Muat ulang" di kaki kartu', () => {
        const result = polling({ isStale: true });

        render(<QueueTodayCard appointment={APPOINTMENT} polling={result} />);

        expect(byTest('queue-today-serving-42').textContent).toBe('4');
        expect(screen.getByRole('status').textContent).toContain(
            'Data belum diperbarui sejak 14.32.',
        );
        screen.getByRole('button', { name: 'Muat ulang' }).click();
        expect(result.refresh).toHaveBeenCalledTimes(1);
    });
});

describe('QueueTodayCard — jadwal mundur (domains/05-queue/ui.md §3 dan §4, D-524, D-703, D-716)', () => {
    it('delay_minutes dari polling → kalimat baku di bawah Nomor Anda/Sedang dilayani dan di atas indikator kesegaran, 14px warna teks utama, bukan live region', () => {
        render(
            <QueueTodayCard
                appointment={APPOINTMENT}
                polling={polling({ data: { ...STATUS, delay_minutes: 40 } })}
            />,
        );

        const card = byTest('queue-today-card-42');
        const sentence = byTest('queue-today-delay-42');

        expect(sentence.textContent).toBe(
            'Pelayanan diperkirakan mundur sekitar 40 menit. Terima kasih atas kesabaran Anda.',
        );
        expect(sentence.tagName).toBe('P');
        expect(sentence.className).toContain('text-sm');
        expect(sentence.className).not.toContain('text-muted-foreground');
        expect(sentence.hasAttribute('aria-live')).toBe(false);
        expect(card.querySelectorAll('[aria-live]')).toHaveLength(1);

        const list = card.querySelector('dl') as HTMLElement;
        const freshness = byTest('freshness-indicator');

        expect(
            list.compareDocumentPosition(sentence) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            sentence.compareDocumentPosition(freshness) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('tanpa jadwal mundur (null) tidak ada kalimat dan tidak ada tempat kosong', () => {
        render(
            <QueueTodayCard appointment={APPOINTMENT} polling={polling()} />,
        );

        expect(
            document.querySelector('[data-test="queue-today-delay-42"]'),
        ).toBeNull();
        expect(byTest('queue-today-card-42').textContent).not.toContain(
            'mundur',
        );
    });

    it('sebelum respons pertama polling tidak ada kalimat (nilai hanya dari polling)', () => {
        render(
            <QueueTodayCard
                appointment={APPOINTMENT}
                polling={polling({ data: null, lastUpdatedAt: null })}
            />,
        );

        expect(
            document.querySelector('[data-test="queue-today-delay-42"]'),
        ).toBeNull();
    });

    it('tanda dihapus pada polling berikutnya → kalimat hilang', () => {
        const view = render(
            <QueueTodayCard
                appointment={APPOINTMENT}
                polling={polling({ data: { ...STATUS, delay_minutes: 15 } })}
            />,
        );

        expect(byTest('queue-today-delay-42').textContent).toContain(
            'sekitar 15 menit',
        );

        view.rerender(
            <QueueTodayCard appointment={APPOINTMENT} polling={polling()} />,
        );

        expect(
            document.querySelector('[data-test="queue-today-delay-42"]'),
        ).toBeNull();
    });
});

describe('QueueTodaySection (domains/05-queue/ui.md §3)', () => {
    it('seksi berjudul h2 "Antrean hari ini" berisi kartu', () => {
        render(
            <QueueTodaySection>
                <QueueTodayCard appointment={APPOINTMENT} polling={polling()} />
            </QueueTodaySection>,
        );

        const section = byTest('queue-today');

        expect(
            screen.getByRole('heading', { level: 2, name: 'Antrean hari ini' }),
        ).toBeTruthy();
        expect(section.getAttribute('aria-labelledby')).toBe(
            section.querySelector('h2')?.id,
        );
        expect(section.contains(byTest('queue-today-card-42'))).toBe(true);
    });
});
