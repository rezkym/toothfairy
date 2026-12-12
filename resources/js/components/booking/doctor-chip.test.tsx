import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { DoctorChips } from '@/components/booking/doctor-chip';

// Harapan dari domains/04-booking/ui.md §3.1 dan D-106 butir 1/3: radiogroup + role=radio + aria-checked (bukan aria-pressed).
const DOCTORS = [
    { id: 1, display_name: 'drg. Rina Wijaya', remaining_capacity: 5 },
    { id: 2, display_name: 'drg. Budi', remaining_capacity: 0 },
    { id: 3, display_name: 'drg. Heidi Mariska', remaining_capacity: 2 },
];

afterEach(() => cleanup());

function renderChips({
    doctors = DOCTORS,
    value = 1,
    onChange = () => {},
}: {
    doctors?: typeof DOCTORS;
    value?: number | null;
    onChange?: (id: number) => void;
} = {}) {
    return render(
        <DoctorChips
            doctors={doctors}
            branchName="Cabang Utama"
            value={value}
            onChange={onChange}
        />,
    );
}

function ControlledChips({ onChange }: { onChange: (id: number) => void }) {
    const [value, setValue] = useState<number | null>(1);

    return (
        <DoctorChips
            doctors={DOCTORS}
            branchName="Cabang Utama"
            value={value}
            onChange={(id) => {
                setValue(id);
                onChange(id);
            }}
        />
    );
}

function chip(name: RegExp | string): HTMLElement {
    return screen.getByRole('radio', { name });
}

describe('DoctorChips — tampilan (domains/04-booking/ui.md §3.1)', () => {
    it('berupa radiogroup bernama "Pilih dokter" dengan satu radio per dokter', () => {
        renderChips();

        expect(
            screen.getByRole('radiogroup', { name: 'Pilih dokter' }),
        ).toBeTruthy();
        expect(screen.getAllByRole('radio')).toHaveLength(3);
    });

    it('menampilkan "drg. Nama" dan "Cabang · x sisa", termasuk 0 sisa', () => {
        renderChips();

        expect(chip(/drg\. Rina Wijaya/).textContent).toContain(
            'Cabang Utama · 5 sisa',
        );
        expect(chip(/drg\. Budi/).textContent).toContain(
            'Cabang Utama · 0 sisa',
        );
    });

    it('menampilkan inisial nama tanpa awalan "drg."', () => {
        renderChips();

        expect(chip(/drg\. Rina Wijaya/).textContent).toContain('RW');
        expect(chip(/drg\. Heidi Mariska/).textContent).toContain('HM');
        expect(chip(/drg\. Budi/).textContent?.startsWith('B')).toBe(true);
    });

    it('inisial tidak ikut dibaca sebagai nama (aria-hidden)', () => {
        renderChips();

        expect(chip(/drg\. Rina Wijaya/).getAttribute('aria-label')).toBeNull();
        expect(
            chip(/drg\. Rina Wijaya/).querySelector('[aria-hidden="true"]')
                ?.textContent,
        ).toBe('RW');
    });

    it('chip terpilih memakai aria-checked, latar --primary-soft dan border --primary; bukan aria-pressed', () => {
        renderChips({ value: 3 });

        const selected = chip(/drg\. Heidi Mariska/);
        const other = chip(/drg\. Rina Wijaya/);

        expect(selected.getAttribute('aria-checked')).toBe('true');
        expect(selected.classList.contains('bg-primary-soft')).toBe(true);
        expect(selected.classList.contains('border-primary')).toBe(true);
        expect(other.getAttribute('aria-checked')).toBe('false');
        expect(other.classList.contains('bg-primary-soft')).toBe(false);
        expect(selected.hasAttribute('aria-pressed')).toBe(false);
    });

    it('bila hanya satu dokter, chip tetap tampil dan terpilih otomatis', () => {
        renderChips({ doctors: [DOCTORS[1]], value: null });

        expect(screen.getAllByRole('radio')).toHaveLength(1);
        expect(chip(/drg\. Budi/).getAttribute('aria-checked')).toBe('true');
    });

    it('tidak menampilkan apa pun bila tidak ada dokter', () => {
        renderChips({ doctors: [], value: null });

        expect(screen.queryByRole('radiogroup')).toBeNull();
    });
});

describe('DoctorChips — memilih', () => {
    it('klik memanggil onChange dengan id dokter', () => {
        const onChange = vi.fn();
        renderChips({ onChange });

        fireEvent.click(chip(/drg\. Budi/));

        expect(onChange).toHaveBeenCalledWith(2);
    });

    it('hanya chip terpilih yang ada di urutan Tab; tanpa pilihan, chip pertama', () => {
        const { unmount } = renderChips({ value: 3 });

        expect(chip(/drg\. Heidi/).getAttribute('tabindex')).toBe('0');
        expect(chip(/drg\. Rina/).getAttribute('tabindex')).toBe('-1');
        unmount();

        renderChips({ value: null });
        expect(chip(/drg\. Rina/).getAttribute('tabindex')).toBe('0');
        expect(chip(/drg\. Budi/).getAttribute('tabindex')).toBe('-1');
    });

    it('panah kanan memilih dokter berikutnya dan memindahkan fokus', () => {
        const onChange = vi.fn();
        render(<ControlledChips onChange={onChange} />);

        chip(/drg\. Rina/).focus();
        fireEvent.keyDown(chip(/drg\. Rina/), { key: 'ArrowRight' });

        expect(onChange).toHaveBeenCalledWith(2);
        expect(document.activeElement).toBe(chip(/drg\. Budi/));
        expect(chip(/drg\. Budi/).getAttribute('aria-checked')).toBe('true');
    });

    it('panah kiri memilih dokter sebelumnya', () => {
        const onChange = vi.fn();
        render(<ControlledChips onChange={onChange} />);

        chip(/drg\. Rina/).focus();
        fireEvent.keyDown(chip(/drg\. Rina/), { key: 'ArrowRight' });
        fireEvent.keyDown(chip(/drg\. Budi/), { key: 'ArrowLeft' });

        expect(onChange).toHaveBeenLastCalledWith(1);
        expect(document.activeElement).toBe(chip(/drg\. Rina/));
    });

    it('panah berputar di ujung daftar seperti radiogroup standar', () => {
        const onChange = vi.fn();
        render(<ControlledChips onChange={onChange} />);

        chip(/drg\. Rina/).focus();
        fireEvent.keyDown(chip(/drg\. Rina/), { key: 'ArrowLeft' });

        expect(onChange).toHaveBeenCalledWith(3);
        expect(document.activeElement).toBe(chip(/drg\. Heidi/));
    });

    it('tidak menangani tombol selain panah kiri/kanan', () => {
        const onChange = vi.fn();
        renderChips({ onChange });

        fireEvent.keyDown(chip(/drg\. Rina/), { key: 'ArrowDown' });

        expect(onChange).not.toHaveBeenCalled();
    });
});
