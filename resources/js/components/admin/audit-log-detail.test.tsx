import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { AuditLogDetail } from '@/components/admin/audit-log-detail';
import type { AuditLogDetailData } from '@/components/admin/audit-log-options';

afterEach(cleanup);

// Harapan: kontrak halaman audit log D-218 (domains/10-reports-audit/backend.md §5.3: `detail` {restricted, info, before, after,
// changed_fields}, `property_labels`, kunci tanpa label tampil apa adanya, nilai enum apa adanya, `restricted=true` = sembunyikan
// before/after + catatan domains/10-reports-audit/ui.md §4.2 "Isi klinis tetap butuh izin eksplisit" + nama field berubah), keputusan D-219 (b) (jawaban
// orchestrator): bagian "Keterangan", blok "Sebelum"/"Sesudah" bertumpuk (token danger-soft/success-soft, label teks), render nilai
// (boolean Ya/Tidak, null/kosong "—", array = daftar, objek bersarang, angka polos, ISO tetap mentah), "Bagian yang berubah",
// "Tidak ada rincian tambahan.", dan domains/10-reports-audit/spec.md §4.2 (teks alasan tampil, nilai klinis tidak pernah dirender).
const LABELS: Record<string, string> = {
    before: 'Sebelum',
    after: 'Sesudah',
    reason: 'Alasan',
    version: 'Versi',
    label: 'Label',
    is_active: 'Aktif',
    filters: 'Filter',
    source: 'Sumber',
    diagnosis: 'Diagnosis',
};

function detail(
    overrides: Partial<AuditLogDetailData> = {},
): AuditLogDetailData {
    return {
        restricted: false,
        info: [],
        before: null,
        after: null,
        changed_fields: null,
        ...overrides,
    };
}

function renderDetail(data: AuditLogDetailData) {
    return render(<AuditLogDetail detail={data} propertyLabels={LABELS} />);
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test ${id} tidak ditemukan`);
    }

    return element;
}

function missing(id: string): boolean {
    return document.querySelector(`[data-test="${id}"]`) === null;
}

/** Isi nilai (dd) dari entri berlabel `label` di dalam `scope`. */
function valueOf(scope: HTMLElement, label: string): HTMLElement {
    const term = [...scope.querySelectorAll('dt')].find(
        (item) => item.textContent === label,
    );

    if (term === undefined) {
        throw new Error(`label ${label} tidak ditemukan`);
    }

    return term.nextElementSibling as HTMLElement;
}

describe('AuditLogDetail non-klinis (D-218, D-219 b)', () => {
    it('Keterangan memuat info berlabel dari property_labels; teks alasan tampil utuh dengan baris barunya', () => {
        renderDetail(
            detail({
                info: {
                    reason: 'Pasien pindah rumah.\nAkun lama ditutup.',
                    version: 12,
                },
            }),
        );

        const info = byTest('audit-log-info');

        expect(
            within(info).getByRole('heading', { name: 'Keterangan' }),
        ).not.toBeNull();
        expect(valueOf(info, 'Alasan').textContent).toBe(
            'Pasien pindah rumah.\nAkun lama ditutup.',
        );
        // Angka polos: ID/versi tanpa pemisah ribuan.
        expect(valueOf(info, 'Versi').textContent).toBe('12');
        expect(missing('audit-log-restricted-note')).toBe(true);
    });

    it('kunci tanpa label tampil dengan nama mentah dan nilai enum apa adanya', () => {
        renderDetail(
            detail({
                info: { method: 'phone_password', unknown_key: 'active' },
            }),
        );

        const info = byTest('audit-log-info');

        expect(valueOf(info, 'method').textContent).toBe('phone_password');
        expect(valueOf(info, 'unknown_key').textContent).toBe('active');
    });

    it('Sebelum dan Sesudah bertumpuk dengan label teks, nilai berlabel; boolean Ya/Tidak, null "—"', () => {
        renderDetail(
            detail({
                before: { label: 'Karies', is_active: true, symbol: null },
                after: { label: 'Karies dalam', is_active: false, symbol: 'K' },
            }),
        );

        const before = byTest('audit-log-before');
        const after = byTest('audit-log-after');

        expect(before.textContent).toContain('Sebelum');
        expect(after.textContent).toContain('Sesudah');
        expect(before.className).toContain('bg-danger-soft');
        expect(after.className).toContain('bg-success-soft');
        expect(
            before.compareDocumentPosition(after) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(valueOf(before, 'Label').textContent).toBe('Karies');
        expect(valueOf(before, 'Aktif').textContent).toBe('Ya');
        expect(valueOf(before, 'symbol').textContent).toBe('—');
        expect(valueOf(after, 'Label').textContent).toBe('Karies dalam');
        expect(valueOf(after, 'Aktif').textContent).toBe('Tidak');
        expect(valueOf(after, 'symbol').textContent).toBe('K');
    });

    it('log pembuatan: before null hanya menampilkan blok Sesudah', () => {
        renderDetail(detail({ before: null, after: { label: 'Baru' } }));

        expect(missing('audit-log-before')).toBe(true);
        expect(valueOf(byTest('audit-log-after'), 'Label').textContent).toBe(
            'Baru',
        );
    });

    it('render nilai: array = daftar, objek bersarang berlabel, kosong "—", ISO tetap mentah', () => {
        renderDetail(
            detail({
                info: {
                    filters: {
                        period: 'week',
                        branch_id: null,
                        tags: ['a', 'b'],
                        nested: { deep: true },
                        source: '',
                    },
                    ids: [],
                    valid_until: '2026-11-20T10:00:00.000000Z',
                    size: 1234567,
                },
            }),
        );

        const info = byTest('audit-log-info');
        const filters = valueOf(info, 'Filter');

        expect(valueOf(filters, 'period').textContent).toBe('week');
        expect(valueOf(filters, 'branch_id').textContent).toBe('—');
        expect(valueOf(filters, 'Sumber').textContent).toBe('—');
        expect(
            [...valueOf(filters, 'tags').querySelectorAll('li')].map(
                (item) => item.textContent,
            ),
        ).toEqual(['a', 'b']);
        expect(valueOf(valueOf(filters, 'nested'), 'deep').textContent).toBe(
            'Ya',
        );
        expect(valueOf(info, 'ids').textContent).toBe('—');
        expect(valueOf(info, 'valid_until').textContent).toBe(
            '2026-11-20T10:00:00.000000Z',
        );
        expect(valueOf(info, 'size').textContent).toBe('1234567');
    });

    it('tanpa info, sebelum, dan sesudah: "Tidak ada rincian tambahan." dan tanpa bagian Keterangan', () => {
        renderDetail(detail({ info: [] }));

        expect(screen.getByText('Tidak ada rincian tambahan.')).not.toBeNull();
        expect(screen.queryByText('Keterangan')).toBeNull();
        expect(missing('audit-log-before')).toBe(true);
        expect(missing('audit-log-after')).toBe(true);
    });

    it('tanpa tombol apa pun (read-only)', () => {
        renderDetail(
            detail({
                info: { version: 1 },
                before: { label: 'A' },
                after: { label: 'B' },
            }),
        );

        expect(screen.queryAllByRole('button')).toHaveLength(0);
        expect(
            document.querySelectorAll('input, textarea, select'),
        ).toHaveLength(0);
    });
});

describe('AuditLogDetail restricted (D-218 K1/K6, domains/10-reports-audit/ui.md §4.2)', () => {
    it('menampilkan catatan tetap, metadata info, dan nama field berubah berlabel; tanpa Sebelum/Sesudah', () => {
        renderDetail(
            detail({
                restricted: true,
                info: { version: 4, method: 'direct' },
                changed_fields: ['diagnosis', 'summary'],
            }),
        );

        const note = byTest('audit-log-restricted-note');

        expect(note.textContent).toContain(
            'Isi klinis tetap butuh izin eksplisit.',
        );
        expect(note.textContent).toContain(
            'Halaman ini hanya menampilkan siapa, kapan, dan apa yang dilakukan.',
        );
        expect(valueOf(byTest('audit-log-info'), 'Versi').textContent).toBe(
            '4',
        );

        const fields = byTest('audit-log-changed-fields');

        expect(
            within(fields).getByRole('heading', {
                name: 'Bagian yang berubah',
            }),
        ).not.toBeNull();
        // Berlabel bila ada di property_labels, selain itu nama mentah; hanya nama, tanpa nilai.
        expect(
            [...fields.querySelectorAll('li')].map((item) => item.textContent),
        ).toEqual(['Diagnosis', 'summary']);
        expect(missing('audit-log-before')).toBe(true);
        expect(missing('audit-log-after')).toBe(true);
        expect(screen.queryByText('Tidak ada rincian tambahan.')).toBeNull();
    });

    it('tidak pernah merender before/after walau dikirim; nilai rahasia tidak ada di DOM', () => {
        renderDetail(
            detail({
                restricted: true,
                before: { diagnosis: 'NILAI-KLINIS-RAHASIA-LAMA' },
                after: { diagnosis: 'NILAI-KLINIS-RAHASIA-BARU' },
                changed_fields: ['diagnosis'],
            }),
        );

        expect(document.body.textContent).not.toContain('NILAI-KLINIS-RAHASIA');
        expect(missing('audit-log-before')).toBe(true);
        expect(missing('audit-log-after')).toBe(true);
    });

    it('tanpa nama field berubah: tidak ada bagian "Bagian yang berubah"', () => {
        renderDetail(detail({ restricted: true, changed_fields: null }));
        renderDetail(detail({ restricted: true, changed_fields: [] }));

        expect(missing('audit-log-changed-fields')).toBe(true);
        expect(screen.queryAllByText('Bagian yang berubah')).toHaveLength(0);
    });
});
