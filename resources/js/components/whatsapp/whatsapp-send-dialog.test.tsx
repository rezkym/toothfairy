import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { WhatsappSendDialog } from '@/components/whatsapp/whatsapp-send-dialog';
import type { WhatsappSendTarget } from '@/components/whatsapp/whatsapp-send-dialog';
import {
    BUDI,
    JOKO,
    recipientsState,
    ResizeObserverStub,
    SITI,
} from '@/test-support/whatsapp/whatsapp-test-fixtures';
import type { WhatsappRecipientsState } from '@/hooks/use-whatsapp-recipients';

// Sumber harapan: spec tukang 3b §3.3 (D-847: judul, kalimat akibat, tombol, Alasan opsional maksimal 255), domains/09-notifications/ui.md
// §3.3 dan §4 (petunjuk Alasan hanya saat Kirim, D-845), design/04-components/05-overlays-feedback.md §1 (fokus awal "Kembali",
// satu tombol utama, Esc menutup).

const appointmentHook = vi.hoisted(() => ({
    state: null as WhatsappRecipientsState | null,
    calls: [] as Array<[number[] | null, string]>,
}));

vi.mock('@/hooks/use-whatsapp-recipients', () => ({
    useAppointmentWhatsappRecipients: (
        ids: number[] | null,
        action: string,
    ) => {
        appointmentHook.calls.push([ids, action]);

        return appointmentHook.state;
    },
}));

const onConfirm = vi.fn();
const onOpenChange = vi.fn();

beforeEach(() => {
    vi.stubGlobal('ResizeObserver', ResizeObserverStub);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    onConfirm.mockReset();
    onOpenChange.mockReset();
    appointmentHook.calls = [];
});

const APPROVE: WhatsappSendTarget = {
    kind: 'approve',
    appointmentId: 12,
    patientName: 'Budi Santoso',
};

function sessionTarget(
    state: WhatsappRecipientsState,
    change: 'time' | 'cancel' = 'time',
): WhatsappSendTarget {
    return { kind: 'session', change, state };
}

function renderDialog(
    target: WhatsappSendTarget,
    {
        errors = {},
        processing = false,
        approveState = recipientsState('ready', [BUDI]),
    }: {
        errors?: Record<string, string>;
        processing?: boolean;
        approveState?: WhatsappRecipientsState;
    } = {},
) {
    appointmentHook.state = approveState;

    return render(
        <WhatsappSendDialog
            target={target}
            open
            onOpenChange={onOpenChange}
            onConfirm={onConfirm}
            processing={processing}
            errors={errors}
        />,
    );
}

function confirmButton(name: string): HTMLElement {
    return screen.getByRole('button', { name });
}

describe('WhatsappSendDialog — Setujui satu pendaftaran (D-847)', () => {
    it('judul menyebut pasien, kalimat akibat, fokus awal "Kembali", satu tombol utama "Setujui"', () => {
        renderDialog(APPROVE);

        expect(
            screen.getByRole('heading', {
                name: 'Setujui pendaftaran Budi Santoso?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText('Pasien mendapat nomor antrean di sesi ini.'),
        ).not.toBeNull();
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
        expect(
            screen
                .getAllByRole('button')
                .filter(
                    (button) =>
                        button.getAttribute('data-variant') === 'default',
                ),
        ).toHaveLength(1);
        expect(confirmButton('Setujui').getAttribute('data-variant')).toBe(
            'default',
        );
        expect(appointmentHook.calls[0]).toEqual([[12], 'approve']);
    });

    it('mengirim field pilihan: bawaan Kirim dengan penerima anggota dan akun induk', () => {
        renderDialog(APPROVE);

        fireEvent.click(confirmButton('Setujui'));

        expect(onConfirm).toHaveBeenCalledWith({
            whatsapp_send: true,
            whatsapp_recipient: 'member_and_account',
        });
    });

    it('memuat dengan Kirim = "Setujui" nonaktif; "Jangan kirim" mengaktifkannya', () => {
        renderDialog(APPROVE, { approveState: recipientsState('loading') });

        expect(confirmButton('Setujui').hasAttribute('disabled')).toBe(true);

        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));

        expect(confirmButton('Setujui').hasAttribute('disabled')).toBe(false);

        fireEvent.click(confirmButton('Setujui'));

        expect(onConfirm).toHaveBeenCalledWith({ whatsapp_send: false });
    });

    it('galat server `whatsapp_recipient` tampil sebagai alert danger di dalam dialog', () => {
        renderDialog(APPROVE, {
            errors: {
                whatsapp_recipient:
                    'Pilih penerima pesan WhatsApp untuk Budi Santoso.',
            },
        });

        const alert = screen
            .getAllByRole('alert')
            .find((element) =>
                element.textContent?.includes('Pilih penerima pesan WhatsApp'),
            );

        expect(alert?.getAttribute('data-variant')).toBe('danger');
    });

    it('Esc menutup dialog', () => {
        renderDialog(APPROVE);

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});

describe('WhatsappSendDialog — ubah jam sesi (D-847, D-850)', () => {
    it('judul menyebut jumlah pasien, tombol "Kembali" dan "Simpan perubahan", kotak centang per pasien', () => {
        renderDialog(
            sessionTarget(recipientsState('ready', [SITI, BUDI, JOKO])),
        );

        expect(
            screen.getByRole('heading', {
                name: 'Beri tahu 3 pasien tentang perubahan jam sesi?',
            }),
        ).not.toBeNull();
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
        expect(confirmButton('Simpan perubahan')).not.toBeNull();
        expect(screen.getAllByRole('checkbox')).toHaveLength(3);
    });

    it('"Alasan (opsional)" maksimal 255 dengan petunjuk WhatsApp terhubung lewat aria-describedby saat Kirim', () => {
        renderDialog(sessionTarget(recipientsState('ready', [SITI])));

        const reason = screen.getByLabelText('Alasan (opsional)');

        expect(reason.getAttribute('maxlength')).toBe('255');
        expect(reason.hasAttribute('required')).toBe(false);
        expect(reason.getAttribute('aria-describedby')).toBe(
            'whatsapp_reason-whatsapp-hint',
        );
        expect(
            document.getElementById('whatsapp_reason-whatsapp-hint')
                ?.textContent,
        ).toBe(
            'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.',
        );
    });

    it('tanpa penerima bernomor petunjuk tidak tampil', () => {
        renderDialog(sessionTarget(recipientsState('ready', [JOKO])));

        expect(
            screen.queryByText(
                'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.',
            ),
        ).toBeNull();
    });

    it('mengirim field banyak pasien beserta alasan; Jangan kirim hanya `whatsapp_send=false`', () => {
        renderDialog(sessionTarget(recipientsState('ready', [SITI, BUDI])));

        fireEvent.change(screen.getByLabelText('Alasan (opsional)'), {
            target: { value: ' Dokter ada rapat ' },
        });
        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Kirim ke Siti Aminah' }),
        );
        fireEvent.click(confirmButton('Simpan perubahan'));

        expect(onConfirm).toHaveBeenLastCalledWith({
            whatsapp_send: true,
            whatsapp_excluded_ids: [11],
            whatsapp_recipients: { 12: 'member_and_account' },
            whatsapp_reason: 'Dokter ada rapat',
        });

        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));

        expect(screen.queryByLabelText('Alasan (opsional)')).toBeNull();

        fireEvent.click(confirmButton('Simpan perubahan'));

        expect(onConfirm).toHaveBeenLastCalledWith({ whatsapp_send: false });
    });

    it('galat pratinjau dengan Kirim = "Simpan perubahan" nonaktif', () => {
        renderDialog(sessionTarget(recipientsState('error')));

        expect(confirmButton('Simpan perubahan').hasAttribute('disabled')).toBe(
            true,
        );
    });

    it('galat `whatsapp_reason` di bawah kolom: urutan aria-describedby galat lalu petunjuk', () => {
        renderDialog(sessionTarget(recipientsState('ready', [SITI])), {
            errors: { whatsapp_reason: 'Alasan maksimal 255 karakter.' },
        });

        expect(
            screen
                .getByLabelText('Alasan (opsional)')
                .getAttribute('aria-describedby'),
        ).toBe('whatsapp_reason-error whatsapp_reason-whatsapp-hint');
        expect(screen.queryByTestId('whatsapp-send-error')).toBeNull();
    });
});

// Sumber: spec tukang 4 §3.2 (D-857): judul "Beri tahu {N} pasien tentang pembatalan sesi?", tombol utama "Simpan perubahan", Alasan
// (opsional) maksimal 255 dengan petunjuk WhatsApp hanya saat Kirim (D-845), mode banyak pasien sama dengan jalur ubah jam.
describe('WhatsappSendDialog — batalkan sesi (D-857)', () => {
    it('judul menyebut jumlah pasien tentang pembatalan sesi, fokus awal "Kembali", satu tombol utama "Simpan perubahan", kotak centang per pasien', () => {
        renderDialog(
            sessionTarget(
                recipientsState('ready', [SITI, BUDI, JOKO]),
                'cancel',
            ),
        );

        expect(
            screen.getByRole('heading', {
                name: 'Beri tahu 3 pasien tentang pembatalan sesi?',
            }),
        ).not.toBeNull();
        expect(
            screen.queryByRole('heading', { name: /perubahan jam sesi/ }),
        ).toBeNull();
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
        expect(
            screen
                .getAllByRole('button')
                .filter(
                    (button) =>
                        button.getAttribute('data-variant') === 'default',
                ),
        ).toHaveLength(1);
        expect(confirmButton('Simpan perubahan')).not.toBeNull();
        expect(screen.getAllByRole('checkbox')).toHaveLength(3);
    });

    it('"Alasan (opsional)" maksimal 255 dengan petunjuk WhatsApp hanya saat Kirim terpilih dan ada nomor', () => {
        renderDialog(sessionTarget(recipientsState('ready', [SITI]), 'cancel'));

        const reason = screen.getByLabelText('Alasan (opsional)');

        expect(reason.getAttribute('maxlength')).toBe('255');
        expect(reason.hasAttribute('required')).toBe(false);
        expect(
            document.getElementById('whatsapp_reason-whatsapp-hint')
                ?.textContent,
        ).toBe(
            'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.',
        );

        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));

        expect(screen.queryByLabelText('Alasan (opsional)')).toBeNull();
        expect(
            document.getElementById('whatsapp_reason-whatsapp-hint'),
        ).toBeNull();
    });

    it('mengirim field banyak pasien beserta alasan; galat pratinjau dengan Kirim menonaktifkan "Simpan perubahan"', () => {
        renderDialog(
            sessionTarget(recipientsState('ready', [SITI, BUDI]), 'cancel'),
        );

        fireEvent.change(screen.getByLabelText('Alasan (opsional)'), {
            target: { value: ' Dokter berhalangan hadir ' },
        });
        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Kirim ke Siti Aminah' }),
        );
        fireEvent.click(confirmButton('Simpan perubahan'));

        expect(onConfirm).toHaveBeenLastCalledWith({
            whatsapp_send: true,
            whatsapp_excluded_ids: [11],
            whatsapp_recipients: { 12: 'member_and_account' },
            whatsapp_reason: 'Dokter berhalangan hadir',
        });

        cleanup();
        renderDialog(sessionTarget(recipientsState('error'), 'cancel'));

        expect(confirmButton('Simpan perubahan').hasAttribute('disabled')).toBe(
            true,
        );
    });
});
