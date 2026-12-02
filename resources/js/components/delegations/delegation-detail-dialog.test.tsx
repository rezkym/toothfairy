import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { DelegationDetailDialog } from '@/components/delegations/delegation-detail-dialog';
import {
    delegationDetail,
    requestDetail,
} from '@/components/delegations/delegation-detail-dialog';
import type {
    AssistantDelegation,
    Delegation,
    DelegationRequest,
} from '@/components/delegations/delegation-options';

afterEach(cleanup);

// Harapan: D-332 (user 2 Des 2026) — kolom yang tidak muat di bentuk tabel pindah ke dialog detail dengan susunan rapi:
// judul = nama lawan, deskripsi, daftar keterangan (Status, Berlaku sampai di zona cabang, Cabang, Field sebagai chip,
// izin tampilan D-25, Alasan, Catatan penolakan), satu tombol "Tutup".
const DELEGATION: Delegation = {
    id: 5,
    assistant_name: 'Sari Asisten',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
    allowed_fields: [
        { value: 'complaint', label: 'Keluhan' },
        { value: 'diagnosis', label: 'Diagnosis' },
    ],
    can_manage_visibility: true,
    valid_until: '2036-11-20T09:00:00.000000Z',
    status: 'active',
    status_label: 'Aktif',
};

const MINE: AssistantDelegation = {
    ...DELEGATION,
    id: 6,
    doctor_id: 3,
    doctor_name: 'drg. Edrizal',
    allowed_fields: [],
    can_manage_visibility: false,
};

const REJECTED: DelegationRequest = {
    id: 8,
    doctor_id: 3,
    doctor_name: 'drg. Edrizal',
    assistant_name: 'Sari Asisten',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
    requested_fields: [{ value: 'complaint', label: 'Keluhan' }],
    requested_valid_until: '2036-11-20T09:00:00.000000Z',
    can_manage_visibility: false,
    reason: 'Membantu melengkapi catatan kunjungan.',
    status: 'rejected',
    status_label: 'Ditolak',
    review_note: 'Tidak perlu.',
};

function renderDialog(
    detail: ReturnType<typeof delegationDetail> | null,
    props: Partial<{
        open: boolean;
        onOpenChange: (open: boolean) => void;
        onCloseAutoFocus: (event: Event) => void;
    }> = {},
) {
    return render(
        <DelegationDetailDialog
            detail={detail}
            open={props.open ?? true}
            onOpenChange={props.onOpenChange ?? vi.fn()}
            onCloseAutoFocus={props.onCloseAutoFocus ?? vi.fn()}
        />,
    );
}

function term(label: string): HTMLElement {
    const found = [...document.querySelectorAll('dt')].find(
        (element) => element.textContent === label,
    );

    if (found === undefined) {
        throw new Error(`istilah "${label}" tidak ditemukan`);
    }

    return found as HTMLElement;
}

function description(): string {
    return (
        document.querySelector('[data-slot="dialog-description"]')
            ?.textContent ?? ''
    );
}

function valueOf(label: string): string {
    return (term(label).nextElementSibling as HTMLElement).textContent ?? '';
}

describe('DelegationDetailDialog (D-332)', () => {
    it('delegasi dokter: judul nama asisten, deskripsi "Delegasi edit" tanpa cabang, keterangan lengkap, satu tombol Tutup', () => {
        renderDialog(delegationDetail(DELEGATION));

        expect(
            screen.getByRole('dialog', { name: 'Sari Asisten' }),
        ).not.toBeNull();
        // P1 (R5): deskripsi tidak mengulang cabang; cabang ada di baris "Cabang".
        expect(description()).toBe('Delegasi edit');
        expect(valueOf('Status')).toBe('Aktif');
        expect(valueOf('Berlaku sampai')).toBe('20 Nov 2036, 17.00 WITA');
        expect(valueOf('Cabang')).toBe('Cabang Makassar');
        expect(valueOf('Field')).toBe(
            'KeluhanDiagnosisBoleh mengatur apa yang dilihat pasien',
        );
        expect(document.querySelector('dt')?.textContent).toBe('Status');
        expect(screen.queryByRole('button', { name: /cabut/i })).toBeNull();
        expect(
            screen.getAllByRole('button', { name: 'Tutup' }).length,
        ).toBeGreaterThanOrEqual(1);
    });

    it('delegasi asisten: judul nama dokter; Field kosong tanpa izin tampilan = "—"', () => {
        renderDialog(delegationDetail(MINE));

        expect(
            screen.getByRole('dialog', { name: 'drg. Edrizal' }),
        ).not.toBeNull();
        expect(valueOf('Field')).toBe('—');
    });

    it('delegasi: tanpa baris Alasan dan Catatan penolakan', () => {
        renderDialog(delegationDetail(DELEGATION));

        expect(
            [...document.querySelectorAll('dt')].map((dt) => dt.textContent),
        ).toEqual(['Status', 'Berlaku sampai', 'Cabang', 'Field']);
    });

    it('permintaan Ditolak milik asisten: judul nama dokter, deskripsi "Permintaan delegasi edit" tanpa cabang, Alasan dan Catatan penolakan', () => {
        renderDialog(requestDetail(REJECTED, 'assistant'));

        const dialog = screen.getByRole('dialog', { name: 'drg. Edrizal' });

        expect(dialog.textContent).not.toContain('·');
        expect(description()).toBe('Permintaan delegasi edit');
        expect(valueOf('Status')).toBe('Ditolak');
        expect(valueOf('Field')).toBe('Keluhan');
        expect(valueOf('Alasan')).toBe(
            'Membantu melengkapi catatan kunjungan.',
        );
        expect(valueOf('Catatan penolakan')).toBe('Tidak perlu.');
    });

    it('permintaan tanpa catatan penolakan (Menunggu) tidak menampilkan barisnya', () => {
        renderDialog(
            requestDetail(
                {
                    ...REJECTED,
                    status: 'pending',
                    status_label: 'Menunggu',
                    review_note: null,
                },
                'assistant',
            ),
        );

        expect(
            [...document.querySelectorAll('dt')].map((dt) => dt.textContent),
        ).toEqual(['Status', 'Berlaku sampai', 'Cabang', 'Field', 'Alasan']);
    });

    it('Tutup dan Esc memanggil onOpenChange(false)', () => {
        const onOpenChange = vi.fn();
        renderDialog(delegationDetail(DELEGATION), { onOpenChange });

        fireEvent.click(
            document.querySelector(
                '[data-test="close-delegation-detail-button"]',
            ) as HTMLElement,
        );
        expect(onOpenChange).toHaveBeenLastCalledWith(false);

        onOpenChange.mockClear();
        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('bila baris hilang dari props saat terbuka, dialog menutup dan fokus kembali lewat onCloseAutoFocus (D-87)', async () => {
        const onCloseAutoFocus = vi.fn();
        const { rerender } = renderDialog(delegationDetail(DELEGATION), {
            onCloseAutoFocus,
        });

        expect(screen.getByRole('dialog')).not.toBeNull();

        rerender(
            <DelegationDetailDialog
                detail={null}
                open
                onOpenChange={vi.fn()}
                onCloseAutoFocus={onCloseAutoFocus}
            />,
        );

        await waitFor(() => expect(onCloseAutoFocus).toHaveBeenCalled());
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('chip Field memakai sel chip yang sama dengan tabel (ul > li > badge)', () => {
        renderDialog(delegationDetail(DELEGATION));

        const chips = (
            term('Field').nextElementSibling as HTMLElement
        ).querySelectorAll('ul > li');

        expect([...chips].map((chip) => chip.textContent)).toEqual([
            'Keluhan',
            'Diagnosis',
            'Boleh mengatur apa yang dilihat pasien',
        ]);
    });

    it('tertutup tidak menampilkan apa pun; detail null tidak membuat galat', () => {
        renderDialog(null, { open: true });

        expect(document.querySelector('dt')).toBeNull();
    });
});
