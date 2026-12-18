import { act, cleanup, render, screen } from '@testing-library/react';
import { useSyncExternalStore, type ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import VerifyOtp from '@/pages/auth/verify-otp';

// Harapan dari domains/01-auth-account/ui.md §1, §4, §5 (baris `auth/verify-otp`), D-201 (teks), D-199/D-200 (props), AUTH-11 (kode OTP, sisa percobaan,
// terkunci, kedaluwarsa), design/05-ux-writing.md §15.3 (nomor tersamar), dan hasil kirim OTP: 12-whatsapp-service/spec.md §4.11 butir 4–5,
// keputusan user 18 Des 2026 (B2), D-804, D-809, D-814, D-815. Kerangka (h1 dari layout) diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    listeners: new Set<() => void>(),
    setLayoutProps: vi.fn(),
    polling: {
        data: null as { state: string } | null,
        isStale: false,
        lastUpdatedAt: null as string | null,
        error: null,
        refresh: vi.fn(),
    },
    usePolling: vi.fn(),
}));

vi.mock('@/hooks/use-polling', () => ({
    POLLING_INTERVAL_FAST_MS: 2000,
    POLLING_INTERVAL_SLOW_MS: 10000,
    usePolling: (...args: unknown[]) => {
        state.usePolling(...args);

        return state.polling;
    },
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    setLayoutProps: state.setLayoutProps,
    usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
    Form: ({
        children,
        action,
        method,
        className,
    }: {
        children: (form: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
        action?: string;
        method?: string;
        className?: string;
    }) => {
        const errors = useSyncExternalStore(
            (listener) => {
                state.listeners.add(listener);

                return () => state.listeners.delete(listener);
            },
            () => state.errors,
        );

        return (
            <form action={action} data-method={method} className={className}>
                {children({ processing: false, errors })}
            </form>
        );
    },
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

type DeliveryState = 'sending' | 'sent' | 'failed';

const defaults = {
    maskedPhone: '0812••••7890',
    resendAfterSeconds: 43,
    remainingAttempts: 5,
    codeExpired: false,
    otpDelivery: { state: 'sent' as DeliveryState },
    helpContact: {
        help_contact_phone: null as string | null,
        help_contact_hours: null as string | null,
    },
};

function renderPage(overrides: Partial<typeof defaults> = {}) {
    return render(<VerifyOtp {...defaults} {...overrides} />);
}

/** Peringatan batas per menit (alert warning di atas isian); alert hasil kirim tampil di sampingnya (D-814). */
function throttleAlert(): HTMLElement {
    const alert = document.querySelector<HTMLElement>(
        '[data-slot="alert"][data-variant="warning"]',
    );
    expect(alert).not.toBeNull();

    return alert as HTMLElement;
}

beforeEach(() => {
    state.errors = {};
    state.setLayoutProps.mockClear();
    state.usePolling.mockClear();
    state.polling = {
        data: null,
        isStale: false,
        lastUpdatedAt: null,
        error: null,
        refresh: vi.fn(),
    };
});
afterEach(() => cleanup());

describe('auth/verify-otp (AUTH-11, D-200, D-201)', () => {
    it('D-592, D-593, domains/01-auth-account/ui.md §5: batas per menit menampilkan peringatan di atas isian tanpa meminta kode baru', () => {
        const message =
            'Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam 43 detik.';
        state.errors = { minute_throttle: message };
        renderPage({ remainingAttempts: 2 });

        const alert = throttleAlert();
        expect(alert.getAttribute('data-variant')).toBe('warning');
        expect(alert.textContent).toBe(message);
        const code = screen.getByLabelText('Kode OTP');
        expect(alert.compareDocumentPosition(code)).toBe(
            Node.DOCUMENT_POSITION_FOLLOWING,
        );
        expect(code.closest('form')).not.toBeNull();
        expect(screen.getByText('Sisa percobaan: 2.')).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Verifikasi' }),
        ).not.toBeNull();
        expect(screen.queryByText('Minta kode baru')).toBeNull();
    });

    it('D-593, domains/01-auth-account/ui.md §5: angka detik di peringatan batas per menit berjalan mundur tiap detik, kalimat tetap persis, hilang di 0, form tetap ada', () => {
        vi.useFakeTimers();
        const sentence = (seconds: number) =>
            `Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam ${seconds} detik.`;
        state.errors = { minute_throttle: sentence(3) };
        renderPage({ remainingAttempts: 2 });

        const formKept = () => {
            expect(
                screen.getByLabelText('Kode OTP').closest('form'),
            ).not.toBeNull();
            expect(
                screen.getByRole('button', { name: 'Verifikasi' }),
            ).not.toBeNull();
        };

        expect(throttleAlert().textContent).toBe(sentence(3));
        formKept();
        act(() => {
            vi.advanceTimersByTime(1000);
        });
        expect(throttleAlert().textContent).toBe(sentence(2));
        act(() => {
            vi.advanceTimersByTime(1000);
        });
        expect(throttleAlert().textContent).toBe(sentence(1));
        formKept();
        act(() => {
            vi.advanceTimersByTime(1000);
        });
        expect(
            document.querySelector(
                '[data-slot="alert"][data-variant="warning"]',
            ),
        ).toBeNull();
        formKept();
        expect(screen.getByText('Sisa percobaan: 2.')).not.toBeNull();
        vi.useRealTimers();
    });

    it('D-593: "60 detik." satu rangkaian tanpa pecah baris dan tanpa mengubah teks', () => {
        state.errors = {
            minute_throttle:
                'Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam 60 detik.',
        };
        renderPage({ remainingAttempts: 2 });

        const nowrap = document.querySelector(
            '[data-slot="alert"] .whitespace-nowrap',
        );
        expect(nowrap?.textContent).toBe('60 detik.');
    });

    it('D-593: kalimat baru dari server memulai hitungan dari angka barunya', () => {
        vi.useFakeTimers();
        state.errors = {
            minute_throttle:
                'Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam 5 detik.',
        };
        renderPage({ remainingAttempts: 2 });
        act(() => {
            vi.advanceTimersByTime(2000);
        });
        expect(throttleAlert().textContent).toContain('dalam 3 detik');

        act(() => {
            state.errors = {
                minute_throttle:
                    'Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam 41 detik.',
            };
            state.listeners.forEach((listener) => listener());
        });
        expect(throttleAlert().textContent).toContain('dalam 41 detik');
        vi.useRealTimers();
    });

    it('D-593, design/06-accessibility.md: isi peringatan satu paragraf yang diumumkan sekali lewat role status, hanya span angka yang aria-live off', () => {
        const message =
            'Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam 43 detik.';
        state.errors = { minute_throttle: message };
        renderPage({ remainingAttempts: 2 });

        const description = document.querySelector(
            '[data-slot="alert-description"]',
        );
        expect(description?.hasAttribute('aria-live')).toBe(false);
        expect(description?.children).toHaveLength(1);
        expect(description?.children[0].tagName).toBe('P');
        const nowrap = description?.querySelector('.whitespace-nowrap');
        expect(nowrap?.getAttribute('aria-live')).toBe('off');
        expect(description?.textContent).toBe(message);
    });

    it('D-593: kalimat tanpa angka tetap tampil apa adanya tanpa hitung mundur', () => {
        state.errors = { minute_throttle: 'Terlalu banyak percobaan.' };
        renderPage({ remainingAttempts: 2 });

        expect(throttleAlert().textContent).toBe('Terlalu banyak percobaan.');
    });

    it('AUTH-10, domains/01-auth-account/ui.md §5: halaman verifikasi berisi nomor tersamar, satu input OTP, sisa percobaan, hitung mundur, dan satu tombol', () => {
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe(
            'Verifikasi kode',
        );
        expect(VerifyOtp.layout).toEqual({ title: 'Verifikasi kode' });
        expect(state.setLayoutProps).toHaveBeenCalledWith({
            description: 'Masukkan kode dari WhatsApp nomor 0812••••7890.',
        });

        const code = screen.getByLabelText('Kode OTP');
        expect(code.getAttribute('autocomplete')).toBe('one-time-code');
        expect(code.getAttribute('inputmode')).toBe('numeric');
        expect(code.getAttribute('maxlength')).toBe('6');
        expect(
            document.querySelectorAll('input:not([type="hidden"])'),
        ).toHaveLength(1);
        expect(document.getElementById('code-help')?.textContent).toBe(
            'Sisa percobaan: 5.',
        );
        expect(
            document.querySelector('[data-test="otp-resend-countdown"]')
                ?.textContent,
        ).toBe('Kirim ulang dalam 0:43');
        expect(
            screen.queryByRole('link', { name: 'Kirim ulang kode' }),
        ).toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Verifikasi' })
                .getAttribute('data-test'),
        ).toBe('verify-otp-button');
        expect(document.querySelectorAll('button[type="submit"]')).toHaveLength(
            1,
        );
        // Selain alert hasil kirim (D-814) tidak ada alert lain.
        const alerts = document.querySelectorAll('[data-slot="alert"]');
        expect(alerts).toHaveLength(1);
        expect(alerts[0].getAttribute('data-test')).toBe('otp-delivery');
    });

    it('AUTH-11, domains/01-auth-account/ui.md §5: nomor tidak terdaftar mendapat tampilan yang sama (sisa percobaan 5, nomor tersamar dari server)', () => {
        renderPage({ maskedPhone: '0899••••2222' });

        expect(state.setLayoutProps).toHaveBeenCalledWith({
            description: 'Masukkan kode dari WhatsApp nomor 0899••••2222.',
        });
        expect(document.getElementById('code-help')?.textContent).toBe(
            'Sisa percobaan: 5.',
        );
    });

    it('AUTH-11, D-200, domains/01-auth-account/ui.md §5: sisa percobaan 0 mengunci verifikasi dengan alert danger dan tombol Minta kode baru', () => {
        renderPage({ remainingAttempts: 0 });

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(alert?.textContent).toBe(
            'Terlalu banyak percobaan. Minta kode baru.',
        );
        expect(document.getElementById('code')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Verifikasi' })).toBeNull();
        expect(
            document.querySelector('[data-test="otp-resend-countdown"]'),
        ).toBeNull();

        const again = screen.getByRole('link', { name: 'Minta kode baru' });
        expect(again.getAttribute('data-test')).toBe('request-new-otp-link');
        expect(again.getAttribute('href')).toBe('/forgot-password');
    });

    it('AUTH-11, D-200, domains/01-auth-account/ui.md §5: batas percobaan dari server (errors.throttle) menampilkan pesannya di alert danger', () => {
        state.errors = {
            throttle: 'Terlalu banyak percobaan. Minta kode baru.',
        };
        renderPage({ remainingAttempts: 1 });

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(alert?.textContent).toBe(
            'Terlalu banyak percobaan. Minta kode baru.',
        );
        expect(document.getElementById('code')).toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Minta kode baru' })
                .getAttribute('href'),
        ).toBe('/forgot-password');
    });

    it('AUTH-11, D-200, domains/01-auth-account/ui.md §5: kode kedaluwarsa menampilkan alert danger dan tombol Minta kode baru', () => {
        renderPage({ codeExpired: true, remainingAttempts: 0 });

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(alert?.textContent).toBe(
            'Kode sudah tidak berlaku. Minta kode baru.',
        );
        expect(document.getElementById('code')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Verifikasi' })).toBeNull();
        expect(screen.queryByText(/Sisa percobaan/)).toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Minta kode baru' })
                .getAttribute('href'),
        ).toBe('/forgot-password');
    });

    it('domains/01-auth-account/ui.md §5, D-201: setelah hitung mundur habis muncul link Kirim ulang kode menuju halaman lupa password', () => {
        renderPage({ resendAfterSeconds: 0 });

        expect(
            document.querySelector('[data-test="otp-resend-countdown"]'),
        ).toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Kirim ulang kode' })
                .getAttribute('href'),
        ).toBe('/forgot-password');
    });

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan, bantuan tetap di DOM.
    it('galat code: aria-describedby galat lalu bantuan, bantuan tetap tampil', () => {
        state.errors = { code: 'Galat uji.' };
        renderPage();

        const field = document.getElementById('code') as HTMLElement;

        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe(
            'code-error code-help',
        );
        expect(document.getElementById('code-help')).not.toBeNull();
    });
    it('T2-p, 12-whatsapp-service/spec.md §4.11 butir 4, D-814, D-818: sedang mengirim → alert info "Sedang mengirim kode…" tanpa spinner dengan indikator kesegaran, isian kode tetap ada, polling 2 detik berjalan', () => {
        renderPage({ otpDelivery: { state: 'sending' } });

        const alert = document.querySelector('[data-test="otp-delivery"]');
        expect(alert?.getAttribute('data-variant')).toBe('info');
        expect(alert?.getAttribute('role')).toBe('status');
        expect(alert?.textContent).toBe('Sedang mengirim kode…');
        expect(alert?.querySelector('.animate-spin')).toBeNull();
        expect(alert?.querySelector('[role="status"]')).toBeNull();
        expect(
            document.querySelector('[data-test="freshness-indicator"]'),
        ).not.toBeNull();
        expect(screen.getByLabelText('Kode OTP')).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Verifikasi' }),
        ).not.toBeNull();
        expect(document.getElementById('code-help')?.textContent).toBe(
            'Sisa percobaan: 5.',
        );
        expect(
            document.querySelector('[data-test="otp-resend-countdown"]'),
        ).not.toBeNull();
        expect(state.usePolling).toHaveBeenLastCalledWith(
            '/polling/password-reset/otp-delivery',
            2000,
            { enabled: true, initialData: { state: 'sending' } },
        );
    });

    it('T2-q, 12-whatsapp-service/spec.md §4.11 butir 5, keputusan user B2, D-814: data polling terkirim → teks netral di alert info, indikator hilang, polling berhenti', () => {
        state.polling.data = { state: 'sent' };
        state.polling.lastUpdatedAt = '2026-12-18T10:00:06.000Z';
        renderPage({ otpDelivery: { state: 'sending' } });

        const alert = document.querySelector('[data-test="otp-delivery"]');
        expect(alert?.getAttribute('data-variant')).toBe('info');
        expect(alert?.textContent).toBe(
            'Jika nomor terdaftar, kode dikirim lewat WhatsApp.',
        );
        expect(alert?.querySelector('.animate-spin')).toBeNull();
        expect(
            document.querySelector('[data-test="freshness-indicator"]'),
        ).toBeNull();
        expect(state.usePolling).toHaveBeenLastCalledWith(
            '/polling/password-reset/otp-delivery',
            2000,
            { enabled: false, initialData: { state: 'sending' } },
        );
        expect(screen.getByLabelText('Kode OTP')).not.toBeNull();
    });

    it('T2-r, 12-whatsapp-service/spec.md §4.11 butir 5, D-656, D-814: gagal → alert gagal kirim yang sama dengan Lupa password berisi kontak bantuan, isian kode tetap ada', () => {
        renderPage({
            otpDelivery: { state: 'failed' },
            helpContact: {
                help_contact_phone: '0751-123 456',
                help_contact_hours: 'Senin–Sabtu, 08.00–16.00 WIB.',
            },
        });

        const alerts = document.querySelectorAll('[data-slot="alert"]');
        expect(alerts).toHaveLength(1);
        expect(alerts[0].getAttribute('data-variant')).toBe('warning');
        expect(alerts[0].textContent).toBe(
            'Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: 0751-123 456. Jam layanan: Senin–Sabtu, 08.00–16.00 WIB.',
        );
        expect(alerts[0].querySelector('a')?.getAttribute('href')).toBe(
            'tel:0751123456',
        );
        expect(
            document.querySelector('[data-test="freshness-indicator"]'),
        ).toBeNull();
        expect(screen.getByLabelText('Kode OTP')).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Verifikasi' }),
        ).not.toBeNull();
        expect(state.usePolling).toHaveBeenLastCalledWith(
            '/polling/password-reset/otp-delivery',
            2000,
            { enabled: false, initialData: { state: 'failed' } },
        );
    });

    it('T2-s, domains/01-auth-account/ui.md §5, D-814: kode kedaluwarsa atau terkunci → hanya alert danger, tanpa alert hasil kirim', () => {
        for (const props of [
            { codeExpired: true, remainingAttempts: 0 },
            { remainingAttempts: 0 },
        ]) {
            renderPage({ ...props, otpDelivery: { state: 'failed' } });

            const alerts = document.querySelectorAll('[data-slot="alert"]');
            expect(alerts).toHaveLength(1);
            expect(alerts[0].getAttribute('data-variant')).toBe('danger');
            expect(
                document.querySelector('[data-test="otp-delivery"]'),
            ).toBeNull();
            cleanup();
        }
    });
});
