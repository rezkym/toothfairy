import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode, Ref } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type {
    Session,
    SessionDoctor,
} from '@/components/sessions/session-options';
import { SessionSheet } from '@/components/sessions/session-sheet';
import {
    BUDI,
    recipientsHookControl,
    recipientsState,
    resetRecipientsHook,
    SITI,
} from '@/test-support/whatsapp/whatsapp-test-fixtures';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';

const formState = vi.hoisted(() => ({
    posts: [] as Array<Record<string, unknown>>,
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', async () => {
    const { useImperativeHandle, useRef } = await import('react');

    return {
        // Zona klinik Jakarta; cabang uji di Jayapura (UTC+9) supaya zona yang dipakai terbukti dari tanggal "hari ini".
        usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
        // Pengganti `<Form>`: `onBefore` yang mengembalikan false membatalkan kiriman (perilaku Inertia), `transform` membentuk body,
        // `ref` membuka `submit()` dan `getData()`.
        Form: ({
            children,
            ref,
            onBefore,
            transform,
        }: {
            children: (props: {
                processing: boolean;
                errors: Record<string, string>;
            }) => ReactNode;
            ref?: Ref<unknown>;
            onBefore?: () => boolean | void;
            transform?: (
                data: Record<string, unknown>,
            ) => Record<string, unknown>;
        }) => {
            const element = useRef<HTMLFormElement>(null);
            const getData = () =>
                Object.fromEntries(new FormData(element.current ?? undefined));
            const submit = () => {
                if (onBefore?.() === false) {
                    return;
                }

                formState.posts.push(
                    transform === undefined ? getData() : transform(getData()),
                );
            };

            useImperativeHandle(ref, () => ({ submit, getData }));

            return (
                <form
                    ref={element}
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                >
                    {children({ processing: false, errors: formState.errors })}
                </form>
            );
        },
    };
});

vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

vi.mock('@/hooks/use-is-phone', () => ({ useIsPhone: () => false }));

beforeEach(() => {
    stubMatchMedia();
    // 2026-12-17 15:30 UTC: Jakarta (UTC+7) 22.30 masih Kamis 17 Desember, Jayapura (UTC+9) 00.30 sudah Jumat 18 Desember.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-17T15:30:00Z'));
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    window.HTMLElement.prototype.scrollIntoView = () => {};
    window.HTMLElement.prototype.hasPointerCapture = () => false;
});

afterEach(() => {
    cleanup();
    resetRecipientsHook();
    formState.posts = [];
    formState.errors = {};
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

const BRANCH = { id: 1, name: 'Cabang Cempaka', timezone: 'Asia/Jayapura' };
const DOCTORS: SessionDoctor[] = [
    { id: 1, display_name: 'drg. Heidi', branches: [BRANCH] },
    {
        id: 2,
        display_name: 'drg. Dua Cabang',
        branches: [
            BRANCH,
            { id: 2, name: 'Cabang Dahlia', timezone: 'Asia/Jakarta' },
        ],
    },
];

function session(): Session {
    return {
        id: 7,
        doctor_id: 1,
        branch_id: 1,
        // 2026-12-20 00.30 WIT = 2026-12-19 15:30 UTC: tanggal lokal cabang 20 Desember.
        starts_at: '2026-12-19T15:30:00.000000Z',
        ends_at: '2026-12-19T16:00:00.000000Z',
        branch_timezone: 'Asia/Jayapura',
        capacity: 5,
        filled_capacity: 0,
        remaining_capacity: 5,
        state: 'open',
        state_label: 'Dibuka',
        affected_appointments: [],
    };
}

function renderSheet(
    editing: Session | null,
    doctors = DOCTORS,
    defaultDate = '2036-11-10',
    states = [{ value: 'open', label: 'Dibuka' }],
) {
    return render(
        <SessionSheet
            session={editing}
            doctors={doctors}
            states={states}
            defaultDate={defaultDate}
            branchQuotas={[]}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            onSaved={() => {}}
        />,
    );
}

function dateButton(): HTMLButtonElement {
    return document.getElementById('date') as HTMLButtonElement;
}

function hiddenDate(): HTMLInputElement {
    return document.querySelector<HTMLInputElement>(
        'input[type="hidden"][name="date"]',
    )!;
}

function dayButton(label: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${label}(,|$)`),
    })[0] as HTMLButtonElement;
}

function today(): string | null | undefined {
    return document
        .querySelector('td[data-today="true"]')
        ?.getAttribute('data-day');
}

// PK-65b, design/04-components/01-buttons-forms.md §9 dan D-761: "Tanggal" sheet sesi adalah `DateField` tak terkendali. Ubah memakai zona cabang
// sesi; Buat memakai zona cabang terpilih, dan zona klinik selama belum ada cabang terpilih (zona tidak pernah kosong).
describe('SessionSheet isian tanggal (PK-65b)', () => {
    it('PK-65b: Buat: tombol kalender ber-id date, label "Tanggal", nilai awal dari tanggal filter, isian tersembunyi Y-m-d', () => {
        renderSheet(null, [DOCTORS[0]]);

        expect(dateButton().tagName).toBe('BUTTON');
        expect(document.querySelector('label[for="date"]')?.textContent).toBe(
            'Tanggal',
        );
        expect(dateButton().textContent).toBe('10 Nov 2036');
        expect(hiddenDate().value).toBe('2036-11-10');
        expect(document.querySelector('input[type="date"]')).toBeNull();
    });

    it('PK-65b: Ubah: tanggal lokal cabang sesi (20 Des 2026 di Jayapura) dan "hari ini" mengikuti zona cabang sesi (Jumat 18)', () => {
        renderSheet(session());

        expect(dateButton().textContent).toBe('20 Des 2026');
        expect(hiddenDate().value).toBe('2026-12-20');

        fireEvent.click(dateButton());

        expect(today()).toBe('2026-12-18');
    });

    it('PK-65b: Buat dengan satu dokter dan satu cabang: cabang terpilih otomatis dan "hari ini" mengikuti zona cabang itu (Jayapura Jumat 18)', () => {
        renderSheet(null, [DOCTORS[0]], '2026-12-22');
        fireEvent.click(dateButton());

        expect(today()).toBe('2026-12-18');
    });

    it('PK-65b: Buat tanpa cabang terpilih memakai zona klinik, bukan zona kosong (Jakarta masih Kamis 17)', () => {
        renderSheet(null, [DOCTORS[1]], '2026-12-22');
        fireEvent.click(dateButton());

        expect(today()).toBe('2026-12-17');
    });

    it('PK-65b: memilih hari mengubah teks dan isian tersembunyi menjadi Y-m-d yang sama dengan isian lama; tanpa "Hapus tanggal"', () => {
        renderSheet(session());

        fireEvent.click(dateButton());
        fireEvent.click(dayButton('24 Desember 2026'));

        expect(dateButton().textContent).toBe('24 Des 2026');
        expect(hiddenDate().value).toBe('2026-12-24');

        fireEvent.click(dateButton());

        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });
});

// Sumber: spec tukang 3b §2 contoh 3 dan §3.4 catatan sesi, jawaban mandor P4 (pratinjau diambil saat Simpan bila tanggal/jam berubah;
// kosong = simpan langsung tanpa field; gagal = dialog dalam keadaan galat), D-850 dan D-856 (kontrak `whatsapp_*` sesi), D-847.
describe('SessionSheet — pemberitahuan WhatsApp ubah jam sesi (D-847, D-850)', () => {
    function save() {
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
    }

    function changeStart(value = '01.00') {
        fireEvent.change(screen.getByLabelText('Jam mulai'), {
            target: { value },
        });
    }

    it('jam tidak berubah: tersimpan langsung tanpa pratinjau dan tanpa field `whatsapp_*`', () => {
        renderSheet(session());
        save();

        expect(recipientsHookControl.calls).toEqual([]);
        expect(formState.posts).toHaveLength(1);
        expect(
            Object.keys(formState.posts[0]).some((key) =>
                key.startsWith('whatsapp_'),
            ),
        ).toBe(false);
        expect(screen.queryByRole('dialog', { name: /Beri tahu/ })).toBeNull();
    });

    it('jam berubah dan ada pasien: kiriman ditahan, dialog "Beri tahu {N} pasien …" terbuka; konfirmasi mengirim field dan alasan', () => {
        recipientsHookControl.state = recipientsState('ready', [SITI, BUDI]);
        renderSheet(session());
        changeStart();
        save();

        expect(recipientsHookControl.calls[0]).toEqual([7, 'time']);
        expect(formState.posts).toHaveLength(0);
        expect(
            screen.getByRole('heading', {
                name: 'Beri tahu 2 pasien tentang perubahan jam sesi?',
            }),
        ).not.toBeNull();

        fireEvent.change(screen.getByLabelText('Alasan (opsional)'), {
            target: { value: 'Dokter ada rapat' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan perubahan' }),
        );

        expect(formState.posts).toHaveLength(1);
        expect(formState.posts[0]).toMatchObject({
            start_time: '01:00',
            whatsapp_send: true,
            whatsapp_excluded_ids: [],
            whatsapp_recipients: { 12: 'member_and_account' },
            whatsapp_reason: 'Dokter ada rapat',
        });
    });

    it('jam berubah tanpa pasien terdampak: tersimpan langsung tanpa dialog dan tanpa field `whatsapp_*`', () => {
        recipientsHookControl.state = recipientsState('ready', []);
        renderSheet(session());
        changeStart();
        save();

        expect(screen.queryByRole('heading', { name: /Beri tahu/ })).toBeNull();
        expect(formState.posts).toHaveLength(1);
        expect(
            Object.keys(formState.posts[0]).some((key) =>
                key.startsWith('whatsapp_'),
            ),
        ).toBe(false);
    });

    it('pratinjau gagal: dialog terbuka dalam keadaan galat; "Jangan kirim" lalu simpan mengirim `whatsapp_send=false`', () => {
        recipientsHookControl.state = recipientsState('error');
        renderSheet(session());
        changeStart();
        save();

        expect(
            screen.getByText('Gagal memuat penerima WhatsApp.'),
        ).not.toBeNull();

        const confirm = screen.getByRole('button', {
            name: 'Simpan perubahan',
        });

        expect(confirm.hasAttribute('disabled')).toBe(true);

        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));
        fireEvent.click(confirm);

        expect(formState.posts[0]).toMatchObject({ whatsapp_send: false });
    });

    it('Buat sesi manual tidak memakai pop-up', () => {
        renderSheet(null);
        save();

        expect(recipientsHookControl.calls).toEqual([]);
        expect(formState.posts).toHaveLength(1);
    });
});

// Sumber: spec tukang 4 §3.2 dan contoh 1 sampai 3 (D-857): Status menjadi Dibatalkan menahan kiriman dan memuat pratinjau `cancel`;
// kosong = simpan langsung tanpa field `whatsapp_*`; jam dan status bersamaan hanya memakai jalur batal; membuka kembali tidak bertanya.
describe('SessionSheet — pemberitahuan WhatsApp batalkan sesi (D-857)', () => {
    const STATES = [
        { value: 'open', label: 'Dibuka' },
        { value: 'cancelled', label: 'Dibatalkan' },
    ];

    function chooseState(label: string) {
        fireEvent.pointerDown(
            screen.getByRole('combobox', { name: 'Status' }),
            {
                button: 0,
                ctrlKey: false,
                pointerType: 'mouse',
            },
        );

        const option = screen.getByRole('option', { name: label });

        fireEvent.pointerUp(option, { pointerType: 'mouse' });
        fireEvent.click(option);
    }

    function save() {
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
    }

    it('Status menjadi Dibatalkan dan ada pasien: kiriman ditahan, pratinjau cancel dimuat, dialog "pembatalan sesi" terbuka; konfirmasi mengirim state dan field', () => {
        recipientsHookControl.state = recipientsState('ready', [SITI, BUDI]);
        renderSheet(session(), DOCTORS, '2036-11-10', STATES);
        chooseState('Dibatalkan');
        save();

        expect(recipientsHookControl.calls[0]).toEqual([7, 'cancel']);
        expect(formState.posts).toHaveLength(0);
        expect(
            screen.getByRole('heading', {
                name: 'Beri tahu 2 pasien tentang pembatalan sesi?',
            }),
        ).not.toBeNull();

        fireEvent.change(screen.getByLabelText('Alasan (opsional)'), {
            target: { value: 'Dokter berhalangan hadir' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan perubahan' }),
        );

        expect(formState.posts).toHaveLength(1);
        expect(formState.posts[0]).toMatchObject({
            state: 'cancelled',
            whatsapp_send: true,
            whatsapp_excluded_ids: [],
            whatsapp_recipients: { 12: 'member_and_account' },
            whatsapp_reason: 'Dokter berhalangan hadir',
        });
    });

    it('Status menjadi Dibatalkan tanpa pendaftaran yang ikut batal: tersimpan langsung tanpa dialog dan tanpa field `whatsapp_*`', () => {
        recipientsHookControl.state = recipientsState('ready', []);
        renderSheet(session(), DOCTORS, '2036-11-10', STATES);
        chooseState('Dibatalkan');
        save();

        expect(recipientsHookControl.calls[0]).toEqual([7, 'cancel']);
        expect(screen.queryByRole('heading', { name: /Beri tahu/ })).toBeNull();
        expect(formState.posts).toHaveLength(1);
        expect(formState.posts[0]).toMatchObject({ state: 'cancelled' });
        expect(
            Object.keys(formState.posts[0]).some((key) =>
                key.startsWith('whatsapp_'),
            ),
        ).toBe(false);
    });

    it('jam dan Status berubah bersamaan: hanya pratinjau dan dialog batal sesi, tanpa jalur ubah jam', () => {
        recipientsHookControl.state = recipientsState('ready', [SITI]);
        renderSheet(session(), DOCTORS, '2036-11-10', STATES);
        fireEvent.change(screen.getByLabelText('Jam mulai'), {
            target: { value: '01.00' },
        });
        chooseState('Dibatalkan');
        save();

        expect(recipientsHookControl.calls.length).toBeGreaterThan(0);
        expect(
            recipientsHookControl.calls.every(
                ([, change]) => change === 'cancel',
            ),
        ).toBe(true);
        expect(
            screen.getByRole('heading', {
                name: 'Beri tahu 1 pasien tentang pembatalan sesi?',
            }),
        ).not.toBeNull();
        expect(
            screen.queryByRole('heading', { name: /perubahan jam sesi/ }),
        ).toBeNull();
    });

    it('pratinjau gagal: dialog batal sesi terbuka dalam keadaan galat; "Jangan kirim" lalu simpan mengirim `whatsapp_send=false`', () => {
        recipientsHookControl.state = recipientsState('error');
        renderSheet(session(), DOCTORS, '2036-11-10', STATES);
        chooseState('Dibatalkan');
        save();

        expect(
            screen.getByText('Gagal memuat penerima WhatsApp.'),
        ).not.toBeNull();

        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan perubahan' }),
        );

        expect(formState.posts[0]).toMatchObject({
            state: 'cancelled',
            whatsapp_send: false,
        });
    });

    it('membuka kembali sesi Dibatalkan tidak memuat pratinjau dan tidak membuka dialog', () => {
        renderSheet(
            { ...session(), state: 'cancelled', state_label: 'Dibatalkan' },
            DOCTORS,
            '2036-11-10',
            STATES,
        );
        chooseState('Dibuka');
        save();

        expect(recipientsHookControl.calls).toEqual([]);
        expect(formState.posts).toHaveLength(1);
        expect(formState.posts[0]).toMatchObject({ state: 'open' });
    });
});
