import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { ExamStepper } from '@/components/assistant-calendar/panels/exam-stepper';

// Harapan dari design/04 §15.2 (D-312 U1, U4 (e)) dan design/07 §2d/§5: empat kolom lingkaran → "LANGKAH n" (kapital
// lewat `uppercase`, 12px) → judul; aktif `--primary` + cincin putus-putus `--ring`, selesai `--success-solid` + centang +
// teks tersembunyi "selesai"; garis sebagian `--primary`, garis selesai `--success-solid`; `ol` + `aria-current="step"`.
afterEach(cleanup);

function connectors(): HTMLElement[] {
    return Array.from(
        document.querySelectorAll<HTMLElement>('[data-test="step-connector"]'),
    );
}

function items() {
    const list = screen.getByRole('list', {
        name: 'Langkah catatan pemeriksaan',
    });
    expect(list.tagName).toBe('OL');

    return within(list).getAllByRole('listitem');
}

describe('ExamStepper (design/04 §15.2)', () => {
    it('menampilkan empat langkah berurutan: label "Langkah n" kapital lalu judul', () => {
        render(<ExamStepper currentStep={1} />);

        const rows = items();
        expect(rows).toHaveLength(4);
        expect(rows.map((row) => row.textContent)).toEqual([
            'Langkah 1Keluhan & Pemeriksaan',
            'Langkah 2Diagnosis & Tindakan',
            'Langkah 3Obat & Lampiran',
            'Langkah 4Ringkasan & Visibilitas',
        ]);

        const label = within(rows[0]).getByText('Langkah 1');
        expect(label.className).toContain('uppercase');
        expect(label.className).toContain('text-xs');
        expect(label.className).not.toContain('tracking');
    });

    it('langkah aktif memakai aria-current="step", lingkaran --primary dengan cincin putus-putus --ring', () => {
        render(<ExamStepper currentStep={2} />);

        const rows = items();
        expect(rows[1].getAttribute('aria-current')).toBe('step');
        expect(
            rows.filter((row) => row.hasAttribute('aria-current')),
        ).toHaveLength(1);

        const circle = rows[1].querySelector('[data-test="step-circle"]');
        expect(circle?.getAttribute('data-state')).toBe('active');
        expect(circle?.className).toContain('bg-primary');
        expect(circle?.className).not.toContain('bg-primary-gradient');
        expect(circle?.className).toContain('outline-dashed');
        expect(circle?.className).toContain('outline-ring');
    });

    it('langkah sebelum aktif selesai (--success-solid, centang, teks "selesai"); sesudahnya belum', () => {
        render(<ExamStepper currentStep={3} />);

        const states = items().map((row) =>
            row
                .querySelector('[data-test="step-circle"]')
                ?.getAttribute('data-state'),
        );
        expect(states).toEqual(['done', 'done', 'active', 'pending']);

        const doneCircle = items()[0].querySelector(
            '[data-test="step-circle"]',
        );
        expect(doneCircle?.className).toContain('bg-success-solid');
        expect(within(items()[0]).getByText('selesai').className).toContain(
            'sr-only',
        );

        const pendingCircle = items()[3].querySelector(
            '[data-test="step-circle"]',
        );
        expect(pendingCircle?.className).toContain('bg-card');
        expect(pendingCircle?.className).toContain('border-input');
    });

    it('garis: selesai = --success-solid, tepat kanan langkah aktif = sebagian --primary, sisanya --table-border', () => {
        render(<ExamStepper currentStep={2} />);

        const lines = connectors();
        expect(lines).toHaveLength(3);
        expect(lines.map((line) => line.dataset.state)).toEqual([
            'done',
            'partial',
            'pending',
        ]);
        expect(lines[0].innerHTML).toContain('bg-success-solid');
        expect(lines[1].innerHTML).toContain('bg-primary');
        expect(lines[1].className).toContain('bg-table-border');
        expect(lines[2].innerHTML).not.toContain('bg-primary');
        lines.forEach((line) =>
            expect(line.getAttribute('aria-hidden')).toBe('true'),
        );
    });

    it('semua selesai (sesudah Simpan): keempat lingkaran dan garis hijau', () => {
        render(<ExamStepper currentStep={4} allDone />);

        expect(
            items().map((row) =>
                row
                    .querySelector('[data-test="step-circle"]')
                    ?.getAttribute('data-state'),
            ),
        ).toEqual(['done', 'done', 'done', 'done']);
        expect(connectors().map((line) => line.dataset.state)).toEqual([
            'done',
            'done',
            'done',
        ]);
    });
});
