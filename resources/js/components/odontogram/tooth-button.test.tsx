import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    draftEntry,
    toothConditions,
} from '@/components/odontogram/odontogram-fixture';
import { ToothButton } from '@/components/odontogram/tooth-button';
import { TooltipProvider } from '@/components/ui/tooltip';

// Harapan: design/04 §12 (tombol ≥ 40×40, nomor gigi 12px di atas/bawah, aria-label "Gigi 36, Karies, permukaan oklusal",
// singkatan label teks selama simbol kosong), design/07 §5 (warna bukan satu-satunya penanda), keputusan USER D-180 b
// (singkatan di overview; hover/fokus keyboard menampilkan teks lengkap tanpa menggeser tata letak).
const onOpen = vi.fn();

afterEach(() => {
    cleanup();
    onOpen.mockReset();
});

beforeEach(() => {
    // jsdom tidak punya ResizeObserver yang dipakai Radix Tooltip (pola link-account-dialog.test).
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

function renderTooth(
    entries = [draftEntry()],
    props: Partial<Parameters<typeof ToothButton>[0]> = {},
) {
    return render(
        <TooltipProvider>
            <ToothButton
                toothNumber={36}
                jaw="lower"
                entries={entries}
                conditions={toothConditions}
                tabIndex={0}
                onOpen={onOpen}
                onKeyDown={() => {}}
                {...props}
            />
        </TooltipProvider>,
    );
}

describe('ToothButton', () => {
    it('singkatan kondisi + aria-label lengkap + nomor gigi terlihat; berisi = data-filled', () => {
        renderTooth();
        const button = screen.getByRole('button', {
            name: 'Gigi 36, Karies (berlubang), permukaan oklusal/insisal',
        });

        expect(button.textContent).toBe('CAR');
        expect(button.dataset.filled).toBe('true');
        expect(button.className).toContain('size-11');
        expect(button.className).toContain('md:size-10');
        expect(screen.getByText('36', { selector: 'span' })).toBeTruthy();
    });

    it('seluruh gigi didahulukan; lebih dari satu kondisi → "+N"', () => {
        renderTooth([
            draftEntry(),
            draftEntry({
                surface: null,
                surface_label: 'Seluruh gigi',
                tooth_condition_id: 3,
                condition_label: 'Tambalan',
            }),
            draftEntry({ surface: 'mesial', surface_label: 'Mesial' }),
        ]);

        expect(screen.getByRole('button').textContent).toBe('TMB+1');
    });

    it('tanpa entri: tombol kosong, aria-label "belum ada kondisi"', () => {
        renderTooth([]);
        const button = screen.getByRole('button', {
            name: 'Gigi 36, belum ada kondisi',
        });

        expect(button.textContent).toBe('');
        expect(button.dataset.filled).toBe('false');
    });

    it('fokus keyboard menampilkan teks lengkap (tooltip) tanpa singkatan', async () => {
        renderTooth();
        fireEvent.focus(screen.getByRole('button'));

        const tooltip = await screen.findByRole('tooltip');
        expect(tooltip.textContent).toContain('Gigi 36');
        expect(tooltip.textContent).toContain(
            'Karies (berlubang) · Oklusal/Insisal',
        );
    });

    it('klik membuka dialog; kondisi tidak tersedia ditandai data-warning', () => {
        renderTooth([draftEntry({ tooth_condition_id: 99 })]);
        const button = screen.getByRole('button');
        fireEvent.click(button);

        expect(onOpen).toHaveBeenCalledWith(36);
        expect(button.dataset.warning).toBe('true');
        expect(button.textContent).toBe('KAR');
    });
    // D-192 (d): mode hanya-baca portal pasien — tanpa dialog, tanpa tepi warning "tidak tersedia"; label & tooltip tetap.
    it('readOnly: klik/Enter tidak membuka apa pun, tanpa tepi warning, aria-label lengkap tetap', () => {
        renderTooth([draftEntry({ tooth_condition_id: 999 })], {
            readOnly: true,
            onOpen: undefined,
        });

        const button = screen.getByRole('button', {
            name: 'Gigi 36, Karies (berlubang), permukaan oklusal/insisal',
        });
        fireEvent.click(button);
        expect(onOpen).not.toHaveBeenCalled();
        expect(button.dataset.warning).toBe('false');
        expect(button.className).not.toContain('border-warning-solid');
        expect(button.getAttribute('tabindex')).toBe('0');
    });

    // D-220 (7), D-228: warna klinik = garis kecil di tepi bawah tombol (penanda pelengkap, aria-hidden); singkatan tetap
    // penanda utama (design/07 §5, WCAG 1.4.1); latar tombol tidak berubah.
    describe('garis warna kondisi (D-220 7, D-228)', () => {
        const colored = toothConditions.map((condition) =>
            condition.id === 2
                ? { ...condition, color: '#D97706' }
                : condition.id === 3
                  ? { ...condition, color: '#FFFFFF' }
                  : condition,
        );
        const marker = () =>
            document.querySelector<HTMLElement>(
                '[data-test="tooth-condition-marker"]',
            );

        it('warna sah: garis aria-hidden membawa warna data; singkatan, aria-label, latar tetap', () => {
            renderTooth([draftEntry()], { conditions: colored });
            const button = screen.getByRole('button', {
                name: 'Gigi 36, Karies (berlubang), permukaan oklusal/insisal',
            });

            expect(marker()?.style.getPropertyValue('--condition-color')).toBe(
                '#D97706',
            );
            expect(marker()?.getAttribute('aria-hidden')).toBe('true');
            expect(marker()?.className).toContain('border-input');
            expect(button.contains(marker())).toBe(true);
            expect(button.textContent).toBe('CAR');
            expect(button.className).toContain('bg-primary-soft');
            expect(button.className).toContain('size-11');
        });

        it('color null atau tidak sah → tanpa garis', () => {
            renderTooth([draftEntry()]);
            expect(marker()).toBeNull();
            cleanup();

            renderTooth([draftEntry()], {
                conditions: toothConditions.map((condition) => ({
                    ...condition,
                    color: 'merah',
                })),
            });
            expect(marker()).toBeNull();
            expect(screen.getByRole('button').textContent).toBe('CAR');
        });

        it('beberapa kondisi: warna kondisi yang singkatannya tampil pertama (seluruh gigi didahulukan)', () => {
            renderTooth(
                [
                    draftEntry(),
                    draftEntry({
                        surface: null,
                        surface_label: 'Seluruh gigi',
                        tooth_condition_id: 3,
                        condition_label: 'Tambalan',
                    }),
                ],
                { conditions: colored },
            );

            expect(screen.getByRole('button').textContent).toBe('TMB+1');
            expect(marker()?.style.getPropertyValue('--condition-color')).toBe(
                '#FFFFFF',
            );
        });

        it('kondisi yang tampil pertama tanpa warna → tanpa garis walau kondisi lain berwarna', () => {
            renderTooth(
                [
                    draftEntry(),
                    draftEntry({
                        surface: null,
                        surface_label: 'Seluruh gigi',
                        tooth_condition_id: 1,
                        condition_label: 'Sehat/normal',
                    }),
                ],
                { conditions: colored },
            );

            expect(screen.getByRole('button').textContent).toBe('SOU+1');
            expect(marker()).toBeNull();
        });

        it('kondisi tidak tersedia → tanpa garis, tepi warning tetap', () => {
            renderTooth([draftEntry({ tooth_condition_id: 99 })], {
                conditions: colored,
            });

            expect(marker()).toBeNull();
            expect(screen.getByRole('button').dataset.warning).toBe('true');
        });
    });
});
