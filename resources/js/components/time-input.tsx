import { Clock } from 'lucide-react';
import { useState } from 'react';
import type { ChangeEvent, ComponentProps, FocusEvent } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/** Teks isian jam yang kosong (design/04-components/01-buttons-forms.md §9, D-766). */
export const TIME_INPUT_PLACEHOLDER = '--.--';

/** Jam sah: jam 0–23 (satu atau dua angka) dan menit 00–59, dipisah titik. */
const VALID_TIME = /^(0?\d|1\d|2[0-3])\.([0-5]\d)$/;

/** Jam dan menit dua angka dari teks yang sah, atau `null` bila teks kosong, belum lengkap, atau tidak sah. */
function parseTime(text: string): { hour: string; minute: string } | null {
    const match = VALID_TIME.exec(text);

    return match ? { hour: match[1].padStart(2, '0'), minute: match[2] } : null;
}

/** Teks yang tampil untuk sebuah nilai: `HH:mm` menjadi `HH.mm`; nilai lain tampil apa adanya. */
function toDisplay(value: string): string {
    const time = parseTime(value.replace(':', '.'));

    return time ? `${time.hour}.${time.minute}` : value;
}

/** Nilai untuk pemanggil dan server: `HH:mm` bila teks sah; selain itu teks apa adanya (kosong tetap kosong). */
function toValue(text: string): string {
    const time = parseTime(text);

    return time ? `${time.hour}:${time.minute}` : text;
}

/**
 * Teks hasil ketikan: hanya angka dan titik yang tinggal, ":" menjadi ".", dan bila belum ada pemisah titik disisipkan
 * setelah dua angka ("0830" menjadi "08.30"). Teks tak sah tidak diubah menjadi jam lain.
 */
function toTyped(raw: string): string {
    const text = raw.replace(/[^0-9.:]/g, '').replace(/:/g, '.');

    return text.length > 2 && !text.includes('.')
        ? `${text.slice(0, 2)}.${text.slice(2)}`
        : text;
}

type TimeInputProps = Omit<
    ComponentProps<'input'>,
    | 'type'
    | 'step'
    | 'inputMode'
    | 'maxLength'
    | 'min'
    | 'max'
    | 'placeholder'
    | 'name'
    | 'value'
    | 'defaultValue'
    | 'onChange'
> & {
    /** Terkontrol: `HH:mm`, `''` bila kosong. Bersama `onChange`. */
    value?: string;
    /** Tak terkontrol: nilai awal `HH:mm`, dikirim lewat isian tersembunyi `name`. */
    defaultValue?: string;
    /** Dipanggil pada tiap ketikan: `HH:mm` bila teks sah, `''` bila kosong, selain itu teks apa adanya. */
    onChange?: (value: string) => void;
    /** Bila ada, isian tersembunyi `name` menyertakan nilai ke `FormData`; isian yang terlihat tidak ber-`name`. */
    name?: string;
};

/**
 * Isian jam formulir (design/04-components/01-buttons-forms.md §9, D-766): isian teks numerik `HH.mm` 24 jam yang sama di semua
 * peramban (bukan kontrol `time` bawaan peramban yang mengikuti bahasa peramban), dengan ikon jam di kiri. Diketik: "0830" menjadi
 * "08.30". Nilai keluar `HH:mm`; teks yang kosong keluar `''`, dan teks tak sah atau belum lengkap keluar apa adanya supaya server
 * yang menolaknya. Terkontrol (`value` + `onChange`) atau tak terkontrol (`defaultValue` + `name`).
 */
export function TimeInput({
    value,
    defaultValue = '',
    onChange,
    name,
    disabled,
    className,
    onBlur,
    ...props
}: TimeInputProps) {
    const [text, setText] = useState(toDisplay(value ?? defaultValue));
    const [current, setCurrent] = useState(value ?? defaultValue);

    // Nilai terkontrol yang berubah dari luar (bukan dari ketikan di sini) mengganti tampilan.
    if (value !== undefined && value !== current) {
        setCurrent(value);
        setText(toDisplay(value));
    }

    function change(event: ChangeEvent<HTMLInputElement>): void {
        const typed = toTyped(event.target.value);
        const next = toValue(typed);

        setText(typed);
        setCurrent(next);
        onChange?.(next);
    }

    function blur(event: FocusEvent<HTMLInputElement>): void {
        setText(toDisplay(toValue(text)));
        onBlur?.(event);
    }

    return (
        <div className="relative">
            <Clock
                aria-hidden
                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                {...props}
                type="text"
                step={undefined}
                inputMode="numeric"
                autoComplete="off"
                maxLength={5}
                placeholder={TIME_INPUT_PLACEHOLDER}
                disabled={disabled}
                value={text}
                onChange={change}
                onBlur={blur}
                className={cn('pl-10 tabular-nums', className)}
            />
            {name !== undefined && (
                <input
                    type="hidden"
                    name={name}
                    value={current}
                    disabled={disabled}
                />
            )}
        </div>
    );
}
