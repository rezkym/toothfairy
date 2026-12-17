import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type {
    QueueDelayForm,
    QueueSessionDelay,
} from '@/components/queue/queue-options';
import { SessionDelayDialog } from '@/components/queue/session-delay-dialog';
import type { SessionDelayTarget } from '@/components/queue/session-delay-dialog';

const put = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { put } }));

// Harapan dari domains/05-queue/ui.md §2 dan §4 (dialog Pasang/Ubah jadwal mundur), D-715 (05-queue/spec.md §7: isian, teks, fokus, kotak centang),
// domains/03-schedule-sessions/spec.md §Jadwal mundur (menit bilangan bulat, alasan dari tiga pilihan, catatan wajib hanya untuk "Lainnya" maks 255,
// "Terapkan juga ke sesi berikutnya"), domains/05-queue/backend.md §5 (`delayForm`) dan §7 (PUT staff.queue.delay.update; galat 422 `minutes`, `reason`, `note`,
// `status`; toast sukses dari flash server), design/04-components/01-buttons-forms.md §3 sampai §5 (isian, Select, kotak centang, galat di bawah isian +
// aria-describedby galat lalu bantuan + fokus ke galat pertama), design/04-components/05-overlays-feedback.md §1 dan §7 dan design/05-ux-writing.md §4
// (petunjuk privasi baku "Jangan menulis NIK, alamat, atau data medis.").
const onOpenChange = vi.fn();
const onSaved = vi.fn();

const FORM: QueueDelayForm = { max_minutes: 180, has_following_sessions: true };
const NEW_TARGET: SessionDelayTarget = {
    sessionId: 5,
    doctorName: 'drg. Rina Wijaya',
    form: FORM,
    initial: null,
};
const EXISTING: QueueSessionDelay = {
    minutes: 40,
    reason: 'doctor_late',
    reason_label: 'Dokter terlambat datang',
    note: null,
    set_by_name: 'Rina Petugas',
    set_at: '2036-11-10T02:40:00.000000Z',
};

beforeEach(() => {
    // Radix Select dan Checkbox di jsdom.
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    Element.prototype.scrollIntoView = vi.fn();
    Element.prototype.hasPointerCapture = vi.fn(() => false);
    Element.prototype.releasePointerCapture = vi.fn();
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    put.mockReset();
    onOpenChange.mockReset();
    onSaved.mockReset();
});

function renderDialog(target: SessionDelayTarget = NEW_TARGET) {
    return render(
        <SessionDelayDialog
            target={target}
            open
            onOpenChange={onOpenChange}
            onSaved={onSaved}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function minutesInput(): HTMLInputElement {
    return screen.getByLabelText('Mundur (menit)') as HTMLInputElement;
}

function reasonTrigger(): HTMLElement {
    return screen.getByLabelText('Alasan');
}

async function chooseReason(label: string) {
    fireEvent.keyDown(reasonTrigger(), { key: 'Enter' });
    fireEvent.click(await screen.findByRole('option', { name: label }));
}

function save() {
    fireEvent.click(screen.getByRole('button', { name: /Simpan/ }));
}

function lastOptions() {
    return put.mock.calls[put.mock.calls.length - 1][2];
}

const PRIVACY =
    'Wajib diisi, hanya dilihat petugas. Jangan menulis NIK, alamat, atau data medis.';

describe('SessionDelayDialog — isi (domains/05-queue/ui.md §4, D-715)', () => {
    it('Pasang: judul, penjelasan, tiga isian dengan label, "Kembali" outline dan "Simpan" utama', () => {
        renderDialog();

        expect(screen.getByText('Pasang jadwal mundur')).not.toBeNull();
        expect(
            screen.getByText(
                'Pasien di sesi ini melihat perkiraan menitnya, tanpa alasan.',
            ),
        ).not.toBeNull();
        expect(minutesInput()).not.toBeNull();
        expect(reasonTrigger()).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Kembali' })
                .getAttribute('data-variant'),
        ).toBe('outline');
        expect(
            screen
                .getByRole('button', { name: 'Simpan' })
                .getAttribute('data-variant'),
        ).toBe('default');
    });

    it('Ubah: judul "Ubah jadwal mundur" dan isian terisi dari tanda yang aktif', () => {
        renderDialog({ ...NEW_TARGET, initial: EXISTING });

        expect(screen.getByText('Ubah jadwal mundur')).not.toBeNull();
        expect(minutesInput().value).toBe('40');
        expect(reasonTrigger().textContent).toContain(
            'Dokter terlambat datang',
        );
    });

    it('Ubah dengan alasan Lainnya: catatan terisi dari tanda yang aktif', () => {
        renderDialog({
            ...NEW_TARGET,
            initial: {
                ...EXISTING,
                reason: 'other',
                reason_label: 'Lainnya',
                note: 'Genset mati',
            },
        });

        expect(
            (screen.getByLabelText('Catatan') as HTMLTextAreaElement).value,
        ).toBe('Genset mati');
    });

    it('isian "Mundur (menit)": angka, tanpa isi awal saat memasang, bantuan memuat batas dari server dan tertaut lewat aria-describedby', () => {
        renderDialog();

        const input = minutesInput();

        expect(input.value).toBe('');
        expect(input.getAttribute('inputmode')).toBe('numeric');
        expect(input.getAttribute('autocomplete')).toBe('off');
        expect(input.className).toContain('tabular-nums');
        expect(input.getAttribute('aria-describedby')).toBe('minutes-help');
        expect(document.getElementById('minutes-help')?.textContent).toBe(
            'Maksimal 180 menit, sepanjang jam praktik hari itu.',
        );
    });

    it('batas menit mengikuti max_minutes dari server', () => {
        renderDialog({
            ...NEW_TARGET,
            form: { max_minutes: 90, has_following_sessions: false },
        });

        expect(document.getElementById('minutes-help')?.textContent).toBe(
            'Maksimal 90 menit, sepanjang jam praktik hari itu.',
        );
    });

    it('fokus awal di isian "Mundur (menit)"', async () => {
        renderDialog();

        await vi.waitFor(() =>
            expect(document.activeElement).toBe(minutesInput()),
        );
    });

    it('"Alasan" tanpa pilihan awal saat memasang; tiga pilihan berurutan', async () => {
        renderDialog();

        expect(reasonTrigger().textContent).toContain('Pilih alasan');

        fireEvent.keyDown(reasonTrigger(), { key: 'Enter' });

        expect(
            (await screen.findAllByRole('option')).map(
                (option) => option.textContent,
            ),
        ).toEqual([
            'Dokter terlambat datang',
            'Pasien sebelumnya lama',
            'Lainnya',
        ]);
    });
});

describe('SessionDelayDialog — catatan hanya untuk "Lainnya" (spec 03 §Jadwal mundur, D-715)', () => {
    it('catatan tidak ada sebelum "Lainnya" dipilih; sesudahnya tampil dengan batas 255 dan petunjuk privasi baku tertaut', async () => {
        renderDialog();

        expect(screen.queryByLabelText('Catatan')).toBeNull();

        await chooseReason('Dokter terlambat datang');
        expect(screen.queryByLabelText('Catatan')).toBeNull();

        await chooseReason('Lainnya');

        const note = screen.getByLabelText('Catatan') as HTMLTextAreaElement;

        expect(note.maxLength).toBe(255);
        expect(note.getAttribute('aria-describedby')).toBe('note-help');
        expect(document.getElementById('note-help')?.textContent).toBe(PRIVACY);
    });

    it('beralih dari "Lainnya" ke alasan lain menyembunyikan catatan dan tidak mengirimnya', async () => {
        renderDialog();
        fireEvent.change(minutesInput(), { target: { value: '30' } });
        await chooseReason('Lainnya');
        fireEvent.change(screen.getByLabelText('Catatan'), {
            target: { value: 'Genset mati' },
        });
        await chooseReason('Pasien sebelumnya lama');

        expect(screen.queryByLabelText('Catatan')).toBeNull();

        save();

        expect(put.mock.calls[0][1]).toEqual({
            minutes: '30',
            reason: 'previous_patient_long',
            apply_to_following: false,
        });
    });
});

describe('SessionDelayDialog — sesi berikutnya (D-715)', () => {
    it('kotak centang "Terapkan juga ke sesi berikutnya {dokter} hari ini" tampil bila ada sesi berikutnya, awal tidak tercentang, baris min-h-11 dan kotak size-5', () => {
        renderDialog();

        const box = screen.getByRole('checkbox', {
            name: 'Terapkan juga ke sesi berikutnya drg. Rina Wijaya hari ini',
        });

        expect(box.getAttribute('aria-checked')).toBe('false');
        expect(box.className).toContain('size-5');
        expect(box.parentElement?.className).toContain('min-h-11');
    });

    it('tidak tercentang awal juga saat mengubah tanda yang sudah ada', () => {
        renderDialog({ ...NEW_TARGET, initial: EXISTING });

        expect(screen.getByRole('checkbox').getAttribute('aria-checked')).toBe(
            'false',
        );
    });

    it('tanpa sesi berikutnya hari ini kotak centang tidak ada', () => {
        renderDialog({
            ...NEW_TARGET,
            form: { max_minutes: 180, has_following_sessions: false },
        });

        expect(screen.queryByRole('checkbox')).toBeNull();
    });
});

describe('SessionDelayDialog — mengirim (domains/05-queue/backend.md §7, D-715)', () => {
    it('"Kembali" menutup dialog tanpa mengirim apa pun', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(put).not.toHaveBeenCalled();
    });

    it('PUT /staff/queue/{id}/delay dengan menit apa adanya (teks), alasan, dan apply_to_following boolean; preserveScroll', () => {
        renderDialog();
        fireEvent.change(minutesInput(), { target: { value: '40' } });
        fireEvent.keyDown(reasonTrigger(), { key: 'Enter' });
        fireEvent.click(
            screen.getByRole('option', { name: 'Dokter terlambat datang' }),
        );
        fireEvent.click(screen.getByRole('checkbox'));
        save();

        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][0]).toBe('/staff/queue/5/delay');
        expect(put.mock.calls[0][1]).toEqual({
            minutes: '40',
            reason: 'doctor_late',
            apply_to_following: true,
        });
        expect(put.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('"Lainnya" mengirim catatan', async () => {
        renderDialog();
        fireEvent.change(minutesInput(), { target: { value: '15' } });
        await chooseReason('Lainnya');
        fireEvent.change(screen.getByLabelText('Catatan'), {
            target: { value: 'Genset mati' },
        });
        save();

        expect(put.mock.calls[0][1]).toEqual({
            minutes: '15',
            reason: 'other',
            note: 'Genset mati',
            apply_to_following: false,
        });
    });

    it('batas menit tidak dihitung ulang di klien: isian kosong atau melewati batas tetap dikirim, server yang menolak', () => {
        renderDialog();
        fireEvent.change(minutesInput(), { target: { value: '9999' } });
        save();

        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][1]).toMatchObject({ minutes: '9999' });
    });

    it('Ubah mengirim nilai yang diubah dari isian awal', () => {
        renderDialog({ ...NEW_TARGET, initial: EXISTING });
        fireEvent.change(minutesInput(), { target: { value: '55' } });
        save();

        expect(put.mock.calls[0][1]).toEqual({
            minutes: '55',
            reason: 'doctor_late',
            apply_to_following: false,
        });
    });

    it('memproses: "Simpan" nonaktif; sukses memberi tahu onSaved dan menutup dialog', () => {
        renderDialog();
        save();
        const options = lastOptions();

        act(() => {
            options.onStart();
        });
        expect(
            (
                screen.getByRole('button', {
                    name: /Simpan/,
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        expect(onSaved).toHaveBeenCalledTimes(1);
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});

describe('SessionDelayDialog — galat 422 (design/04-components/01-buttons-forms.md §5, backend.md §7)', () => {
    function fail(errors: Record<string, string>) {
        save();

        const options = lastOptions();

        act(() => {
            options.onStart();
            options.onError(errors);
            options.onFinish();
        });
    }

    it('galat minutes: di bawah isian, aria-invalid, aria-describedby galat lalu bantuan, fokus ke isian, dialog tetap terbuka', () => {
        renderDialog();
        fail({
            minutes:
                'Jadwal mundur maksimal 180 menit, sepanjang jam praktik hari itu.',
        });

        expect(document.getElementById('minutes-error')?.textContent).toBe(
            'Jadwal mundur maksimal 180 menit, sepanjang jam praktik hari itu.',
        );
        expect(minutesInput().getAttribute('aria-invalid')).toBe('true');
        expect(minutesInput().getAttribute('aria-describedby')).toBe(
            'minutes-error minutes-help',
        );
        expect(document.activeElement).toBe(minutesInput());
        expect(onOpenChange).not.toHaveBeenCalled();
        expect(onSaved).not.toHaveBeenCalled();
        expect(
            document.querySelector('[data-test="session-delay-error"]'),
        ).toBeNull();
    });

    it('galat reason: di bawah pilihan alasan, fokus ke pilihan itu', () => {
        renderDialog();
        fail({ reason: 'Pilih alasan jadwal mundur.' });

        expect(document.getElementById('reason-error')?.textContent).toBe(
            'Pilih alasan jadwal mundur.',
        );
        expect(reasonTrigger().getAttribute('aria-invalid')).toBe('true');
        expect(document.activeElement).toBe(reasonTrigger());
    });

    it('galat note: di bawah catatan, aria-describedby galat lalu petunjuk privasi, fokus ke catatan', async () => {
        renderDialog();
        await chooseReason('Lainnya');
        fail({ note: 'Catatan wajib diisi bila alasannya Lainnya.' });

        const note = screen.getByLabelText('Catatan');

        expect(document.getElementById('note-error')?.textContent).toBe(
            'Catatan wajib diisi bila alasannya Lainnya.',
        );
        expect(note.getAttribute('aria-invalid')).toBe('true');
        expect(note.getAttribute('aria-describedby')).toBe(
            'note-error note-help',
        );
        expect(document.activeElement).toBe(note);
    });

    it('beberapa galat sekaligus: fokus ke isian pertama menurut urutan tampilan', () => {
        renderDialog();
        fail({
            reason: 'Pilih alasan jadwal mundur.',
            minutes:
                'Jadwal mundur diisi dengan bilangan bulat, sedikitnya 1 menit.',
        });

        expect(document.activeElement).toBe(minutesInput());
    });

    it('galat bisnis status: alert danger di dalam dialog, bukan di bawah isian', () => {
        renderDialog();
        fail({ status: 'Jadwal mundur hanya dapat dipasang pada hari sesi.' });

        const alert = screen.getByRole('alert');

        expect(alert.getAttribute('data-test')).toBe('session-delay-error');
        expect(alert.textContent).toContain(
            'Jadwal mundur hanya dapat dipasang pada hari sesi.',
        );
        expect(screen.getByRole('dialog').contains(alert)).toBe(true);
        expect(minutesInput().getAttribute('aria-invalid')).toBeNull();
        expect(onOpenChange).not.toHaveBeenCalled();
    });
});

describe('SessionDelayDialog — props baru saat dialog terbuka (design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis, D-715)', () => {
    it('target baru (mis. dari polling) tidak mengganti isian yang sedang diedit', () => {
        const view = renderDialog({ ...NEW_TARGET, initial: EXISTING });

        fireEvent.change(minutesInput(), { target: { value: '55' } });

        view.rerender(
            <SessionDelayDialog
                target={{
                    ...NEW_TARGET,
                    form: { max_minutes: 240, has_following_sessions: false },
                    initial: {
                        ...EXISTING,
                        minutes: 90,
                        reason: 'other',
                        note: 'Ban bocor',
                    },
                }}
                open
                onOpenChange={onOpenChange}
                onSaved={onSaved}
                onCloseAutoFocus={() => {}}
            />,
        );

        expect(minutesInput().value).toBe('55');
        expect(reasonTrigger().textContent).toContain(
            'Dokter terlambat datang',
        );
        expect(screen.queryByLabelText('Catatan')).toBeNull();
    });
});
