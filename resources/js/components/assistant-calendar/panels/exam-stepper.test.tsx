import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { ExamStepper } from '@/components/assistant-calendar/panels/exam-stepper';

// Harapan dari domains/08-assistant-calendar/ui-panels.md §3.11 (D-312 U1; warna dan gerak D-320 "Stepper lembut v2", design/02-design-tokens-ukuran.md §7.5) dan domains/08-assistant-calendar/ui.md §4 dan design/06-accessibility.md §Kalender asisten:
// empat kolom lingkaran → "LANGKAH n" (kapital lewat `uppercase`, 12px) → judul; aktif `--primary-soft` + border
// `--primary` + cincin putus-putus `--primary`; selesai `--success-soft` + border `--success-border` + centang
// `--success-solid` tergambar; garis `scaleX` (tafsiran A, jawaban orchestrator msg_b31c959ead58: kanan langkah aktif
// setengah `--primary`); urutan waktu Lanjut/Sebelumnya; reduced motion; `ol` + `aria-current="step"`.
afterEach(cleanup);

function connectors(): HTMLElement[] {
    return Array.from(
        document.querySelectorAll<HTMLElement>('[data-test="step-connector"]'),
    );
}

function classes(element: Element | null | undefined): string[] {
    return (element?.getAttribute('class') ?? '').split(' ');
}

function circleOf(row: HTMLElement): HTMLElement {
    return row.querySelector('[data-test="step-circle"]') as HTMLElement;
}

function fillOf(line: HTMLElement): HTMLElement {
    return line.querySelector(
        '[data-test="step-connector-fill"]',
    ) as HTMLElement;
}

function colorOf(line: HTMLElement): HTMLElement {
    return line.querySelector(
        '[data-test="step-connector-color"]',
    ) as HTMLElement;
}

/** Kelas jeda (`delay-*`) satu elemen; null bila tanpa jeda. */
function delayOf(element: Element): string | null {
    return classes(element).find((name) => name.startsWith('delay-')) ?? null;
}

function items() {
    const list = screen.getByRole('list', {
        name: 'Langkah catatan pemeriksaan',
    });
    expect(list.tagName).toBe('OL');

    return within(list).getAllByRole('listitem');
}

describe('ExamStepper (domains/08-assistant-calendar/ui-panels.md §3.11)', () => {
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

    it('langkah aktif (D-320): aria-current="step", --primary-soft + border 2px --primary + ikon --primary + cincin putus-putus --primary', () => {
        render(<ExamStepper currentStep={2} />);

        const rows = items();
        expect(rows[1].getAttribute('aria-current')).toBe('step');
        expect(
            rows.filter((row) => row.hasAttribute('aria-current')),
        ).toHaveLength(1);

        const circle = circleOf(rows[1]);
        expect(circle.getAttribute('data-state')).toBe('active');
        for (const className of [
            'bg-primary-soft',
            'border-2',
            'border-primary',
            'text-primary',
            'outline-dashed',
            'outline-primary',
            'outline-1',
            'outline-offset-2',
        ]) {
            expect(classes(circle)).toContain(className);
        }
        // Bukan lagi isi solid --primary atau cincin --ring (D-312 U4 (e) diganti D-320).
        expect(classes(circle)).not.toContain('bg-primary');
        expect(classes(circle)).not.toContain('outline-ring');
    });

    it('selesai (D-320): --success-soft, border --success-border, centang --success-solid tergambar (data-drawn), teks "selesai"; belum tetap', () => {
        render(<ExamStepper currentStep={3} />);

        const states = items().map((row) =>
            circleOf(row).getAttribute('data-state'),
        );
        expect(states).toEqual(['done', 'done', 'active', 'pending']);

        const done = circleOf(items()[0]);
        for (const className of [
            'bg-success-soft',
            'border-success-border',
            'text-success-solid',
        ]) {
            expect(classes(done)).toContain(className);
        }
        expect(classes(done)).not.toContain('bg-success-solid');
        expect(classes(done)).toContain('border');
        const check = done.querySelector('[data-test="step-check"]');
        expect(check?.getAttribute('pathLength')).toBe('1');
        expect(classes(check)).toContain('stroke-draw');
        expect(check?.getAttribute('data-drawn')).toBe('true');
        expect(within(items()[0]).getByText('selesai').className).toContain(
            'sr-only',
        );

        // Lingkaran belum/aktif: centang belum tergambar (dashoffset penuh), tanpa teks "selesai".
        const activeCheck = circleOf(items()[2]).querySelector(
            '[data-test="step-check"]',
        );
        expect(classes(activeCheck)).toContain('stroke-draw');
        expect(activeCheck?.getAttribute('data-drawn')).toBe('false');
        expect(within(items()[2]).queryByText('selesai')).toBeNull();

        const pending = circleOf(items()[3]);
        for (const className of [
            'bg-card',
            'border',
            'border-input',
            'text-muted-foreground',
        ]) {
            expect(classes(pending)).toContain(className);
        }
    });

    it('garis (D-320, tafsiran A): dasar --table-border; kanan langkah aktif = lapisan --primary scaleX 1/2; selesai = penuh --success-border; tanpa width', () => {
        render(<ExamStepper currentStep={2} />);

        const lines = connectors();
        expect(lines).toHaveLength(3);
        expect(lines.map((line) => line.dataset.state)).toEqual([
            'done',
            'running',
            'pending',
        ]);
        lines.forEach((line) => {
            expect(line.getAttribute('aria-hidden')).toBe('true');
            expect(classes(line)).toContain('bg-table-border');
            expect(classes(fillOf(line))).toContain('origin-left');
            expect(classes(fillOf(line))).not.toContain('w-1/2');
        });
        expect(classes(fillOf(lines[0]))).toContain('scale-x-100');
        expect(classes(colorOf(lines[0]))).toContain('bg-success-border');
        expect(classes(fillOf(lines[1]))).toContain('scale-x-50');
        expect(classes(colorOf(lines[1]))).toContain('bg-primary');
        expect(classes(fillOf(lines[2]))).toContain('scale-x-0');
    });

    it('gerak: hanya transform/warna/stroke-dashoffset dengan token --motion-stepper-*, kurva --motion-panel-ease, reduced motion = langsung', () => {
        render(<ExamStepper currentStep={2} />);

        const circle = circleOf(items()[0]);
        for (const className of [
            'transition-colors',
            'duration-(--motion-stepper-duration)',
            'ease-(--motion-panel-ease)',
            'motion-reduce:transition-none',
            'motion-reduce:animate-none',
        ]) {
            expect(classes(circle)).toContain(className);
        }
        const check = circle.querySelector('[data-test="step-check"]');
        // `stroke-draw` (@utility app.css, izin orchestrator msg_cfac8d13ef19): transisi stroke-dashoffset dengan
        // --motion-stepper-duration; reduced motion lewat kelas.
        expect(classes(check)).toContain('stroke-draw');
        expect(classes(check)).toContain('motion-reduce:transition-none');

        const line = connectors()[1];
        for (const className of [
            'transition-transform',
            'duration-(--motion-stepper-fill)',
            'ease-(--motion-panel-ease)',
            'motion-reduce:transition-none',
        ]) {
            expect(classes(fillOf(line))).toContain(className);
        }
        for (const className of [
            'transition-colors',
            'duration-(--motion-stepper-duration)',
            'motion-reduce:transition-none',
        ]) {
            expect(classes(colorOf(line))).toContain(className);
        }
        // Tanpa animasi lebar (domains/08-assistant-calendar/ui-panels.md §3.11: tanpa width).
        expect(document.body.innerHTML).not.toContain('transition-[');
        expect(document.body.innerHTML).not.toContain('[stroke-');
        expect(document.body.innerHTML).not.toContain('transition-all');
    });

    it('urutan Lanjut 1→2 (domains/08-assistant-calendar/ui-panels.md §3.11): lingkaran 1 0ms, garis 1→2 mengisi 100ms lalu warna selesai 400ms, lingkaran 2 dan garis 2→3 250ms + scale 0,92→1', () => {
        const { rerender } = render(<ExamStepper currentStep={1} />);
        // Panel baru dibuka: tanpa jeda dan tanpa scale masuk.
        expect(classes(circleOf(items()[0]))).not.toContain('zoom-in-92');

        rerender(<ExamStepper currentStep={2} />);

        const [first, second] = items().map(circleOf);
        const [line1, line2] = connectors();
        expect(delayOf(first)).toBeNull();
        expect(delayOf(fillOf(line1))).toBe('delay-100');
        expect(delayOf(colorOf(line1))).toBe('delay-400');
        expect(delayOf(second)).toBe('delay-250');
        expect(classes(second)).toContain('animate-in');
        expect(classes(second)).toContain('zoom-in-92');
        expect(delayOf(fillOf(line2))).toBe('delay-250');
        // Keadaan akhir benar.
        expect(first.getAttribute('data-state')).toBe('done');
        expect(second.getAttribute('data-state')).toBe('active');
        expect(items()[1].getAttribute('aria-current')).toBe('step');
        expect(line1.dataset.state).toBe('done');
        expect(line2.dataset.state).toBe('running');
    });

    it('urutan Sebelumnya 2→1: kebalikannya (lingkaran 2 dan garis 2→3 0ms, garis 1→2 warna 0ms lalu menyusut 100ms, lingkaran 1 250ms, tanpa scale)', () => {
        const { rerender } = render(<ExamStepper currentStep={2} />);
        rerender(<ExamStepper currentStep={1} />);

        const [first, second] = items().map(circleOf);
        const [line1, line2] = connectors();
        expect(delayOf(second)).toBeNull();
        expect(delayOf(fillOf(line2))).toBeNull();
        expect(delayOf(colorOf(line1))).toBeNull();
        expect(delayOf(fillOf(line1))).toBe('delay-100');
        expect(delayOf(first)).toBe('delay-250');
        expect(classes(first)).not.toContain('zoom-in-92');
        expect(first.getAttribute('data-state')).toBe('active');
        expect(second.getAttribute('data-state')).toBe('pending');
        expect(items()[0].getAttribute('aria-current')).toBe('step');
        expect(line1.dataset.state).toBe('running');
        expect(line2.dataset.state).toBe('pending');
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
        connectors().forEach((line) =>
            expect(classes(fillOf(line))).toContain('scale-x-100'),
        );
    });
});
