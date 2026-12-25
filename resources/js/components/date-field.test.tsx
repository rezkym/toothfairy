import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import type { ReactElement } from 'react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { DateField } from '@/components/date-field';
import { errorProps } from '@/components/form-sheet';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';

// Penerus tipis `PopoverContent`: isinya sama dengan kit; hanya mencatat props terakhir agar jarak tabrakan bisa diperiksa (jsdom tidak menghitung posisi).
const popoverContent = vi.hoisted(() => ({
    lastProps: undefined as Record<string, unknown> | undefined,
}));

vi.mock('@/components/ui/popover', async (importOriginal) => {
    const actual =
        await importOriginal<typeof import('@/components/ui/popover')>();

    return {
        ...actual,
        PopoverContent: (
            props: React.ComponentProps<typeof actual.PopoverContent>,
        ) => {
            popoverContent.lastProps = props as Record<string, unknown>;

            return <actual.PopoverContent {...props} />;
        },
    };
});

// Harapan: design/04-components/01-buttons-forms.md §9 (Isian tanggal dan jam di formulir) dan D-761.
// Waktu dibekukan: 2026-12-17 03:00 UTC = Kamis 17 Desember 2026 10.00 WIB.
const NOW = new Date('2026-12-17T03:00:00Z');
const JAKARTA = 'Asia/Jakarta';

beforeAll(() => {
    stubMatchMedia();
});

beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(NOW);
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
    vi.useRealTimers();
});

type Props = Partial<Parameters<typeof DateField>[0]>;

function renderField(props: Props = {}) {
    const onChange = vi.fn();

    render(
        <DateField
            id="birth_date"
            label="Tanggal lahir"
            timeZone={JAKARTA}
            value=""
            onChange={onChange}
            {...props}
        />,
    );

    return {
        onChange,
        button: screen.getByRole('button', { name: /Tanggal/ }),
    };
}

/** Pembungkus terkontrol: nilai berubah mengikuti `onChange`, seperti `useForm`. */
function Controlled({ initial = '', ...props }: Props & { initial?: string }) {
    const [value, setValue] = useState(initial);

    return (
        <DateField
            id="birth_date"
            label="Tanggal lahir"
            timeZone={JAKARTA}
            {...props}
            value={value}
            onChange={(next) => {
                props.onChange?.(next);
                setValue(next);
            }}
        />
    );
}

function popover(): Element | null {
    return document.querySelector('[data-slot="popover-content"]');
}

/** Hari di tepi bulan tampil dua kali (juga sebagai hari luar bulan); kemunculan pertama dipakai. */
function day(date: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${date}(,|$)`),
    })[0] as HTMLButtonElement;
}

describe('DateField tampilan nilai', () => {
    it('PK-65: tanpa nilai tombol berisi "Pilih tanggal" berwarna redup dan isian tersembunyi kosong', () => {
        const { button } = renderField({ name: 'birth_date' });
        const value = button.querySelector('#birth_date-value')!;

        expect(value.textContent).toBe('Pilih tanggal');
        expect(value.className).toContain('text-muted-foreground');
        expect(
            document.querySelector<HTMLInputElement>(
                'input[type="hidden"][name="birth_date"]',
            )!.value,
        ).toBe('');
    });

    it('PK-65: dengan nilai tombol berisi tanggal ringkas "d MMM yyyy" dan isian tersembunyi memuat Y-m-d', () => {
        const { button } = renderField({
            value: '2015-03-14',
            name: 'birth_date',
        });
        const value = button.querySelector('#birth_date-value')!;

        expect(value.textContent).toBe('14 Mar 2015');
        expect(value.className).not.toContain('text-muted-foreground');
        expect(
            document.querySelector<HTMLInputElement>(
                'input[type="hidden"][name="birth_date"]',
            )!.value,
        ).toBe('2015-03-14');
    });

    it('PK-65: nama aksesibel = label + nilai, id tombol = kunci galat, label menaut ke tombol', () => {
        renderField({ value: '2015-03-14' });

        const button = screen.getByRole('button', {
            name: 'Tanggal lahir 14 Mar 2015',
        });
        const label = document.getElementById('birth_date-label')!;

        expect(button.id).toBe('birth_date');
        expect(button.getAttribute('aria-labelledby')).toBe(
            'birth_date-label birth_date-value',
        );
        expect(label.getAttribute('for')).toBe('birth_date');
        expect(button.getAttribute('type')).toBe('button');
        expect(button.getAttribute('data-variant')).toBe('outline');
        expect(button.className).toContain('w-full');
        expect(button.className).toContain('justify-start');
        expect(button.className).toContain('text-base');
        expect(button.className).toContain('md:text-sm');
    });

    it('PK-65: tanpa nilai nama aksesibel = "Tanggal lahir Pilih tanggal"', () => {
        renderField();

        expect(
            screen.getByRole('button', {
                name: 'Tanggal lahir Pilih tanggal',
            }),
        ).toBeTruthy();
    });

    it('PK-65: label boleh berupa elemen (penanda "(opsional)" dalam span): tampil apa adanya dan masuk nama aksesibel', () => {
        renderField({
            value: '2015-03-14',
            label: (
                <>
                    Tanggal lahir{' '}
                    <span className="font-normal text-muted-foreground">
                        (opsional)
                    </span>
                </>
            ),
        });

        const label = document.getElementById('birth_date-label')!;

        expect(label.textContent).toBe('Tanggal lahir (opsional)');
        expect(label.querySelector('span')!.textContent).toBe('(opsional)');
        expect(label.getAttribute('for')).toBe('birth_date');
        expect(
            screen.getByRole('button', {
                name: 'Tanggal lahir (opsional) 14 Mar 2015',
            }),
        ).toBeTruthy();
    });

    it('PK-65: aria-invalid dan aria-describedby dari pemanggil: galat dulu, lalu bantuan', () => {
        renderField({
            ...errorProps(
                { birth_date: 'Tanggal tidak valid.' },
                'birth_date',
                ['birth_date-help'],
            ),
        });

        const button = screen.getByRole('button', { name: /Tanggal lahir/ });

        expect(button.getAttribute('aria-invalid')).toBe('true');
        expect(button.getAttribute('aria-describedby')).toBe(
            'birth_date-error birth_date-help',
        );
    });
});

describe('DateField memilih tanggal', () => {
    it('PK-65: klik tanggal memanggil onChange dengan Y-m-d, menutup popover, dan mengembalikan fokus ke tombol', async () => {
        const onChange = vi.fn();
        render(<Controlled initial="2036-11-04" onChange={onChange} />);
        const button = screen.getByRole('button', { name: /Tanggal lahir/ });

        fireEvent.click(button);
        fireEvent.click(day('11 November 2036'));

        expect(onChange).toHaveBeenCalledTimes(1);
        expect(onChange).toHaveBeenCalledWith('2036-11-11');
        expect(popover()).toBeNull();
        expect(button.querySelector('#birth_date-value')!.textContent).toBe(
            '11 Nov 2036',
        );
        await waitFor(() => expect(document.activeElement).toBe(button));
    });

    it('PK-65: memilih tanggal yang sama tidak memanggil onChange, popover tetap menutup', () => {
        const { onChange, button } = renderField({ value: '2015-03-14' });

        fireEvent.click(button);
        fireEvent.click(day('14 Maret 2015'));

        expect(onChange).not.toHaveBeenCalled();
        expect(popover()).toBeNull();
    });

    it('PK-65: keyboard: Enter membuka, panah kanan pindah hari, Enter memilih', async () => {
        const user = userEvent.setup();
        const onChange = vi.fn();
        render(<Controlled initial="2026-12-10" onChange={onChange} />);
        const button = screen.getByRole('button', { name: /Tanggal lahir/ });

        button.focus();
        await user.keyboard('{Enter}');

        await waitFor(() =>
            expect(document.activeElement).toBe(day('10 Desember 2026')),
        );

        await user.keyboard('{ArrowRight}');
        await waitFor(() =>
            expect(document.activeElement).toBe(day('11 Desember 2026')),
        );

        await user.keyboard('{Enter}');

        expect(onChange).toHaveBeenCalledWith('2026-12-11');
        expect(popover()).toBeNull();
        await waitFor(() => expect(document.activeElement).toBe(button));
    });

    it('PK-65: Esc menutup popover, fokus kembali ke tombol, nilai tidak berubah', async () => {
        const { onChange, button } = renderField({ value: '2015-03-14' });
        fireEvent.click(button);

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        expect(popover()).toBeNull();
        expect(onChange).not.toHaveBeenCalled();
        await waitFor(() => expect(document.activeElement).toBe(button));
    });

    it('PK-65: min dan max: hari batas tetap bisa dipilih, di luarnya nonaktif', () => {
        const { onChange, button } = renderField({
            value: '2026-12-20',
            min: '2026-12-17',
            max: '2027-01-16',
        });
        fireEvent.click(button);

        expect(day('16 Desember 2026').disabled).toBe(true);
        expect(day('17 Desember 2026').disabled).toBe(false);

        fireEvent.click(day('16 Desember 2026'));
        expect(onChange).not.toHaveBeenCalled();

        fireEvent.click(
            screen.getByRole('button', { name: /bulan berikutnya/i }),
        );

        expect(day('16 Januari 2027').disabled).toBe(false);
        expect(day('17 Januari 2027').disabled).toBe(true);

        fireEvent.click(day('16 Januari 2027'));
        expect(onChange).toHaveBeenCalledWith('2027-01-16');
    });

    it('PK-65: nilai tersimpan di luar min/max tetap tampil dan terkirim apa adanya', () => {
        const { button } = renderField({
            value: '2026-12-01',
            min: '2026-12-17',
            name: 'session_date',
        });

        expect(button.querySelector('#birth_date-value')!.textContent).toBe(
            '1 Des 2026',
        );
        expect(
            document.querySelector<HTMLInputElement>(
                'input[type="hidden"][name="session_date"]',
            )!.value,
        ).toBe('2026-12-01');

        fireEvent.click(button);

        expect(day('1 Desember 2026').disabled).toBe(true);
    });

    it('PK-65: disabled diteruskan ke tombol dan popover tidak terbuka', () => {
        const { button } = renderField({ disabled: true });

        fireEvent.click(button);

        expect((button as HTMLButtonElement).disabled).toBe(true);
        expect(popover()).toBeNull();
    });
});

describe('DateField "Hapus tanggal"', () => {
    it('PK-65: optional dan ada nilai: "Hapus tanggal" mengosongkan, menutup popover, fokus kembali ke tombol', async () => {
        const onChange = vi.fn();
        render(
            <Controlled initial="2026-12-10" optional onChange={onChange} />,
        );
        const button = screen.getByRole('button', { name: /Tanggal lahir/ });

        fireEvent.click(button);
        fireEvent.click(screen.getByRole('button', { name: 'Hapus tanggal' }));

        expect(onChange).toHaveBeenCalledWith('');
        expect(popover()).toBeNull();
        expect(button.querySelector('#birth_date-value')!.textContent).toBe(
            'Pilih tanggal',
        );
        await waitFor(() => expect(document.activeElement).toBe(button));
    });

    it.each([
        ['tidak optional walau ada nilai', { value: '2026-12-10' }],
        ['optional tetapi tanpa nilai', { value: '', optional: true }],
    ])('PK-65: %s: tidak ada "Hapus tanggal"', (_name, props) => {
        const { button } = renderField(props);
        fireEvent.click(button);

        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });
});

describe('DateField tak terkontrol', () => {
    it('PK-65: defaultValue + name: FormData memuat Y-m-d, berubah setelah memilih, dan onChange dipanggil', () => {
        const onChange = vi.fn();
        render(
            <form data-test="form">
                <DateField
                    id="birth_date"
                    label="Tanggal lahir"
                    timeZone={JAKARTA}
                    name="birth_date"
                    defaultValue="2015-03-14"
                    optional
                    onChange={onChange}
                />
            </form>,
        );
        const form = document.querySelector('form')!;
        const button = screen.getByRole('button', { name: /Tanggal lahir/ });

        expect(new FormData(form).get('birth_date')).toBe('2015-03-14');

        fireEvent.click(button);
        fireEvent.click(day('20 Maret 2015'));

        expect(onChange).toHaveBeenCalledWith('2015-03-20');
        expect(new FormData(form).get('birth_date')).toBe('2015-03-20');
        expect(button.querySelector('#birth_date-value')!.textContent).toBe(
            '20 Mar 2015',
        );

        fireEvent.click(button);
        fireEvent.click(screen.getByRole('button', { name: 'Hapus tanggal' }));

        expect(onChange).toHaveBeenLastCalledWith('');
        expect(new FormData(form).get('birth_date')).toBe('');
    });

    it('PK-65: tanpa defaultValue nilai kosong dikirim sebagai string kosong', () => {
        render(
            <form>
                <DateField
                    id="due_on"
                    label="Tanggal kontrol"
                    timeZone={JAKARTA}
                    name="due_on"
                />
            </form>,
        );

        expect(
            new FormData(document.querySelector('form')!).get('due_on'),
        ).toBe('');
    });
});

describe('DateField bulan yang dibuka', () => {
    function openedMonth(): string {
        return screen.getByRole('grid').getAttribute('aria-label') ?? '';
    }

    it.each([
        ['tanpa nilai: bulan hari ini (zona klinik)', {}, 'Desember 2026'],
        ['ada nilai: bulan nilai', { value: '2015-03-14' }, 'Maret 2015'],
        [
            'max sebelum hari ini: bulan max',
            { max: '2026-10-20' },
            'Oktober 2026',
        ],
        [
            'min sesudah hari ini: bulan min',
            { min: '2027-03-05' },
            'Maret 2027',
        ],
    ])('PK-65: %s', (_name, props, expected) => {
        const { button } = renderField(props);
        fireEvent.click(button);

        expect(openedMonth()).toContain(expected);
    });
});

describe('DateField lompat tahun (yearNavigation)', () => {
    function yearOptions(): string[] {
        return [
            ...screen
                .getByRole('combobox', { name: 'Pilih tahun' })
                .querySelectorAll('option'),
        ].map((option) => option.textContent ?? '');
    }

    it('PK-65: dropdown bulan dan tahun berlabel Indonesia, tahun 1900 sampai tahun berjalan', () => {
        const { button } = renderField({ yearNavigation: { fromYear: 1900 } });
        fireEvent.click(button);

        expect(
            screen.getByRole('combobox', { name: 'Pilih bulan' }),
        ).toBeTruthy();

        const years = yearOptions();

        expect(years[0]).toBe('1900');
        expect(years[years.length - 1]).toBe('2026');
        expect(years).toHaveLength(127);
    });

    it('PK-65: tinggi dropdown bulan dan tahun = --cell-size (44px di ponsel, 36px mulai 768px)', () => {
        const { button } = renderField({ yearNavigation: { fromYear: 1900 } });
        fireEvent.click(button);

        const roots = document.querySelectorAll(
            '[data-slot="calendar"] .rdp-dropdown_root',
        );

        expect(roots).toHaveLength(2);

        for (const root of roots) {
            expect(root.className).toContain('h-(--cell-size)');
            expect(
                root.querySelector('.rdp-caption_label')!.className,
            ).toContain('h-full');
        }
    });

    it('PK-65: tanggal sesudah hari ini di tahun berjalan tetap bisa dipilih', () => {
        const { onChange, button } = renderField({
            yearNavigation: { fromYear: 1900 },
        });
        fireEvent.click(button);

        expect(day('31 Desember 2026').disabled).toBe(false);

        fireEvent.click(day('31 Desember 2026'));

        expect(onChange).toHaveBeenCalledWith('2026-12-31');
    });

    it('PK-65: memilih tahun lewat dropdown memindahkan kalender ke tahun itu', () => {
        const { onChange, button } = renderField({
            yearNavigation: { fromYear: 1900 },
        });
        fireEvent.click(button);

        fireEvent.change(
            screen.getByRole('combobox', { name: 'Pilih tahun' }),
            {
                target: { value: '2015' },
            },
        );

        expect(screen.getByRole('grid').getAttribute('aria-label')).toContain(
            '2015',
        );

        fireEvent.click(day('14 Desember 2015'));

        expect(onChange).toHaveBeenCalledWith('2015-12-14');
    });

    it.each([
        ['sebelum tahun awal', '1890-05-01', '1890', '2026'],
        ['sesudah tahun berjalan', '2030-02-02', '1900', '2030'],
    ])(
        'PK-65: nilai tersimpan %s melebarkan rentang tahun',
        (_name, value, first, last) => {
            const { button } = renderField({
                value,
                yearNavigation: { fromYear: 1900 },
            });
            fireEvent.click(button);

            const years = yearOptions();

            expect(years[0]).toBe(first);
            expect(years[years.length - 1]).toBe(last);
        },
    );

    it('PK-65: tanpa yearNavigation tidak ada dropdown bulan dan tahun', () => {
        const { button } = renderField();
        fireEvent.click(button);

        expect(screen.queryByRole('combobox')).toBeNull();
    });
});

describe('DateField di dalam Dialog kit', () => {
    it('PK-65: Esc menutup popover saja, dialog tetap terbuka', async () => {
        render(
            <Dialog open onOpenChange={() => {}}>
                <DialogContent>
                    <DialogTitle>Ubah data</DialogTitle>
                    <DialogDescription>Isian tanggal.</DialogDescription>
                    <DateField
                        id="birth_date"
                        label="Tanggal lahir"
                        timeZone={JAKARTA}
                        value="2015-03-14"
                        onChange={() => {}}
                    />
                </DialogContent>
            </Dialog>,
        );
        const button = screen.getByRole('button', { name: /Tanggal lahir/ });

        fireEvent.click(button);
        expect(popover()).not.toBeNull();

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        expect(popover()).toBeNull();
        expect(
            document.querySelector('[data-slot="dialog-content"]'),
        ).not.toBeNull();
        await waitFor(() => expect(document.activeElement).toBe(button));
    });
});

describe('DateField jarak tabrakan popover di sheet dan dialog (D-771)', () => {
    const SCREEN_HEIGHT = 800;
    const FOOTER_TOP = 700;
    const EDGE = 16;

    beforeEach(() => {
        vi.stubGlobal('innerHeight', SCREEN_HEIGHT);
        popoverContent.lastProps = undefined;
    });

    function footerAt(top: number): HTMLElement {
        const footer = document.querySelector<HTMLElement>(
            '[data-test="footer"]',
        )!;
        vi.spyOn(footer, 'getBoundingClientRect').mockReturnValue({
            top,
            bottom: top + 80,
            left: 0,
            right: 390,
            width: 390,
            height: 80,
            x: 0,
            y: top,
            toJSON: () => ({}),
        });

        return footer;
    }

    function field(): ReactElement {
        return (
            <DateField
                id="birth_date"
                label="Tanggal lahir"
                timeZone={JAKARTA}
                value=""
                onChange={() => {}}
            />
        );
    }

    function padding(): unknown {
        return popoverContent.lastProps?.collisionPadding;
    }

    it.each([
        ['footer sheet', 'sheet-footer', 'div'],
        ['footer dialog', 'dialog-footer', 'div'],
        ['footer panel', undefined, 'footer'],
    ])(
        'D-771: di dalam dialog dengan %s, jarak bawah = jarak tepi layar ke tepi atas footer; sisi lain tetap 16',
        (_name, slot, tag) => {
            const Footer = tag as 'div' | 'footer';

            render(
                <div role="dialog">
                    {field()}
                    <Footer data-test="footer" data-slot={slot} />
                </div>,
            );
            footerAt(FOOTER_TOP);

            fireEvent.click(screen.getByRole('button', { name: /Tanggal/ }));

            expect(padding()).toEqual({
                top: EDGE,
                left: EDGE,
                right: EDGE,
                bottom: SCREEN_HEIGHT - FOOTER_TOP,
            });
        },
    );

    it('D-771: footer sangat dekat tepi bawah layar: jarak bawah tidak kurang dari 16', () => {
        render(
            <div role="dialog">
                {field()}
                <div data-test="footer" data-slot="sheet-footer" />
            </div>,
        );
        footerAt(SCREEN_HEIGHT - 4);

        fireEvent.click(screen.getByRole('button', { name: /Tanggal/ }));

        expect(padding()).toEqual({
            top: EDGE,
            left: EDGE,
            right: EDGE,
            bottom: EDGE,
        });
    });

    it('D-771: di halaman biasa (tanpa dialog) jarak tabrakan 16 di semua sisi walau ada footer', () => {
        render(
            <>
                {field()}
                <div data-test="footer" data-slot="sheet-footer" />
            </>,
        );
        footerAt(FOOTER_TOP);

        fireEvent.click(screen.getByRole('button', { name: /Tanggal/ }));

        expect(padding()).toEqual({
            top: EDGE,
            left: EDGE,
            right: EDGE,
            bottom: EDGE,
        });
    });

    it('D-771: di dialog tanpa footer jarak tabrakan 16 di semua sisi', () => {
        render(<div role="dialog">{field()}</div>);

        fireEvent.click(screen.getByRole('button', { name: /Tanggal/ }));

        expect(padding()).toEqual({
            top: EDGE,
            left: EDGE,
            right: EDGE,
            bottom: EDGE,
        });
    });

    it('D-771: letak footer dibaca saat kalender dibuka, bukan saat dirender', () => {
        render(
            <div role="dialog">
                {field()}
                <div data-test="footer" data-slot="sheet-footer" />
            </div>,
        );
        const footer = footerAt(FOOTER_TOP);

        fireEvent.click(screen.getByRole('button', { name: /Tanggal/ }));
        expect((padding() as { bottom: number }).bottom).toBe(
            SCREEN_HEIGHT - FOOTER_TOP,
        );

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });
        vi.spyOn(footer, 'getBoundingClientRect').mockReturnValue({
            top: 600,
            bottom: 680,
            left: 0,
            right: 390,
            width: 390,
            height: 80,
            x: 0,
            y: 600,
            toJSON: () => ({}),
        });
        fireEvent.click(screen.getByRole('button', { name: /Tanggal/ }));

        expect((padding() as { bottom: number }).bottom).toBe(
            SCREEN_HEIGHT - 600,
        );
    });

    it('D-771: ukuran layar berubah saat kalender terbuka: jarak bawah dihitung ulang dan kalender tetap terbuka', () => {
        render(
            <div role="dialog">
                {field()}
                <div data-test="footer" data-slot="sheet-footer" />
            </div>,
        );
        const footer = footerAt(FOOTER_TOP);

        fireEvent.click(screen.getByRole('button', { name: /Tanggal/ }));
        expect((padding() as { bottom: number }).bottom).toBe(
            SCREEN_HEIGHT - FOOTER_TOP,
        );

        vi.stubGlobal('innerHeight', 500);
        vi.spyOn(footer, 'getBoundingClientRect').mockReturnValue({
            top: 420,
            bottom: 500,
            left: 0,
            right: 390,
            width: 390,
            height: 80,
            x: 0,
            y: 420,
            toJSON: () => ({}),
        });
        fireEvent(window, new Event('resize'));

        expect(padding()).toEqual({
            top: EDGE,
            left: EDGE,
            right: EDGE,
            bottom: 500 - 420,
        });
        expect(
            document.querySelector('[data-slot="popover-content"]'),
        ).not.toBeNull();
    });

    it('D-771: ukuran layar berubah saat kalender tertutup: letak footer tidak dibaca', () => {
        render(
            <div role="dialog">
                {field()}
                <div data-test="footer" data-slot="sheet-footer" />
            </div>,
        );
        const footer = footerAt(FOOTER_TOP);
        const read = vi.spyOn(footer, 'getBoundingClientRect');

        fireEvent(window, new Event('resize'));

        expect(read).not.toHaveBeenCalled();
    });

    it('D-771: pendengar ukuran layar dilepas saat kalender menutup', async () => {
        render(
            <div role="dialog">
                {field()}
                <div data-test="footer" data-slot="sheet-footer" />
            </div>,
        );
        const footer = footerAt(FOOTER_TOP);
        const read = vi.spyOn(footer, 'getBoundingClientRect');

        fireEvent.click(screen.getByRole('button', { name: /Tanggal/ }));
        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });
        await waitFor(() =>
            expect(
                document.querySelector('[data-slot="popover-content"]'),
            ).toBeNull(),
        );
        read.mockClear();

        fireEvent(window, new Event('resize'));

        expect(read).not.toHaveBeenCalled();
    });
});
