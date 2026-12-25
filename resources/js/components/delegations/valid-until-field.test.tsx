import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { ValidUntilField } from '@/components/delegations/delegation-form-fields';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';

const pageState = vi.hoisted(() => ({
    defaultMaxValidUntil: '2036-12-20T09:00:00.000000Z',
    maxDelegationValidUntil: '2036-12-20T09:00:00.000000Z',
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            maxDelegationValidUntil: pageState.maxDelegationValidUntil,
            clinicTimezone: 'Asia/Jakarta',
        },
    }),
}));

beforeEach(() => {
    pageState.maxDelegationValidUntil = pageState.defaultMaxValidUntil;
    stubMatchMedia();
    // Rabu 2036-12-10 10.00 WIB (03.00 UTC): kalender terbuka di Desember 2036, bulan batas (2036-12-20).
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2036-12-10T03:00:00Z'));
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
    pageState.maxDelegationValidUntil = pageState.defaultMaxValidUntil;
    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

function renderField(errors: Record<string, string>, timeZone: string | null) {
    return render(
        <ValidUntilField
            id="valid_until"
            value=""
            onChange={() => {}}
            timeZone={timeZone}
            errors={errors}
        />,
    );
}

// design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan; bantuan tidak hilang saat galat.
describe('ValidUntilField aria-describedby (urutan galat lalu bantuan)', () => {
    it('tanpa galat: hanya bantuan zona, tanpa aria-invalid', () => {
        renderField({}, 'Asia/Makassar');

        const input = screen.getByLabelText('Berlaku sampai');

        expect(input.getAttribute('aria-describedby')).toBe('valid_until-help');
        expect(input.hasAttribute('aria-invalid')).toBe(false);
    });

    it('dengan galat: galat lalu bantuan, bantuan tetap ada di DOM', () => {
        renderField({ valid_until: 'Tanggal tidak valid.' }, 'Asia/Makassar');

        const input = screen.getByLabelText('Berlaku sampai');

        expect(input.getAttribute('aria-describedby')).toBe(
            'valid_until-error valid_until-help',
        );
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(document.getElementById('valid_until-help')).not.toBeNull();
    });

    it('tanpa pilihan cabang (tanpa bantuan): tanpa galat tanpa atribut, dengan galat hanya galat', () => {
        const { unmount } = renderField({}, null);

        expect(
            screen
                .getByLabelText('Berlaku sampai')
                .hasAttribute('aria-describedby'),
        ).toBe(false);
        unmount();

        renderField({ valid_until: 'Tanggal tidak valid.' }, null);

        expect(
            screen
                .getByLabelText('Berlaku sampai')
                .getAttribute('aria-describedby'),
        ).toBe('valid_until-error');
    });
});

/** Pemanggil terkendali seperti sheet delegasi: nilai luar satu string `YYYY-MM-DDTHH:mm`. */
function Controlled({
    onChange,
    timeZone = 'Asia/Makassar',
    errors = {},
}: {
    onChange: (value: string) => void;
    timeZone?: string | null;
    errors?: Record<string, string>;
}) {
    const [value, setValue] = useState('');

    return (
        <ValidUntilField
            id="valid_until"
            value={value}
            onChange={(next) => {
                onChange(next);
                setValue(next);
            }}
            timeZone={timeZone}
            errors={errors}
        />
    );
}

function dateButton(): HTMLButtonElement {
    return document.getElementById('valid_until') as HTMLButtonElement;
}

function timeInput(): HTMLInputElement {
    return document.getElementById('valid_until-time') as HTMLInputElement;
}

function dayButton(label: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${label}(,|$)`),
    })[0] as HTMLButtonElement;
}

// PK-65b, design/04-components/01-buttons-forms.md §9 dan D-761, domains/06-clinical-records/ui.md §2.6: "Berlaku sampai" adalah satu kelompok: isian
// tanggal berkalender (label "Berlaku sampai", batas hari terakhir dari server) lalu isian jam (label "Jam"). Nilai luar tetap satu string
// `YYYY-MM-DDTHH:mm`, kosong bila salah satu bagian kosong (server yang menolak).
describe('ValidUntilField tanggal dan jam (PK-65b)', () => {
    it('PK-65b: tombol tanggal ber-id sama dengan kunci galat dan berlabel "Berlaku sampai"; isian jam ber-id {id}-time berlabel "Jam"; tanpa datetime-local', () => {
        render(<Controlled onChange={() => {}} />);

        expect(dateButton().tagName).toBe('BUTTON');
        expect(dateButton().textContent).toBe('Pilih tanggal');
        expect(screen.getByLabelText('Berlaku sampai')).toBe(dateButton());
        expect(timeInput().type).toBe('text');
        expect(timeInput().getAttribute('inputmode')).toBe('numeric');
        expect(timeInput().value).toBe('');
        expect(timeInput().hasAttribute('step')).toBe(false);
        expect(screen.getByLabelText('Jam')).toBe(timeInput());
        expect(
            timeInput()
                .parentElement!.querySelector('svg')
                ?.getAttribute('class'),
        ).toContain('lucide-clock');
        expect(
            document.querySelector('input[type="datetime-local"]'),
        ).toBeNull();
        expect(document.querySelector('input[type="date"]')).toBeNull();
    });

    it('PK-65b: tanggal dan jam berdampingan mulai 768 px, bertumpuk di ponsel', () => {
        render(<Controlled onChange={() => {}} />);
        const pair = timeInput().closest('.grid.gap-4')!;

        expect(pair.className).toContain('md:grid-cols-2');
        expect(pair.contains(dateButton())).toBe(true);
    });

    it('PK-65b: tanggal dulu lalu jam: nilai luar kosong sampai keduanya terisi, lalu YYYY-MM-DDTHH:mm', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        fireEvent.click(dateButton());
        fireEvent.click(dayButton('15 Desember 2036'));

        expect(onChange).toHaveBeenLastCalledWith('');
        expect(dateButton().textContent).toBe('15 Des 2036');

        fireEvent.change(timeInput(), { target: { value: '17:00' } });

        expect(onChange).toHaveBeenLastCalledWith('2036-12-15T17:00');
    });

    it('PK-65b: jam dulu lalu tanggal: tanggal yang dipilih kemudian melengkapi nilai, jam tidak hilang', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        fireEvent.change(timeInput(), { target: { value: '08:30' } });
        expect(onChange).toHaveBeenLastCalledWith('');

        fireEvent.click(dateButton());
        fireEvent.click(dayButton('12 Desember 2036'));

        expect(timeInput().value).toBe('08.30');
        expect(onChange).toHaveBeenLastCalledWith('2036-12-12T08:30');
    });

    it('PK-65b: jam dikosongkan setelah keduanya terisi: nilai luar kosong, tanggal tetap tampil', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        fireEvent.click(dateButton());
        fireEvent.click(dayButton('15 Desember 2036'));
        fireEvent.change(timeInput(), { target: { value: '17:00' } });
        fireEvent.change(timeInput(), { target: { value: '' } });

        expect(onChange).toHaveBeenLastCalledWith('');
        expect(dateButton().textContent).toBe('15 Des 2036');
    });

    it('PK-65b: nilai awal dari pemanggil dipecah ke tanggal dan jam', () => {
        render(
            <ValidUntilField
                id="valid_until"
                value="2036-12-15T17:30"
                onChange={() => {}}
                timeZone="Asia/Makassar"
                errors={{}}
            />,
        );

        expect(dateButton().textContent).toBe('15 Des 2036');
        expect(timeInput().value).toBe('17.30');
    });

    it('PK-65b: batas dari server dalam zona cabang: hari batas aktif, hari sesudahnya nonaktif, tanpa "Hapus tanggal"', () => {
        render(<Controlled onChange={() => {}} />);

        fireEvent.click(dateButton());

        expect(dayButton('20 Desember 2036').disabled).toBe(false);
        expect(dayButton('21 Desember 2036').disabled).toBe(true);
        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });

    it('PK-65b: tanpa pilihan cabang batas memakai zona klinik (Jakarta); jam tidak diberi batas', () => {
        // 20 Des 23.30 WIB tetapi 21 Des 00.30 WITA: hanya zona Jakarta yang membuat 21 Desember nonaktif.
        pageState.maxDelegationValidUntil = '2036-12-20T16:30:00.000000Z';
        render(<Controlled onChange={() => {}} timeZone={null} />);

        fireEvent.click(dateButton());

        expect(dayButton('20 Desember 2036').disabled).toBe(false);
        expect(dayButton('21 Desember 2036').disabled).toBe(true);
        expect(timeInput().hasAttribute('max')).toBe(false);
    });

    it('PK-65b: galat server memberi aria-invalid dan aria-describedby (galat lalu bantuan) pada tanggal DAN jam', () => {
        render(
            <Controlled
                onChange={() => {}}
                errors={{ valid_until: 'Tanggal tidak valid.' }}
            />,
        );

        for (const element of [dateButton(), timeInput()]) {
            expect(element.getAttribute('aria-invalid')).toBe('true');
            expect(element.getAttribute('aria-describedby')).toBe(
                'valid_until-error valid_until-help',
            );
        }
        expect(document.getElementById('valid_until-help')?.textContent).toBe(
            'Waktu setempat cabang (WITA).',
        );
        expect(document.getElementById('valid_until-error')?.textContent).toBe(
            'Tanggal tidak valid.',
        );
    });
});
