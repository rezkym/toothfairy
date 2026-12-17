import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import OnboardingShow from '@/pages/staff/onboarding/show';

// Harapan dari domains/02-access-organization/ui.md §2.5 (`staff/onboarding/show`), D-94 (teks & pola), D-92 (kontrak props & satu POST complete), D-91 (sheet jadwal),
// D-93 (galat baris jadwal), TC-13. Alur lewat server (redirect, DB, toast), fokus, keyboard, dan ukuran diuji lewat Browser;
// gerbang dan pesan server lewat Feature `AssignmentOnboardingTest`.
const mocks = vi.hoisted(() => ({
    post: vi.fn(),
    codeErrors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    router: { post: mocks.post },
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
    }) => (
        <form action={action} data-method={method} className={className}>
            {children({ processing: false, errors: mocks.codeErrors })}
        </form>
    ),
}));
vi.mock('@/hooks/use-is-phone', () => ({ useIsPhone: () => false }));

const DOCTOR = {
    id: 1,
    display_name: 'drg. Heidi Mariska',
    late_after_minutes: 15 as number | null,
};
const BRANCH = { id: 1, name: 'Cabang Cempaka', timezone: 'Asia/Jakarta' };
const SCHEDULE = {
    id: 5,
    doctor_id: 1,
    branch_id: 1,
    day_of_week: 2,
    start_time: '08:00',
    end_time: '12:00',
    session_duration_minutes: 30,
    default_capacity: 6,
    is_active: false,
};

type Overrides = {
    lateAfterMinutes?: number | null;
    schedules?: (typeof SCHEDULE)[];
    withAssignment?: boolean;
};

function renderPage({
    lateAfterMinutes = 15,
    schedules = [],
    withAssignment = true,
}: Overrides = {}) {
    const onboarding = {
        assignment: withAssignment
            ? {
                  id: 3,
                  status: 'pending_configuration',
                  status_label: 'Menunggu',
              }
            : null,
        doctor: withAssignment
            ? { ...DOCTOR, late_after_minutes: lateAfterMinutes }
            : null,
        branch: withAssignment ? BRANCH : null,
        practice_schedules: schedules,
        steps: {
            invitation: { completed: withAssignment },
            late_tolerance: { completed: false },
            practice_schedules: { completed: false },
        },
    };

    return render(
        <OnboardingShow
            onboarding={onboarding}
            branchQuotas={[
                { branch_id: 1, initial_capacity: 9, max_capacity: 12 },
            ]}
        />,
    );
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (!element) {
        throw new Error(`[data-test="${id}"] tidak ditemukan`);
    }

    return element;
}

/** Pilih opsi Radix Select di jsdom (06-testing-konvensi.md §Vitest Data Table). */
function pick(field: string, label: string) {
    fireEvent.keyDown(document.getElementById(field) as HTMLElement, {
        key: 'ArrowDown',
    });
    fireEvent.click(screen.getByRole('option', { name: label }));
}

function type(id: string, value: string) {
    fireEvent.change(document.getElementById(id) as HTMLElement, {
        target: { value },
    });
}

/** Isian jam (`TimeInput`): nilai terkirim `HH:mm` ada di isian tersembunyi ber-`name`, tampilannya di isian terlihat ber-id sama. */
function hiddenTime(name: string): HTMLInputElement | null {
    return document.querySelector<HTMLInputElement>(
        `input[type="hidden"][name="${name}"]`,
    );
}

beforeEach(() => {
    mocks.codeErrors = {};
    Element.prototype.scrollIntoView = vi.fn();
    Element.prototype.hasPointerCapture = vi.fn(() => false);
    Element.prototype.releasePointerCapture = vi.fn();
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});
afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

describe('staff/onboarding/show — isi halaman (ACCESS-05, D-94)', () => {
    it('ACCESS-05, D-94: judul tab, h1, praktik, pengantar, tiga langkah <ol> berurutan, status, dan tombol utama', () => {
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe('Onboarding');
        expect(
            screen.getByRole('heading', { level: 1, name: 'Onboarding' }),
        ).not.toBeNull();
        expect(
            screen.getByText('drg. Heidi Mariska · Cabang Cempaka'),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Selesaikan semua langkah berikut sebelum mulai bekerja di praktik ini.',
            ),
        ).not.toBeNull();

        const steps = [
            ...document.querySelectorAll(
                'ol[data-test="onboarding-steps"] > li',
            ),
        ];
        expect(steps.map((li) => li.getAttribute('data-test'))).toEqual([
            'step-invitation',
            'step-late-tolerance',
            'step-practice-schedules',
        ]);
        expect(steps.map((li) => li.querySelector('h2')?.textContent)).toEqual([
            'Masukkan kode undangan',
            'Toleransi keterlambatan dokter',
            'Jadwal praktik',
        ]);
        expect(byTest('step-invitation').textContent).toContain(
            'Undangan dari drg. Heidi Mariska di Cabang Cempaka sudah diterima.',
        );
        expect(byTest('step-invitation-status').textContent).toBe('Selesai');
        expect(byTest('step-late-tolerance-status').textContent).toBe(
            'Belum selesai',
        );
        expect(byTest('step-practice-schedules-status').textContent).toBe(
            'Belum selesai',
        );
        // Status = ikon + teks.
        for (const id of [
            'step-invitation-status',
            'step-late-tolerance-status',
            'step-practice-schedules-status',
        ]) {
            expect(byTest(id).querySelector('svg')).not.toBeNull();
        }

        const complete = byTest(
            'complete-onboarding-button',
        ) as HTMLButtonElement;
        expect(complete.textContent).toBe('Selesaikan onboarding');
        expect(complete.disabled).toBe(false);
        expect(document.getElementById('code')).toBeNull();
        expect(screen.queryByText(/Lewati/)).toBeNull();
    });

    it.each([
        [15, 'Toleransi saat ini: 15 menit', '15'],
        [null, 'Toleransi saat ini: Belum diatur', ''],
    ])(
        'ACCESS-05, D-94: langkah toleransi menampilkan nilai saat ini atau Belum diatur (%s)',
        (value, text, input) => {
            renderPage({ lateAfterMinutes: value });

            expect(byTest('step-late-tolerance').textContent).toContain(text);
            expect(
                screen.getByText('Toleransi keterlambatan (menit)'),
            ).not.toBeNull();
            expect(
                (
                    document.getElementById(
                        'late_after_minutes',
                    ) as HTMLInputElement
                ).value,
            ).toBe(input);
            expect(
                screen.getByText(
                    'Saya sudah meninjau toleransi keterlambatan ini.',
                ),
            ).not.toBeNull();
        },
    );

    it('ACCESS-05, D-91/D-94: langkah jadwal menampilkan baris jadwal dengan status dan tombol Ubah beraria-label, atau teks kosong', () => {
        renderPage({ schedules: [SCHEDULE] });

        const row = byTest('schedule-5');
        expect(row.textContent).toContain('Selasa');
        expect(row.textContent).toContain('08.00–12.00 WIB');
        expect(row.textContent).toContain('Durasi sesi 30 menit');
        expect(row.textContent).toContain('Kuota default 6');
        expect(row.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Nonaktif',
        );
        expect(byTest('edit-schedule-5').getAttribute('aria-label')).toBe(
            'Ubah jadwal Selasa 08.00–12.00 WIB',
        );
        expect(byTest('add-schedule-button').textContent).toBe('Tambah jadwal');
        expect(byTest('step-practice-schedules').textContent).toContain(
            'Perubahan jadwal disimpan saat Anda menekan Selesaikan onboarding.',
        );
        expect(
            screen.getByText('Saya sudah meninjau jadwal praktik ini.'),
        ).not.toBeNull();
        expect(screen.queryByText('Belum ada jadwal praktik.')).toBeNull();

        cleanup();
        renderPage({ schedules: [] });
        expect(byTest('schedule-empty').textContent).toBe(
            'Belum ada jadwal praktik. Tambah minimal satu jadwal aktif.',
        );
    });

    it('ACCESS-04/05, D-83/D-94: tanpa assignment langkah kode tampil, langkah lain terkunci, dan tombol selesai nonaktif', () => {
        renderPage({ withAssignment: false });

        expect(byTest('step-invitation-status').textContent).toBe(
            'Belum selesai',
        );
        const code = screen.getByLabelText('Kode undangan');
        expect(code.getAttribute('autocomplete')).toBe('off');
        expect(byTest('use-code-button').textContent).toBe('Gunakan kode');
        expect(byTest('step-late-tolerance').textContent).toContain(
            'Masukkan kode undangan lebih dulu.',
        );
        expect(byTest('step-practice-schedules').textContent).toContain(
            'Masukkan kode undangan lebih dulu.',
        );
        expect(document.getElementById('late_after_minutes')).toBeNull();
        expect(
            document.querySelector('[data-test="add-schedule-button"]'),
        ).toBeNull();
        expect(
            screen.queryByText(/drg\. Heidi Mariska · Cabang Cempaka/),
        ).toBeNull();
        expect(
            (byTest('complete-onboarding-button') as HTMLButtonElement)
                .disabled,
        ).toBe(true);
    });

    it('ACCESS-04, D-83, design/04-components/01-buttons-forms.md §5: kode undangan salah tampil di bawah field, menandai field, dan fokus pindah ke sana', () => {
        mocks.codeErrors = {
            code: 'Kode undangan tidak dapat digunakan. Silakan minta kode baru kepada dokter.',
        };
        renderPage({ withAssignment: false });

        const code = document.getElementById('code') as HTMLElement;
        expect(document.getElementById('code-error')?.textContent).toBe(
            'Kode undangan tidak dapat digunakan. Silakan minta kode baru kepada dokter.',
        );
        expect(code.getAttribute('aria-invalid')).toBe('true');
        expect(code.getAttribute('aria-describedby')).toBe('code-error');
        expect(document.activeElement).toBe(code);
    });

    it('ACCESS-05, D-94: centang konfirmasi mengubah status langkah menjadi Selesai dan mencabutnya kembali', () => {
        renderPage();

        fireEvent.click(
            document.getElementById('late_tolerance_confirmed') as HTMLElement,
        );
        expect(byTest('step-late-tolerance-status').textContent).toBe(
            'Selesai',
        );
        expect(byTest('step-practice-schedules-status').textContent).toBe(
            'Belum selesai',
        );

        fireEvent.click(
            document.getElementById('schedules_confirmed') as HTMLElement,
        );
        expect(byTest('step-practice-schedules-status').textContent).toBe(
            'Selesai',
        );

        fireEvent.click(
            document.getElementById('late_tolerance_confirmed') as HTMLElement,
        );
        expect(byTest('step-late-tolerance-status').textContent).toBe(
            'Belum selesai',
        );
    });
});

describe('staff/onboarding/show — sheet jadwal dan galat baris (D-91, D-93, D-94)', () => {
    it('D-91/D-94: sheet Tambah jadwal tanpa Dokter/Cabang/Aktif, deskripsi praktik, kuota bawaan; Simpan hanya menambah baris lokal tanpa request', () => {
        renderPage();

        fireEvent.click(byTest('add-schedule-button'));

        const dialog = screen.getByRole('dialog');
        expect(
            within(dialog).getByText('Tambah jadwal', { selector: 'h2' }),
        ).not.toBeNull();
        expect(dialog.textContent).toContain(
            'drg. Heidi Mariska · Cabang Cempaka',
        );
        expect(document.getElementById('doctor_id')).toBeNull();
        expect(document.getElementById('branch_id')).toBeNull();
        expect(document.getElementById('is_active')).toBeNull();
        expect(dialog.textContent).not.toContain(
            'Sesi yang sudah punya pendaftar tidak diubah otomatis.',
        );
        expect(
            (document.getElementById('default_capacity') as HTMLInputElement)
                .value,
        ).toBe('9');
        // D-626: batas maksimal cabang penugasan di atribut max dan teks bantu.
        expect(
            document.getElementById('default_capacity')?.getAttribute('max'),
        ).toBe('12');
        expect(
            document.getElementById('default_capacity-max-help')?.textContent,
        ).toBe('Maksimal 12 pasien per sesi di cabang ini.');
        expect(byTest('save-schedule-button').textContent).toBe('Simpan');
        expect(byTest('cancel-schedule-button').textContent).toBe('Kembali');

        pick('day_of_week', 'Rabu');
        type('start_time', '09:00');
        type('end_time', '11:30');
        type('session_duration_minutes', '20');
        fireEvent.click(byTest('save-schedule-button'));

        expect(screen.queryByRole('dialog')).toBeNull();
        const row = byTest('schedule-new-0');
        expect(row.textContent).toContain('Rabu');
        expect(row.textContent).toContain('09.00–11.30 WIB');
        expect(row.textContent).toContain('Durasi sesi 20 menit');
        expect(row.textContent).toContain('Kuota default 9');
        expect(screen.queryByText('Belum ada jadwal praktik.')).toBeNull();
        expect(mocks.post).not.toHaveBeenCalled();
    });

    it('D-91/D-94: sheet Ubah jadwal berisi nilai saat ini, alert warning, dan Aktif; perubahan masuk baris lokal', () => {
        renderPage({ schedules: [SCHEDULE] });

        fireEvent.click(byTest('edit-schedule-5'));

        const dialog = screen.getByRole('dialog');
        expect(
            within(dialog).getByText('Ubah jadwal', { selector: 'h2' }),
        ).not.toBeNull();
        expect(dialog.textContent).toContain(
            'drg. Heidi Mariska · Cabang Cempaka',
        );
        expect(
            dialog.querySelector('[data-test="sessions-unchanged-alert"]')
                ?.textContent,
        ).toContain('Sesi yang sudah punya pendaftar tidak diubah otomatis.');
        expect(document.getElementById('day_of_week')?.textContent).toContain(
            'Selasa',
        );
        expect(
            (document.getElementById('start_time') as HTMLInputElement).value,
        ).toBe('08.00');
        expect(
            (document.getElementById('end_time') as HTMLInputElement).value,
        ).toBe('12.00');
        expect(hiddenTime('start_time')?.value).toBe('08:00');
        expect(hiddenTime('end_time')?.value).toBe('12:00');
        expect(
            (
                document.getElementById(
                    'session_duration_minutes',
                ) as HTMLInputElement
            ).value,
        ).toBe('30');
        expect(
            (document.getElementById('default_capacity') as HTMLInputElement)
                .value,
        ).toBe('6');
        expect(
            document.getElementById('is_active')?.getAttribute('aria-checked'),
        ).toBe('false');

        type('default_capacity', '8');
        fireEvent.click(document.getElementById('is_active') as HTMLElement);
        fireEvent.click(byTest('save-schedule-button'));

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(
            byTest('schedule-5').querySelector('[data-slot="badge"]')
                ?.textContent,
        ).toBe('Aktif');
        expect(byTest('schedule-5').textContent).toContain('Kuota default 8');
        expect(mocks.post).not.toHaveBeenCalled();
    });

    it('D-92: Selesaikan onboarding mengirim satu POST berisi toleransi, konfirmasi, dan baris jadwal yang berubah saja', () => {
        renderPage({ schedules: [SCHEDULE] });

        type('late_after_minutes', '20');
        fireEvent.click(
            document.getElementById('late_tolerance_confirmed') as HTMLElement,
        );
        fireEvent.click(
            document.getElementById('schedules_confirmed') as HTMLElement,
        );
        fireEvent.click(byTest('complete-onboarding-button'));

        expect(mocks.post).toHaveBeenCalledTimes(1);
        const [url, payload, options] = mocks.post.mock.calls[0];
        expect(url).toBe('/staff/onboarding/3/complete');
        expect(payload).toEqual({
            late_after_minutes: '20',
            late_tolerance_confirmed: true,
            schedules_confirmed: true,
        });
        expect(options).toMatchObject({
            preserveScroll: true,
            preserveState: 'errors',
        });
    });

    it('D-93/D-94: galat baris jadwal baru tampil di bawah baris dan di field saat sheet dibuka lagi; konfirmasi tanpa centang ditandai di checkbox', () => {
        renderPage();

        fireEvent.click(byTest('add-schedule-button'));
        pick('day_of_week', 'Senin');
        type('start_time', '10:00');
        type('end_time', '09:00');
        type('session_duration_minutes', '30');
        fireEvent.click(byTest('save-schedule-button'));

        mocks.post.mockImplementation((_url, _payload, options) => {
            options.onError({
                'practice_schedules.0.end_time':
                    'Jam selesai harus setelah jam mulai.',
                late_tolerance_confirmed:
                    'Konfirmasi toleransi keterlambatan wajib disetujui.',
            });
        });
        fireEvent.click(byTest('complete-onboarding-button'));

        expect(byTest('schedule-new-0-error').textContent).toBe(
            'Jam selesai harus setelah jam mulai.',
        );
        const confirm = document.getElementById(
            'late_tolerance_confirmed',
        ) as HTMLElement;
        expect(
            document.getElementById('late_tolerance_confirmed-error')
                ?.textContent,
        ).toBe('Konfirmasi toleransi keterlambatan wajib disetujui.');
        expect(confirm.getAttribute('aria-invalid')).toBe('true');
        expect(confirm.getAttribute('aria-describedby')).toBe(
            'late_tolerance_confirmed-error',
        );

        fireEvent.click(byTest('edit-schedule-new-0'));

        const endTime = document.getElementById('end_time') as HTMLElement;
        expect(document.getElementById('end_time-error')?.textContent).toBe(
            'Jam selesai harus setelah jam mulai.',
        );
        expect(endTime.getAttribute('aria-invalid')).toBe('true');
    });
});
