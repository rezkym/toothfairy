import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    INITIAL_WHATSAPP_SEND,
    showsWhatsappReasonHint,
    toWhatsappFields,
    useWhatsappSend,
    WHATSAPP_REASON_HINT,
    whatsappBlocksSubmit,
    WhatsappSendChoice,
} from '@/components/whatsapp/whatsapp-send-choice';
import type { WhatsappSendMode } from '@/components/whatsapp/whatsapp-send-choice';
import {
    ANI,
    BUDI,
    JOKO,
    recipientsState,
    SITI,
} from '@/test-support/whatsapp/whatsapp-test-fixtures';
import type { WhatsappRecipientsState } from '@/hooks/use-whatsapp-recipients';

// Sumber harapan: domains/09-notifications/spec.md §4.4 butir 3 (pop-up: bawaan Kirim, nama dan nomor tujuan, pilihan penerima
// anggota ber-HP, banyak pasien dengan pengecualian), domains/09-notifications/ui.md §3.3 dan §4 (D-845, D-847), keputusan user
// §10 dan G-5 (nomor utuh berformat lokal), D-848 (bawaan "Anggota dan akun induk"), keputusan mandor P5 (nomor yang tidak
// dikirimi tidak tampil), domains/03-schedule-sessions/ui.md §4 D-645 ("Nomor HP belum ada."), design/04-components/01-buttons-forms.md §2.

afterEach(cleanup);

function Harness({
    mode,
    state,
}: {
    mode: WhatsappSendMode;
    state: WhatsappRecipientsState;
}) {
    const choice = useWhatsappSend(mode, state);

    return (
        <>
            <WhatsappSendChoice choice={choice} />
            <output data-testid="fields">
                {JSON.stringify(choice.fields())}
            </output>
            <output data-testid="hint">{String(choice.showsReasonHint)}</output>
            <output data-testid="blocks">{String(choice.blocksSubmit)}</output>
        </>
    );
}

function renderChoice(
    mode: WhatsappSendMode,
    state: WhatsappRecipientsState = recipientsState('ready', [SITI]),
) {
    return render(<Harness mode={mode} state={state} />);
}

function fields(): Record<string, unknown> {
    return JSON.parse(screen.getByTestId('fields').textContent ?? '{}');
}

describe('WhatsappSendChoice (D-847)', () => {
    it('fieldset bernama "Pesan WhatsApp ke pasien"; Kirim/Jangan kirim bernama sama dan Kirim terpilih bawaan', () => {
        renderChoice('single');

        expect(
            screen.getByRole('group', { name: 'Pesan WhatsApp ke pasien' }),
        ).not.toBeNull();
        expect(
            screen.getByRole('radiogroup', {
                name: 'Pesan WhatsApp ke pasien',
            }),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('radio', { name: 'Kirim' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen
                .getByRole('radio', { name: 'Jangan kirim' })
                .getAttribute('aria-checked'),
        ).toBe('false');
    });

    it('menekan Kirim lagi tidak mengosongkan pilihan', () => {
        renderChoice('single');

        fireEvent.click(screen.getByRole('radio', { name: 'Kirim' }));

        expect(
            screen
                .getByRole('radio', { name: 'Kirim' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(fields()).toEqual({ whatsapp_send: true });
    });

    it('nomor utuh berformat lokal; pasien tanpa akun tanpa label peran', () => {
        renderChoice('single');

        expect(screen.getByText('Siti Aminah · 0812 3456 7890')).not.toBeNull();
        expect(screen.queryByText(/6281234567890/)).toBeNull();
    });

    it('anggota ber-HP: nomor anggota dan nomor akun induk berlabel peran, bawaan "Anggota dan akun induk" (D-848)', () => {
        renderChoice('single', recipientsState('ready', [BUDI]));

        expect(
            screen.getByText(
                'Budi Santoso · 0812 3456 7890 (anggota) · 0812 9999 0000 (akun Siti Aminah)',
            ),
        ).not.toBeNull();
        expect(
            screen.getByRole('radiogroup', {
                name: 'Penerima untuk Budi Santoso',
            }),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('radio', { name: 'Anggota dan akun induk' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(fields()).toEqual({
            whatsapp_send: true,
            whatsapp_recipient: 'member_and_account',
        });
    });

    it('"Anggota saja": nomor akun induk dan labelnya tidak tampil, field `member` (keputusan mandor P5)', () => {
        renderChoice('single', recipientsState('ready', [BUDI]));

        fireEvent.click(screen.getByRole('radio', { name: 'Anggota saja' }));

        expect(
            screen.getByText('Budi Santoso · 0812 3456 7890 (anggota)'),
        ).not.toBeNull();
        expect(screen.queryByText(/akun Siti Aminah/)).toBeNull();
        expect(fields()).toEqual({
            whatsapp_send: true,
            whatsapp_recipient: 'member',
        });
    });

    it('anggota tanpa HP: nomor akun induk dengan label akun, tanpa pilihan penerima', () => {
        renderChoice('single', recipientsState('ready', [ANI]));

        expect(
            screen.getByText(
                "Ani Nur'aini · 0812 9999 0000 (akun Siti Aminah)",
            ),
        ).not.toBeNull();
        expect(screen.queryByText(/Penerima untuk/)).toBeNull();
        expect(fields()).toEqual({ whatsapp_send: true });
    });

    it('pasien tanpa nomor: nama saja dengan "Nomor HP belum ada." dan tanpa petunjuk Alasan', () => {
        renderChoice('single', recipientsState('ready', [JOKO]));

        expect(screen.getByText('Joko Susilo')).not.toBeNull();
        expect(screen.getByText('Nomor HP belum ada.')).not.toBeNull();
        expect(screen.getByTestId('hint').textContent).toBe('false');
        // Kirim tetap dapat dipilih (§6 spec tukang).
        expect(
            screen
                .getByRole('radio', { name: 'Kirim' })
                .getAttribute('aria-checked'),
        ).toBe('true');
    });

    it('"Jangan kirim" menyembunyikan pilihan penerima dan mengirim `whatsapp_send=false`', () => {
        renderChoice('single', recipientsState('ready', [BUDI]));

        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));

        expect(screen.queryByText('Penerima untuk Budi Santoso')).toBeNull();
        expect(fields()).toEqual({ whatsapp_send: false });
        expect(screen.getByTestId('hint').textContent).toBe('false');
    });

    it('mode banyak: kotak "Kirim ke {nama}" tercentang bawaan, nonaktif tanpa nomor, semuanya nonaktif saat Jangan kirim', () => {
        renderChoice('many', recipientsState('ready', [SITI, BUDI, JOKO]));

        const siti = screen.getByRole('checkbox', {
            name: 'Kirim ke Siti Aminah',
        });
        const joko = screen.getByRole('checkbox', {
            name: 'Kirim ke Joko Susilo',
        });

        expect(siti.getAttribute('aria-checked')).toBe('true');
        expect(siti.hasAttribute('disabled')).toBe(false);
        expect(joko.hasAttribute('disabled')).toBe(true);
        expect(joko.getAttribute('aria-describedby')).not.toBeNull();
        expect(
            document.getElementById(joko.getAttribute('aria-describedby') ?? '')
                ?.textContent,
        ).toBe('Nomor HP belum ada.');

        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));

        for (const box of screen.getAllByRole('checkbox')) {
            expect(box.hasAttribute('disabled')).toBe(true);
        }
    });

    it.each([
        ['tanpa nomor', 'Joko Susilo'],
        ['Jangan kirim', 'Siti Aminah'],
    ])('mode banyak: kotak dan nama tetap terbaca saat %s', (state, name) => {
        renderChoice('many', recipientsState('ready', [SITI, JOKO]));

        if (state === 'Jangan kirim') {
            fireEvent.click(screen.getByRole('radio', { name: state }));
        }

        const box = screen.getByRole('checkbox', { name: `Kirim ke ${name}` });
        const label = document.querySelector(`label[for="${box.id}"]`);

        expect(box.hasAttribute('disabled')).toBe(true);
        expect(box.classList).toContain('disabled:opacity-100');
        expect(box.classList).not.toContain('disabled:opacity-50');
        expect(box.classList).toContain(
            'data-[state=checked]:bg-muted-foreground',
        );
        expect(box.classList).toContain(
            'data-[state=checked]:border-muted-foreground',
        );
        expect(label?.classList).toContain('peer-disabled:opacity-100');
        expect(label?.classList).not.toContain('peer-disabled:opacity-50');
    });

    it('mode banyak: menghapus centang mengecualikan id; anggota ber-HP mengirim pilihan per id', () => {
        renderChoice('many', recipientsState('ready', [SITI, BUDI]));

        expect(fields()).toEqual({
            whatsapp_send: true,
            whatsapp_excluded_ids: [],
            whatsapp_recipients: { 12: 'member_and_account' },
        });

        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Kirim ke Siti Aminah' }),
        );

        expect(fields()).toEqual({
            whatsapp_send: true,
            whatsapp_excluded_ids: [11],
            whatsapp_recipients: { 12: 'member_and_account' },
        });
    });

    it('mode banyak dengan satu pasien berperilaku sama', () => {
        renderChoice('many', recipientsState('ready', [SITI]));

        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Kirim ke Siti Aminah' }),
        );

        expect(fields()).toEqual({
            whatsapp_send: true,
            whatsapp_excluded_ids: [11],
            whatsapp_recipients: {},
        });
        expect(screen.getByTestId('hint').textContent).toBe('false');
    });

    it('memuat: kerangka dengan teks tersembunyi; tombol simpan pemanggil tertahan hanya saat Kirim', () => {
        renderChoice('single', recipientsState('loading'));

        expect(screen.getByText('Memuat penerima WhatsApp')).not.toBeNull();
        expect(
            screen.getByText('Memuat penerima WhatsApp').className,
        ).toContain('sr-only');
        expect(screen.getByTestId('blocks').textContent).toBe('true');

        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));

        expect(screen.getByTestId('blocks').textContent).toBe('false');
    });

    it('galat: alert danger "Gagal memuat penerima WhatsApp." dengan "Coba lagi" yang memuat ulang', () => {
        const reload = vi.fn();
        renderChoice('single', recipientsState('error', [], reload));

        const alert = screen.getByRole('alert');

        expect(alert.getAttribute('data-variant')).toBe('danger');
        expect(alert.textContent).toContain('Gagal memuat penerima WhatsApp.');
        expect(screen.getByTestId('blocks').textContent).toBe('true');

        fireEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));

        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('nama panjang dan berapostrof membungkus, tidak dipotong', () => {
        const longName =
            'Raden Ajeng Siti Nurhaliza binti Muhammad Abdurrahman';
        renderChoice(
            'many',
            recipientsState('ready', [{ ...ANI, patient_name: longName }]),
        );

        const line = screen.getByText(new RegExp(longName));

        expect(line.className).toContain('break-words');
        expect(line.className).not.toContain('truncate');
    });
});

describe('fungsi bantu pop-up (D-845, D-847)', () => {
    const ready = recipientsState('ready', [SITI, JOKO]);

    it('teks petunjuk Alasan persis domains/09-notifications/ui.md §4', () => {
        expect(WHATSAPP_REASON_HINT).toBe(
            'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.',
        );
    });

    it('petunjuk hanya bila Kirim dan sedikitnya satu penerima bernomor yang tidak dikecualikan', () => {
        expect(showsWhatsappReasonHint(INITIAL_WHATSAPP_SEND, ready)).toBe(
            true,
        );
        expect(
            showsWhatsappReasonHint(
                { ...INITIAL_WHATSAPP_SEND, send: false },
                ready,
            ),
        ).toBe(false);
        expect(
            showsWhatsappReasonHint(
                { ...INITIAL_WHATSAPP_SEND, excludedIds: [11] },
                ready,
            ),
        ).toBe(false);
        expect(
            showsWhatsappReasonHint(
                INITIAL_WHATSAPP_SEND,
                recipientsState('loading'),
            ),
        ).toBe(false);
    });

    it('tombol simpan tertahan saat memuat atau galat hanya bila Kirim', () => {
        expect(
            whatsappBlocksSubmit(
                INITIAL_WHATSAPP_SEND,
                recipientsState('error'),
            ),
        ).toBe(true);
        expect(
            whatsappBlocksSubmit(
                { ...INITIAL_WHATSAPP_SEND, send: false },
                recipientsState('loading'),
            ),
        ).toBe(false);
        expect(whatsappBlocksSubmit(INITIAL_WHATSAPP_SEND, ready)).toBe(false);
    });

    it('toWhatsappFields mode satu dan banyak', () => {
        expect(
            toWhatsappFields(INITIAL_WHATSAPP_SEND, 'single', [SITI]),
        ).toEqual({ whatsapp_send: true });
        expect(
            toWhatsappFields(
                { ...INITIAL_WHATSAPP_SEND, recipients: { 12: 'member' } },
                'single',
                [BUDI],
            ),
        ).toEqual({ whatsapp_send: true, whatsapp_recipient: 'member' });
        expect(
            toWhatsappFields(
                { send: true, excludedIds: [12], recipients: {} },
                'many',
                [SITI, BUDI],
            ),
        ).toEqual({
            whatsapp_send: true,
            whatsapp_excluded_ids: [12],
            whatsapp_recipients: {},
        });
        expect(
            toWhatsappFields(
                { ...INITIAL_WHATSAPP_SEND, send: false },
                'many',
                [SITI, BUDI],
            ),
        ).toEqual({ whatsapp_send: false });
    });
});
