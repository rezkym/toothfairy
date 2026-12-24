import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import {
    afterAll,
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { MultiCombobox } from '@/components/multi-combobox';
import type { ComboboxOption } from '@/components/multi-combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

// Penerus tipis `PopoverContent`: isinya sama dengan kit; hanya mencatat props terakhir agar jarak tabrakan bisa diperiksa
// (jsdom tidak menghitung posisi).
const popover = vi.hoisted(() => ({
    collisionPadding: undefined as unknown,
}));

vi.mock('@/components/ui/popover', async (importOriginal) => {
    const actual =
        await importOriginal<typeof import('@/components/ui/popover')>();

    return {
        ...actual,
        PopoverContent: (
            props: React.ComponentProps<typeof actual.PopoverContent>,
        ) => {
            popover.collisionPadding = props.collisionPadding;

            return <actual.PopoverContent {...props} />;
        },
    };
});

// Harapan: design/04-components/01-buttons-forms.md §12 (Kotak pilihan banyak) dan D-1006. Nama dari bank tindakan bawaan.
const KONSULTASI = { value: '1', label: 'Konsultasi/pemeriksaan' };
const SCALING = { value: '4', label: 'Scaling' };
const TAMBAL_GIGI = { value: '7', label: 'Tambal gigi' };
const TAMBAL_SEMENTARA = { value: '8', label: 'Tambal sementara' };
const CABUT_SUSU = { value: '13', label: 'Cabut gigi susu' };
const OPTIONS = [
    KONSULTASI,
    SCALING,
    TAMBAL_GIGI,
    TAMBAL_SEMENTARA,
    CABUT_SUSU,
];
const EMPTY = 'Tindakan tidak ditemukan. Tulis di Catatan tindakan.';
const LONG_NAME = `Perawatan saluran akar ${'gigi geraham belakang '.repeat(4)}`
    .padEnd(100, 'x')
    .slice(0, 100);

beforeAll(() => {
    HTMLElement.prototype.scrollIntoView = () => {};
});

afterAll(() => {
    Reflect.deleteProperty(HTMLElement.prototype, 'scrollIntoView');
});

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
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
    popover.collisionPadding = undefined;
});

type Props = Partial<Parameters<typeof MultiCombobox>[0]> & {
    initial?: ComboboxOption[];
};

/** Pembungkus terkontrol: nilai berubah mengikuti `onChange`, seperti `useForm`. */
function Controlled({ initial = [], onChange, ...props }: Props) {
    const [value, setValue] = useState<ComboboxOption[]>(initial);

    return (
        <MultiCombobox
            id="treatments"
            label="Tindakan"
            name="Tindakan"
            options={OPTIONS}
            placeholder="Pilih tindakan"
            searchLabel="Cari tindakan"
            emptyText={EMPTY}
            {...props}
            value={value}
            onChange={(next) => {
                onChange?.(next);
                setValue(next);
            }}
        />
    );
}

function renderCombobox(props: Props = {}) {
    const onChange = vi.fn();
    const user = userEvent.setup();

    render(<Controlled onChange={onChange} {...props} />);

    return { onChange, user };
}

function trigger(): HTMLElement {
    return screen.getByRole('button', { name: 'Tindakan Pilih tindakan' });
}

function search(): HTMLInputElement {
    return screen.getByRole('combobox', { name: 'Cari tindakan' });
}

function optionNames(): (string | null)[] {
    return screen.queryAllByRole('option').map((item) => item.textContent);
}

function option(name: string): HTMLElement {
    return screen.getByRole('option', { name });
}

/** Butir yang sedang disorot (`aria-selected` pada cmdk berarti sorotan, bukan pilihan). */
function highlighted(): string | null | undefined {
    return document.querySelector('[role="option"][aria-selected="true"]')
        ?.textContent;
}

function chosen(): (string | null)[] {
    const list = screen.queryByRole('list', { name: 'Tindakan terpilih' });

    return list
        ? within(list)
              .getAllByRole('listitem')
              .map((item) => item.textContent)
        : [];
}

function remove(label: string): HTMLElement {
    return screen.getByRole('button', { name: `Lepas ${label}` });
}

function announcement(): string | null | undefined {
    return document.querySelector('[aria-live="polite"]')?.textContent;
}

function popoverElement(): Element | null {
    return document.querySelector('[data-slot="popover-content"]');
}

describe('MultiCombobox membuka daftar', () => {
    it('pemicu adalah tombol bernama label dan teks ajakan; daftar tertutup dan tidak ada label terpilih', () => {
        renderCombobox({ 'data-test': 'treatments' });

        expect(trigger().getAttribute('type')).toBe('button');
        expect(trigger().id).toBe('treatments');
        expect(trigger().getAttribute('data-test')).toBe('treatments');
        expect(popoverElement()).toBeNull();
        expect(
            screen.queryByRole('list', { name: 'Tindakan terpilih' }),
        ).toBeNull();
    });

    it.each([
        ['Enter', '{Enter}'],
        ['Spasi', ' '],
    ])('%s membuka daftar dan fokus ada di kotak cari', async (_, key) => {
        const { user } = renderCombobox();

        await user.tab();
        expect(document.activeElement).toBe(trigger());
        await user.keyboard(key);

        expect(document.activeElement).toBe(search());
    });

    it('klik membuka daftar; kotak cari, daftar, dan popover bernama bahasa Indonesia', async () => {
        const { user } = renderCombobox();

        await user.click(trigger());

        expect(document.activeElement).toBe(search());
        expect(search().getAttribute('placeholder')).toBe('Cari tindakan');
        expect(screen.getByRole('listbox', { name: 'Tindakan' })).toBeTruthy();
        expect(screen.getByRole('dialog', { name: 'Tindakan' })).toBeTruthy();
        expect(document.querySelector('[aria-label="Suggestions"]')).toBeNull();
        expect(optionNames()).toEqual(OPTIONS.map((item) => item.label));
    });

    it('kata cari kosong lagi setiap daftar dibuka', async () => {
        const { user } = renderCombobox();

        await user.click(trigger());
        await user.keyboard('sca');
        await user.keyboard('{Escape}');
        await user.click(trigger());

        expect(search().value).toBe('');
        expect(optionNames()).toHaveLength(OPTIONS.length);
    });
});

describe('MultiCombobox menyaring', () => {
    it.each([
        ['huruf besar dan kecil dianggap sama', 'SCA', ['Scaling']],
        [
            'spasi di ujung diabaikan',
            '  tambal  ',
            ['Tambal gigi', 'Tambal sementara'],
        ],
        [
            'potongan di tengah nama, urutan options tetap',
            'gigi',
            ['Tambal gigi', 'Cabut gigi susu'],
        ],
        ['huruf yang hanya cocok secara tebakan tidak lolos', 'slg', []],
    ])('%s', async (_, query, names) => {
        const { user } = renderCombobox();

        await user.click(trigger());
        await user.keyboard(query);

        expect(optionNames()).toEqual(names);
    });
});

describe('MultiCombobox memilih dengan keyboard', () => {
    it('panah, Home, dan End memindah sorotan', async () => {
        const { user } = renderCombobox();

        await user.click(trigger());
        expect(highlighted()).toBe('Konsultasi/pemeriksaan');

        await user.keyboard('{ArrowDown}');
        expect(highlighted()).toBe('Scaling');
        await user.keyboard('{ArrowUp}');
        expect(highlighted()).toBe('Konsultasi/pemeriksaan');
        await user.keyboard('{End}');
        expect(highlighted()).toBe('Cabut gigi susu');
        await user.keyboard('{Home}');
        expect(highlighted()).toBe('Konsultasi/pemeriksaan');
    });

    it('Enter memilih, daftar tetap terbuka, kata cari dikosongkan, dan pilihan baru ditambahkan di akhir', async () => {
        const { user, onChange } = renderCombobox();

        await user.click(trigger());
        await user.keyboard('sca{Enter}');

        expect(onChange).toHaveBeenLastCalledWith([SCALING]);
        expect(search().value).toBe('');
        expect(optionNames()).toHaveLength(OPTIONS.length);
        expect(chosen()).toEqual(['Scaling']);

        await user.keyboard('tambal{ArrowDown}{Enter}');

        expect(onChange).toHaveBeenLastCalledWith([SCALING, TAMBAL_SEMENTARA]);
        expect(chosen()).toEqual(['Scaling', 'Tambal sementara']);
        expect(popoverElement()).not.toBeNull();
    });

    it('memilih lagi butir terpilih melepasnya; tanpa kata cari sorotan tetap di butir itu', async () => {
        const { user, onChange } = renderCombobox();

        await user.click(trigger());
        await user.keyboard('{End}{Enter}');

        expect(onChange).toHaveBeenLastCalledWith([CABUT_SUSU]);
        expect(highlighted()).toBe('Cabut gigi susu');

        await user.keyboard('{Enter}');

        expect(onChange).toHaveBeenLastCalledWith([]);
        expect(highlighted()).toBe('Cabut gigi susu');
        expect(chosen()).toEqual([]);
    });

    it('Ctrl+N, Ctrl+J, Ctrl+P, dan Ctrl+K tidak memindah sorotan', async () => {
        const { user } = renderCombobox();

        await user.click(trigger());
        await user.keyboard('{ArrowDown}');

        for (const key of ['n', 'j', 'p', 'k']) {
            await user.keyboard(`{Control>}${key}{/Control}`);
            expect(highlighted()).toBe('Scaling');
        }
    });
});

describe('MultiCombobox status terpilih', () => {
    it('setiap butir membawa aria-checked; butir yang hanya disorot tetap false; daftar tanpa aria-multiselectable', async () => {
        const { user } = renderCombobox({ initial: [SCALING] });

        await user.click(trigger());
        await user.keyboard('{ArrowDown}{ArrowDown}');

        expect(
            screen
                .getAllByRole('option')
                .map((item) => item.getAttribute('aria-checked')),
        ).toEqual(['false', 'true', 'false', 'false', 'false']);
        expect(highlighted()).toBe('Tambal gigi');
        expect(option('Scaling').getAttribute('aria-selected')).toBe('false');
        expect(
            screen.getByRole('listbox').hasAttribute('aria-multiselectable'),
        ).toBe(false);
        expect(option('Scaling').querySelector('.lucide-check')).not.toBeNull();
        expect(option('Tambal gigi').querySelector('.lucide-check')).toBeNull();
    });

    it('klik butir memilih, fokus tetap di kotak cari, dan ketikan berikutnya masuk ke sana', async () => {
        const { user, onChange } = renderCombobox();

        await user.click(trigger());
        await user.click(option('Scaling'));

        expect(onChange).toHaveBeenLastCalledWith([SCALING]);
        expect(document.activeElement).toBe(search());

        await user.keyboard('tambal');

        expect(search().value).toBe('tambal');
        expect(optionNames()).toEqual(['Tambal gigi', 'Tambal sementara']);
    });

    it('sesudah fokus pindah ke daftar (misalnya batang gulir ditarik), klik butir mengembalikan fokus ke kotak cari', async () => {
        const { user } = renderCombobox();

        await user.click(trigger());
        screen.getByRole('listbox').focus();
        await user.click(option('Scaling'));

        expect(document.activeElement).toBe(search());
    });

    it('terpilih yang tidak ada di options tetap tampil, tidak ada di daftar, tidak hilang saat memilih yang lain, dan bisa dilepas', async () => {
        const inactive = { value: '99', label: 'Tindakan lama' };
        const { user, onChange } = renderCombobox({ initial: [inactive] });

        expect(chosen()).toEqual(['Tindakan lama']);

        await user.click(trigger());
        expect(optionNames()).not.toContain('Tindakan lama');
        await user.click(option('Scaling'));
        expect(onChange).toHaveBeenLastCalledWith([inactive, SCALING]);

        await user.keyboard('{Escape}');
        await user.click(remove('Tindakan lama'));
        expect(onChange).toHaveBeenLastCalledWith([SCALING]);
    });

    it('dua butir bernama sama dengan value berbeda tidak tertukar', async () => {
        const first = { value: '4', label: 'Scaling' };
        const second = { value: '40', label: 'Scaling' };
        const { user, onChange } = renderCombobox({
            options: [first, second],
        });

        await user.click(trigger());
        await user.keyboard('{ArrowDown}{Enter}');

        expect(onChange).toHaveBeenLastCalledWith([second]);
        expect(
            screen
                .getAllByRole('option')
                .map((item) => item.getAttribute('aria-checked')),
        ).toEqual(['false', 'true']);

        await user.keyboard('{ArrowUp}{Enter}{Escape}');
        expect(onChange).toHaveBeenLastCalledWith([second, first]);

        await user.click(
            screen.getAllByRole('button', { name: 'Lepas Scaling' })[1]!,
        );
        expect(onChange).toHaveBeenLastCalledWith([second]);
    });
});

describe('MultiCombobox di dalam formulir dan dialog', () => {
    it('Enter tidak pernah mengirim formulir, juga tanpa hasil, dan semua tombolnya type="button"', async () => {
        const onSubmit = vi.fn((event: React.FormEvent) =>
            event.preventDefault(),
        );
        const user = userEvent.setup();

        render(
            <form onSubmit={onSubmit}>
                <Controlled initial={[TAMBAL_GIGI]} />
            </form>,
        );

        await user.tab();
        await user.keyboard('{Enter}sca{Enter}');
        expect(fireEvent.keyDown(search(), { key: 'Enter' })).toBe(false);

        await user.keyboard('cabut kuku');
        expect(optionNames()).toEqual([]);
        expect(fireEvent.keyDown(search(), { key: 'Enter' })).toBe(false);
        await user.keyboard('{Enter}');

        expect(onSubmit).not.toHaveBeenCalled();
        const types = screen
            .getAllByRole('button', { hidden: true })
            .map((button) => button.getAttribute('type'));

        // Enter pada daftar berisi ikut memilih: pemicu ditambah satu tombol lepas per pilihan.
        expect(chosen()).toEqual([
            'Tambal gigi',
            'Scaling',
            'Konsultasi/pemeriksaan',
        ]);
        expect(types).toEqual(['button', 'button', 'button', 'button']);
    });

    it('Esc menutup daftar dan fokus kembali ke pemicu', async () => {
        const { user } = renderCombobox();

        await user.click(trigger());
        await user.keyboard('{Escape}');

        await waitFor(() => expect(popoverElement()).toBeNull());
        expect(document.activeElement).toBe(trigger());
    });

    it('di dalam Dialog Esc pertama hanya menutup daftar', async () => {
        const onOpenChange = vi.fn();
        const user = userEvent.setup();

        render(
            <Dialog open onOpenChange={onOpenChange}>
                <DialogContent>
                    <DialogTitle>Rekam medis</DialogTitle>
                    <DialogDescription>Isi rekam medis</DialogDescription>
                    <Controlled />
                </DialogContent>
            </Dialog>,
        );

        await user.click(trigger());
        await user.keyboard('{Escape}');

        await waitFor(() => expect(screen.queryByRole('listbox')).toBeNull());
        expect(onOpenChange).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(trigger());

        await user.keyboard('{Escape}');
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});

describe('MultiCombobox melepas pilihan', () => {
    const three = [SCALING, TAMBAL_GIGI, TAMBAL_SEMENTARA];

    it.each([
        ['awal', SCALING, 'Lepas Tambal gigi'],
        ['tengah', TAMBAL_GIGI, 'Lepas Tambal sementara'],
        ['akhir', TAMBAL_SEMENTARA, 'Lepas Tambal gigi'],
    ])(
        'melepas yang di %s memindah fokus ke tombol lepas berikutnya, atau sebelumnya',
        async (_, item, focused) => {
            const { user, onChange } = renderCombobox({ initial: three });

            remove(item.label).focus();
            await user.keyboard('{Enter}');

            expect(onChange).toHaveBeenLastCalledWith(
                three.filter((other) => other !== item),
            );
            expect(document.activeElement?.getAttribute('aria-label')).toBe(
                focused,
            );
        },
    );

    it('melepas satu-satunya pilihan memindah fokus ke pemicu dan daftar labelnya hilang', async () => {
        const { user, onChange } = renderCombobox({ initial: [SCALING] });

        remove('Scaling').focus();
        await user.keyboard('{Enter}');

        expect(onChange).toHaveBeenLastCalledWith([]);
        expect(document.activeElement).toBe(trigger());
        expect(
            screen.queryByRole('list', { name: 'Tindakan terpilih' }),
        ).toBeNull();
    });

    it('Tab dari pemicu sampai tombol lepas pertama, dan menyentuh teks label tidak melepas', async () => {
        const { user, onChange } = renderCombobox({ initial: three });

        await user.tab();
        await user.tab();
        expect(document.activeElement).toBe(remove('Scaling'));

        await user.click(
            within(
                screen.getByRole('list', { name: 'Tindakan terpilih' }),
            ).getByText('Tambal gigi'),
        );
        expect(onChange).not.toHaveBeenCalled();
    });
});

describe('MultiCombobox tidak ditemukan, galat, nonaktif, dan pengumuman', () => {
    it('wadah status sudah ada sejak daftar dibuka, lalu berisi teks tidak ditemukan', async () => {
        const { user, onChange } = renderCombobox();

        await user.click(trigger());
        const status = screen.getByRole('status');
        expect(status.textContent).toBe('');

        await user.keyboard('cabut kuku');
        expect(screen.getByRole('status')).toBe(status);
        expect(status.textContent).toBe(EMPTY);

        await user.keyboard('{Enter}');
        expect(onChange).not.toHaveBeenCalled();
    });

    it('options kosong memakai teks yang sama', async () => {
        const { user } = renderCombobox({ options: [] });

        await user.click(trigger());

        expect(screen.getByRole('status').textContent).toBe(EMPTY);
    });

    it('galat diteruskan ke pemicu', () => {
        renderCombobox({
            'aria-invalid': true,
            'aria-describedby': 'treatments-error',
        });

        expect(trigger().getAttribute('aria-invalid')).toBe('true');
        expect(trigger().getAttribute('aria-describedby')).toBe(
            'treatments-error',
        );
    });

    it('nonaktif: pemicu dan tombol lepas mati, label tetap terbaca', async () => {
        const { user } = renderCombobox({
            initial: [SCALING],
            disabled: true,
        });

        expect((trigger() as HTMLButtonElement).disabled).toBe(true);
        expect((remove('Scaling') as HTMLButtonElement).disabled).toBe(true);
        expect(chosen()).toEqual(['Scaling']);

        await user.click(trigger());
        expect(popoverElement()).toBeNull();
    });

    it('memilih dan melepas diumumkan lewat wadah aria-live', async () => {
        const { user } = renderCombobox({ initial: [TAMBAL_GIGI] });

        expect(announcement()).toBe('');

        await user.click(trigger());
        await user.click(option('Scaling'));
        expect(announcement()).toBe('Scaling dipilih.');
        await user.click(option('Scaling'));
        expect(announcement()).toBe('Scaling dilepas.');

        await user.keyboard('{Escape}');
        await user.click(remove('Tambal gigi'));
        expect(announcement()).toBe('Tambal gigi dilepas.');
    });

    it('nama 100 karakter tampil utuh di daftar, label terpilih, dan nama tombol lepas', async () => {
        const long = { value: '50', label: LONG_NAME };
        const { user } = renderCombobox({ options: [long] });

        await user.click(trigger());
        await user.click(option(LONG_NAME));

        expect(LONG_NAME).toHaveLength(100);
        expect(chosen()).toEqual([LONG_NAME]);
        expect(
            document.querySelector(`[aria-label="Lepas ${LONG_NAME}"]`),
        ).not.toBeNull();
    });
});

// design/04-components/01-buttons-forms.md §12: di dalam sheet atau dialog popover tidak menutupi footer.
describe('MultiCombobox di atas footer sheet atau dialog', () => {
    const SCREEN_HEIGHT = 844;
    const FOOTER_TOP = 736;

    beforeEach(() => {
        vi.stubGlobal('innerHeight', SCREEN_HEIGHT);
    });

    function footerAt(top: number) {
        const footer = document.querySelector<HTMLElement>(
            '[data-test="footer"]',
        )!;

        return vi.spyOn(footer, 'getBoundingClientRect').mockReturnValue({
            top,
            bottom: SCREEN_HEIGHT,
            left: 0,
            right: 390,
            width: 390,
            height: SCREEN_HEIGHT - top,
            x: 0,
            y: top,
            toJSON: () => ({}),
        });
    }

    function sides(bottom: number) {
        return { top: 16, left: 16, right: 16, bottom };
    }

    it('di dalam dialog ber-footer jarak bawah = sampai tepi atas footer, dibaca saat dibuka dan saat layar berubah ukuran', async () => {
        const user = userEvent.setup();

        render(
            <Dialog open>
                <DialogContent>
                    <DialogTitle>Rekam medis</DialogTitle>
                    <DialogDescription>Isi rekam medis</DialogDescription>
                    <Controlled />
                    <div data-test="footer" data-slot="sheet-footer" />
                </DialogContent>
            </Dialog>,
        );
        const footer = footerAt(FOOTER_TOP);
        expect(footer).not.toHaveBeenCalled();

        await user.click(trigger());

        expect(popover.collisionPadding).toEqual(
            sides(SCREEN_HEIGHT - FOOTER_TOP),
        );

        footer.mockReturnValue({ top: 600 } as DOMRect);
        fireEvent(window, new Event('resize'));

        await waitFor(() =>
            expect(popover.collisionPadding).toEqual(
                sides(SCREEN_HEIGHT - 600),
            ),
        );
    });

    it('di halaman biasa jaraknya 16 di semua sisi walau ada footer', async () => {
        const user = userEvent.setup();

        render(
            <>
                <Controlled />
                <div data-test="footer" data-slot="sheet-footer" />
            </>,
        );
        footerAt(FOOTER_TOP);

        await user.click(trigger());

        expect(popover.collisionPadding).toEqual(sides(16));
    });
});
