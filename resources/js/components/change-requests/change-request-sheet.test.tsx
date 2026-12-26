import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { changeRequest } from '@/test-support/change-requests/change-request-fixture';
import type { ChangeRequest } from '@/components/change-requests/change-request-options';
import { ChangeRequestSheet } from '@/components/change-requests/change-request-sheet';

vi.mock('@inertiajs/react', () => ({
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

// Harapan: domains/06-clinical-records/ui.md §2.5 (sheet perbandingan sebelum/sesudah dua kolom — lama `--danger-soft`, baru `--success-soft`,
// label teks "Sebelum"/"Sesudah"; alasan; dokter "Setujui" di sheet + "Tolak" outline merah; asisten melihat alasan
// penolakan), design/04-components/05-overlays-feedback.md §2 dan §7 (422 = alert danger di sheet), kontrak D-176 (`can.approve/reject`, tautan kunjungan
// lewat `visit_id`), teks D-177 b/c (judul pasien, deskripsi "Permintaan perubahan catatan medis · {cabang}", baris
// No. RM/Dokter/Cabang/Pengaju/Diajukan/Diputuskan, "Perbandingan", "Alasan", "Catatan penolakan", "Buka kunjungan";
// kosong = "—").
const onApprove = vi.fn();
const onReject = vi.fn();

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});

afterEach(() => {
    cleanup();
    onApprove.mockReset();
    onReject.mockReset();
    vi.unstubAllGlobals();
});

function renderSheet(
    item: ChangeRequest = changeRequest(),
    error: string | null = null,
) {
    return render(
        <ChangeRequestSheet
            changeRequest={item}
            open
            error={error}
            processing={false}
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            onApprove={onApprove}
            onReject={onReject}
        />,
    );
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

describe('ChangeRequestSheet (D-176, D-177)', () => {
    it('judul pasien, deskripsi cabang, badge, baris detail, alasan, tautan kunjungan', () => {
        renderSheet();

        expect(
            screen.getByRole('dialog', { name: 'Siti Aminah' }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Permintaan perubahan catatan medis · Cabang Makassar',
            ),
        ).not.toBeNull();
        const sheet = byTest('change-request-sheet');
        expect(sheet.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Menunggu',
        );
        for (const text of [
            'No. RM',
            'RM-2036-00001',
            'Dokter',
            'drg. Rina',
            'Pengaju',
            'Sari Asisten',
            'Diajukan',
            '10 Nov 2036, 11.00 WITA',
            'Perbandingan',
            'Alasan',
        ]) {
            expect(sheet.textContent).toContain(text);
        }
        expect(sheet.textContent).not.toContain('Diputuskan');
        expect(byTest('change-request-sheet-reason').textContent).toBe(
            'Pasien menyebut keluhan tambahan.',
        );
        expect(
            screen
                .getByRole('link', { name: 'Buka kunjungan' })
                .getAttribute('href'),
        ).toBe('/staff/visits/12');
    });

    it('perbandingan per field: label field, kolom "Sebelum" berlatar danger-soft dan "Sesudah" success-soft, kosong "—"', () => {
        renderSheet();

        const fields = [
            ...byTest('change-request-comparison').querySelectorAll(
                '[data-test^="change-request-comparison-"][data-field]',
            ),
        ].map((node) => node.getAttribute('data-field'));
        expect(fields).toEqual(['complaint', 'internal_note']);

        const before = byTest('change-request-comparison-complaint-before');
        const after = byTest('change-request-comparison-complaint-after');
        expect(before.className).toContain('bg-danger-soft');
        expect(after.className).toContain('bg-success-soft');
        expect(before.textContent).toContain('Sebelum');
        expect(before.textContent).toContain('Gigi nyeri');
        expect(after.textContent).toContain('Sesudah');
        expect(after.textContent).toContain('Gigi nyeri saat minum dingin');
        expect(
            byTest('change-request-comparison-internal_note').textContent,
        ).toContain('Catatan internal');
        expect(
            byTest('change-request-comparison-internal_note-before-value')
                .textContent,
        ).toBe('—');
    });

    it('nilai string kosong/spasi juga ditulis "—"', () => {
        renderSheet(
            changeRequest({
                fields: [{ value: 'diagnosis', label: 'Diagnosis' }],
                before_values: { diagnosis: 'Karies' },
                proposed_values: { diagnosis: '   ' },
            }),
        );

        expect(
            byTest('change-request-comparison-diagnosis-after-value')
                .textContent,
        ).toBe('—');
    });

    it('MT-T6.5-02, D-178, D-180 g: Odontogram — hanya baris berbeda di "Sebelum"/"Sesudah" + "N entri lain tidak berubah."', () => {
        const row = (
            tooth: number,
            surface: string | null,
            surfaceLabel: string,
            condition: string,
            note: string | null = null,
        ) => ({
            tooth_number: tooth,
            surface,
            surface_label: surfaceLabel,
            condition_label: condition,
            note,
        });
        const same = row(11, null, 'Seluruh gigi', 'Sehat/normal');
        renderSheet(
            changeRequest({
                fields: [
                    { value: 'complaint', label: 'Keluhan' },
                    { value: 'odontogram', label: 'Odontogram' },
                ],
                before_values: { complaint: 'Gigi nyeri' },
                proposed_values: { complaint: 'Gigi nyeri sekali' },
                odontogram: {
                    before: [
                        same,
                        row(
                            36,
                            'occlusal',
                            'Oklusal/Insisal',
                            'Karies (berlubang)',
                        ),
                    ],
                    after: [
                        same,
                        row(
                            36,
                            'occlusal',
                            'Oklusal/Insisal',
                            'Tambalan',
                            'Komposit',
                        ),
                    ],
                },
            }),
        );

        const before = byTest('change-request-comparison-odontogram-before');
        const after = byTest('change-request-comparison-odontogram-after');
        expect(
            byTest('change-request-comparison-odontogram').textContent,
        ).toContain('Odontogram');
        expect(before.className).toContain('bg-danger-soft');
        expect(after.className).toContain('bg-success-soft');
        expect(before.textContent).toContain('Sebelum');
        expect(before.textContent).toContain(
            'Gigi 36 · Oklusal/Insisal · Karies (berlubang)',
        );
        expect(before.textContent).not.toContain('Gigi 11');
        expect(after.textContent).toContain(
            'Gigi 36 · Oklusal/Insisal · Tambalan',
        );
        expect(after.textContent).toContain('Komposit');
        expect(
            byTest('change-request-comparison-odontogram-unchanged')
                .textContent,
        ).toBe('1 entri lain tidak berubah.');
    });

    it('Odontogram: sisi tanpa baris berbeda ditulis "—"; tanpa entri tak berubah tidak ada keterangan', () => {
        renderSheet(
            changeRequest({
                fields: [{ value: 'odontogram', label: 'Odontogram' }],
                before_values: {},
                proposed_values: {},
                odontogram: {
                    before: [],
                    after: [
                        {
                            tooth_number: 48,
                            surface: null,
                            surface_label: 'Seluruh gigi',
                            condition_label: 'Sisa akar',
                            note: null,
                        },
                    ],
                },
            }),
        );

        expect(
            byTest('change-request-comparison-odontogram-before').textContent,
        ).toBe('Sebelum—');
        expect(
            byTest('change-request-comparison-odontogram-after').textContent,
        ).toContain('Gigi 48 · Seluruh gigi · Sisa akar');
        expect(
            document.querySelector(
                '[data-test="change-request-comparison-odontogram-unchanged"]',
            ),
        ).toBeNull();
    });

    it('dokter berhak: "Setujui" utama dan "Tolak" outline merah memanggil handler', () => {
        renderSheet();

        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));
        const reject = screen.getByRole('button', { name: 'Tolak' });
        // Warna merah tulisan dibuktikan Browser sebagai warna terhitung dari token --danger-foreground: StaffChangeRequestsIndexTest "MED-05, domains/06-clinical-records/spec.md §4.5, … Tolak → dialog" [D-404].
        fireEvent.click(reject);

        expect(onApprove).toHaveBeenCalledTimes(1);
        expect(onReject).toHaveBeenCalledTimes(1);
    });

    it('tanpa can.approve/reject (asisten atau selesai) tidak ada Setujui/Tolak; Ditolak menampilkan catatan penolakan dan waktu diputuskan', () => {
        renderSheet(
            changeRequest({
                status: 'rejected',
                status_label: 'Ditolak',
                review_note: 'Data sudah benar.',
                reviewed_at: '2036-11-11T01:30:00.000000Z',
                can: { approve: false, reject: false },
            }),
        );

        expect(screen.queryByRole('button', { name: 'Setujui' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Tolak' })).toBeNull();
        expect(byTest('change-request-sheet-review-note').textContent).toBe(
            'Data sudah benar.',
        );
        const sheet = byTest('change-request-sheet');
        expect(sheet.textContent).toContain('Catatan penolakan');
        expect(sheet.textContent).toContain('Diputuskan');
        expect(sheet.textContent).toContain('11 Nov 2036, 09.30 WITA');
    });

    it('galat 422 tampil sebagai alert danger di sheet', () => {
        renderSheet(
            changeRequest(),
            'Permintaan perubahan ini sudah diputuskan.',
        );

        expect(byTest('change-request-error').textContent).toBe(
            'Permintaan perubahan ini sudah diputuskan.',
        );
        expect(byTest('change-request-error').getAttribute('role')).toBe(
            'alert',
        );
    });
});

// Harapan: domains/06-clinical-records/ui.md §2.5 (D-1032): satu pasang Sebelum/Sesudah per isian yang diusulkan.
describe('ChangeRequestSheet: Tindakan (D-1032)', () => {
    const treatment = (
        choices: ChangeRequest['treatment_choices'],
        note?: { before: string | null; after: string | null },
    ) =>
        changeRequest({
            fields: [{ value: 'treatment', label: 'Tindakan' }],
            before_values: note ? { treatment: note.before } : {},
            proposed_values: note ? { treatment: note.after } : {},
            treatment_choices: choices,
        });
    const section = () => byTest('change-request-comparison-treatment');
    const value = (id: string) =>
        byTest(`change-request-comparison-${id}-value`).textContent;
    const has = (id: string) =>
        document.querySelector(
            `[data-test="change-request-comparison-${id}"]`,
        ) !== null;

    it('pilihan saja: label "Pilihan tindakan", nama satu per baris, tanpa pasangan catatan', () => {
        renderSheet(
            treatment({
                before: ['Tambal gigi'],
                after: ['Tambal gigi', 'Scaling'],
            }),
        );

        expect(section().textContent).toContain('Pilihan tindakan');
        expect(section().textContent).not.toContain('Catatan tindakan');
        expect(value('treatment_choices-before')).toBe('Tambal gigi');
        expect(value('treatment_choices-after')).toBe('Tambal gigi\nScaling');
        expect(has('treatment-before')).toBe(false);
    });

    it('catatan saja: label "Catatan tindakan" tanpa pasangan pilihan', () => {
        renderSheet(treatment(null, { before: null, after: 'gigi 16' }));

        expect(section().textContent).toContain('Catatan tindakan');
        expect(section().textContent).not.toContain('Pilihan tindakan');
        expect(value('treatment-before')).toBe('—');
        expect(value('treatment-after')).toBe('gigi 16');
        expect(has('treatment_choices-before')).toBe(false);
    });

    it('keduanya: pilihan lalu catatan di bawah satu judul "Tindakan"', () => {
        renderSheet(
            treatment(
                { before: [], after: ['Scaling'] },
                { before: 'lama', after: 'baru' },
            ),
        );

        expect(section().querySelectorAll('h4')).toHaveLength(1);
        expect(section().textContent).toMatch(
            /^Tindakan.*Pilihan tindakan.*Catatan tindakan/,
        );
    });

    it('semua dilepas: "Sesudah" berisi "—"', () => {
        renderSheet(treatment({ before: ['Scaling'], after: [] }));

        expect(value('treatment_choices-after')).toBe('—');
    });

    it('catatan diusulkan dikosongkan tetap tampil sebagai pasangan', () => {
        renderSheet(treatment(null, { before: 'lama', after: null }));

        expect(value('treatment-before')).toBe('lama');
        expect(value('treatment-after')).toBe('—');
    });
});
