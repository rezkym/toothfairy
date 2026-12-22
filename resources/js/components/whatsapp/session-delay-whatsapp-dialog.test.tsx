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

import { SessionDelayWhatsappDialog } from '@/components/whatsapp/session-delay-whatsapp-dialog';
import type { SessionDelayWhatsappTarget } from '@/components/whatsapp/session-delay-whatsapp-dialog';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan dari domains/09-notifications/spec.md §4.11 butir 1–6 dan ui.md §3.3 (pop-up pemberitahuan jadwal mundur), keputusan user 18 Des 2026
// (hanya jumlah N dan pilihan kirim atau tidak), D-938 (fokus awal di judul, klik di luar tidak menutup, Esc dan × berarti tidak mengirim, gagal tetap
// terbuka) dan D-939 (teks petugas), domains/05-queue/backend.md §5 (flash `delayWhatsapp`) dan §7 (POST staff.queue.delay.whatsapp, galat 422 `status`),
// design/04-components/05-overlays-feedback.md §1 (anatomi dialog, memproses, galat bisnis di dalam dialog) dan §7.
const onOpenChange = vi.fn();
const onCloseAutoFocus = vi.fn();

const TARGET: SessionDelayWhatsappTarget = {
    sessionId: 5,
    historyIds: [11, 12],
    recipientCount: 4,
};
const TITLE = 'Kirim pemberitahuan ke 4 pasien yang belum dilayani?';
const FAILED = 'Gagal mengirim pemberitahuan. Periksa koneksi lalu coba lagi.';
const STALE =
    'Jadwal mundur sudah diubah atau tidak aktif lagi, jadi pemberitahuan ini tidak dikirim.';

type PostOptions = {
    onStart: () => void;
    onSuccess: () => void;
    onError: (errors: Record<string, string>) => void;
    onNetworkError: () => unknown;
    onHttpException: () => unknown;
    onFinish: () => void;
};

beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    cleanup();
    post.mockReset();
    onOpenChange.mockReset();
    onCloseAutoFocus.mockReset();
    vi.unstubAllGlobals();
});

function open(target: SessionDelayWhatsappTarget | null = TARGET) {
    return render(
        <SessionDelayWhatsappDialog
            target={target}
            open={target !== null}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
        />,
    );
}

function byTest(id: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`);
}

function postOptions(): PostOptions {
    return post.mock.calls[0][2] as PostOptions;
}

describe('SessionDelayWhatsappDialog — isi', () => {
    it('judul persis dengan N dari server, kalimat akibat, dan dua tombol; tanpa daftar, kotak centang, isian, atau pilihan', () => {
        open();

        expect(byTest('session-delay-whatsapp-title')?.textContent).toBe(TITLE);
        expect(
            screen.getByText(
                'Pasien menerima perkiraan menit mundur lewat WhatsApp, tanpa alasan.',
            ),
        ).not.toBeNull();
        expect(byTest('session-delay-whatsapp-skip')?.textContent).toBe(
            'Jangan kirim',
        );
        expect(byTest('session-delay-whatsapp-send')?.textContent).toBe(
            'Kirim',
        );
        expect(screen.queryByRole('list')).toBeNull();
        expect(screen.queryByRole('checkbox')).toBeNull();
        expect(screen.queryByRole('textbox')).toBeNull();
        expect(screen.queryByRole('radio')).toBeNull();
        expect(screen.queryByRole('group')).toBeNull();
    });

    it('N = 1 tetap "1 pasien"', () => {
        open({ ...TARGET, historyIds: [11], recipientCount: 1 });

        expect(byTest('session-delay-whatsapp-title')?.textContent).toBe(
            'Kirim pemberitahuan ke 1 pasien yang belum dilayani?',
        );
    });

    it('atribut penanda: "Kirim" default, "Jangan kirim" outline', () => {
        open();

        expect(
            byTest('session-delay-whatsapp-send')?.getAttribute('data-variant'),
        ).toBe('default');
        expect(
            byTest('session-delay-whatsapp-skip')?.getAttribute('data-variant'),
        ).toBe('outline');
    });
});

describe('SessionDelayWhatsappDialog — fokus dan penutupan', () => {
    it('fokus awal di judul, bukan di tombol; Tab pertama mencapai sebuah tombol', async () => {
        open();

        const title = byTest('session-delay-whatsapp-title');

        await vi.waitFor(() => expect(document.activeElement).toBe(title));
        expect(title?.getAttribute('tabindex')).toBe('-1');
    });

    it('"Jangan kirim" menutup tanpa permintaan ke server', () => {
        open();

        fireEvent.click(byTest('session-delay-whatsapp-skip') as HTMLElement);

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(post).not.toHaveBeenCalled();
    });

    it('Esc menutup tanpa permintaan ke server', () => {
        open();

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(post).not.toHaveBeenCalled();
    });

    it('tombol × menutup tanpa permintaan ke server', () => {
        open();

        fireEvent.click(screen.getByRole('button', { name: 'Tutup' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(post).not.toHaveBeenCalled();
    });

    it('klik di luar pop-up tidak menutupnya', () => {
        open();

        fireEvent.pointerDown(document.body);
        fireEvent.pointerDown(
            document.querySelector('[data-slot="dialog-overlay"]') as Element,
        );

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(screen.getByRole('dialog')).not.toBeNull();
    });
});

describe('SessionDelayWhatsappDialog — Kirim', () => {
    it('"Kirim" memakai POST ke rute pemberitahuan jadwal mundur dengan history_ids persis', () => {
        open();

        fireEvent.click(byTest('session-delay-whatsapp-send') as HTMLElement);

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/queue/5/delay/whatsapp');
        expect(post.mock.calls[0][1]).toEqual({ history_ids: [11, 12] });
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('memproses: "Kirim" nonaktif dengan penanda memuat dan label tetap', () => {
        open();

        fireEvent.click(byTest('session-delay-whatsapp-send') as HTMLElement);
        act(() => postOptions().onStart());

        const send = byTest('session-delay-whatsapp-send') as HTMLButtonElement;

        expect(send.disabled).toBe(true);
        expect(send.querySelector('[role="status"]')).not.toBeNull();
        expect(send.textContent).toBe('Kirim');

        act(() => postOptions().onFinish());

        expect(send.disabled).toBe(false);
        expect(send.querySelector('[role="status"]')).toBeNull();
    });

    it('berhasil: pop-up menutup; toast datang dari flash server', () => {
        open();

        fireEvent.click(byTest('session-delay-whatsapp-send') as HTMLElement);
        act(() => postOptions().onSuccess());

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat 422: alert danger berisi teks server di dalam pop-up; pop-up tetap terbuka dan "Kirim" aktif lagi', () => {
        open();

        fireEvent.click(byTest('session-delay-whatsapp-send') as HTMLElement);
        act(() => {
            postOptions().onStart();
            postOptions().onError({ status: STALE });
            postOptions().onFinish();
        });

        const alert = byTest('session-delay-whatsapp-error');

        expect(alert?.textContent).toBe(STALE);
        expect(alert?.getAttribute('data-variant')).toBe('danger');
        expect(onOpenChange).not.toHaveBeenCalled();
        expect(
            (byTest('session-delay-whatsapp-send') as HTMLButtonElement)
                .disabled,
        ).toBe(false);
    });

    it.each([
        ['onNetworkError', (options: PostOptions) => options.onNetworkError()],
        [
            'onHttpException',
            (options: PostOptions) => options.onHttpException(),
        ],
    ])(
        '%s: alert danger "Gagal mengirim pemberitahuan…", pop-up tetap terbuka, dan mengembalikan false',
        (_name, run) => {
            open();

            fireEvent.click(
                byTest('session-delay-whatsapp-send') as HTMLElement,
            );

            let result: unknown;

            act(() => {
                result = run(postOptions());
            });

            expect(result).toBe(false);
            expect(byTest('session-delay-whatsapp-error')?.textContent).toBe(
                FAILED,
            );
            expect(
                byTest('session-delay-whatsapp-error')?.getAttribute(
                    'data-variant',
                ),
            ).toBe('danger');
            expect(onOpenChange).not.toHaveBeenCalled();
        },
    );

    it('percobaan ulang sesudah galat membersihkan alert lama saat mulai', () => {
        open();

        fireEvent.click(byTest('session-delay-whatsapp-send') as HTMLElement);
        act(() => {
            postOptions().onNetworkError();
        });

        expect(byTest('session-delay-whatsapp-error')).not.toBeNull();

        act(() => postOptions().onStart());

        expect(byTest('session-delay-whatsapp-error')).toBeNull();
    });
});

// Perbaikan temuan peninjau: judul berfokus memakai cincin token (design/06-accessibility.md §Fokus keyboard), fokus kembali ke judul sesudah Kirim gagal
// (judul sama dengan fokus awal, jadi Enter berulang tidak langsung mengirim lagi), dan selama Kirim berjalan pop-up tidak bisa ditutup (09-notifications/ui.md §3.3).
describe('SessionDelayWhatsappDialog — cincin fokus judul', () => {
    it('judul berfokus memakai cincin token dan tidak menumpuk tombol × (margin kanan untuk tombol ×)', () => {
        open();

        const classes = byTest('session-delay-whatsapp-title')?.className ?? '';

        for (const token of [
            'mr-6',
            'rounded-sm',
            'outline-hidden',
            'focus-visible:outline-2',
            'focus-visible:outline-offset-2',
            'focus-visible:outline-ring',
            'focus-visible:outline-solid',
        ]) {
            expect(classes).toContain(token);
        }
    });
});

describe('SessionDelayWhatsappDialog — fokus sesudah Kirim gagal', () => {
    it.each([
        [
            'onError',
            (options: PostOptions) => options.onError({ status: STALE }),
        ],
        ['onNetworkError', (options: PostOptions) => options.onNetworkError()],
        [
            'onHttpException',
            (options: PostOptions) => options.onHttpException(),
        ],
    ])('%s: sesudah memproses selesai, fokus di judul', async (_name, run) => {
        open();

        const send = byTest('session-delay-whatsapp-send') as HTMLButtonElement;

        send.focus();
        fireEvent.click(send);
        act(() => postOptions().onStart());
        act(() => {
            run(postOptions());
            postOptions().onFinish();
        });

        await vi.waitFor(() =>
            expect(document.activeElement).toBe(
                byTest('session-delay-whatsapp-title'),
            ),
        );
    });
});

describe('SessionDelayWhatsappDialog — selama Kirim berjalan', () => {
    function startSending() {
        open();
        fireEvent.click(byTest('session-delay-whatsapp-send') as HTMLElement);
        act(() => postOptions().onStart());
    }

    it('"Jangan kirim" nonaktif; Esc dan × tidak menutup', () => {
        startSending();

        expect(
            (byTest('session-delay-whatsapp-skip') as HTMLButtonElement)
                .disabled,
        ).toBe(true);

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        fireEvent.click(screen.getByRole('button', { name: 'Tutup' }));

        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('sesudah gagal jaringan semuanya normal lagi: "Jangan kirim" aktif, Esc dan × menutup', () => {
        startSending();
        act(() => {
            postOptions().onNetworkError();
            postOptions().onFinish();
        });

        expect(
            (byTest('session-delay-whatsapp-skip') as HTMLButtonElement)
                .disabled,
        ).toBe(false);

        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        expect(onOpenChange).toHaveBeenCalledWith(false);

        onOpenChange.mockReset();
        fireEvent.click(screen.getByRole('button', { name: 'Tutup' }));
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('sesudah selesai tanpa galat "Jangan kirim" aktif lagi', () => {
        startSending();
        act(() => postOptions().onFinish());

        expect(
            (byTest('session-delay-whatsapp-skip') as HTMLButtonElement)
                .disabled,
        ).toBe(false);
    });
});
