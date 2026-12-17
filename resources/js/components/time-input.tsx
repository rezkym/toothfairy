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

/** Teks hasil penyuntingan dan posisi kursor di dalamnya. */
type Typed = { text: string; caret: number };

/** Pemisah jam dan menit yang tampil. */
const SEPARATOR = '.';

/** Jumlah angka jam bila jam lengkap ("08", "23"); angka jam sah 0–23 dijaga `VALID_TIME`, bukan di sini. */
const HOUR_DIGITS = 2;

/** Angka pertama 3–9 tidak mungkin diikuti angka jam kedua yang sah, jadi langsung menjadi jam satu digit berawalan nol. */
const LONE_HOUR_DIGIT = /^[3-9]$/;

/**
 * Hanya angka dan titik yang tinggal (":" menjadi "."); pemisah yang diketik di samping pemisah yang sudah ada diabaikan.
 * Kursor dihitung ulang: jumlah karakter yang tinggal di kiri kursor semula.
 */
function sanitize(raw: string, caret: number): Typed {
    let text = '';
    let kept = 0;

    for (let index = 0; index < raw.length; index += 1) {
        const character = raw[index] === ':' ? SEPARATOR : raw[index];
        const ignored =
            !/[0-9.]/.test(character) ||
            (character === SEPARATOR && text.endsWith(SEPARATOR));

        if (!ignored) {
            text += character;
        }

        if (!ignored && index < caret) {
            kept += 1;
        }
    }

    return { text, caret: kept };
}

/**
 * Teks hanya angka: titik muncul begitu jam dua angka lengkap, dan angka pertama 3–9 menjadi jam satu digit berawalan nol
 * ("830" menjadi "08.30", "8" menjadi "08.", "083" menjadi "08.3"). Kursor tetap di belakang angka yang sama.
 */
function fromDigits({ text, caret }: Typed): Typed {
    const padded = LONE_HOUR_DIGIT.test(text.slice(0, 1));
    const hourDigits = padded ? 1 : HOUR_DIGITS;
    const hour = padded ? `0${text.slice(0, 1)}` : text.slice(0, HOUR_DIGITS);
    const hasSeparator = padded || text.length >= HOUR_DIGITS;
    const shaped = hasSeparator
        ? `${hour}${SEPARATOR}${text.slice(hourDigits)}`
        : text;

    // Posisi angka ke-`digit` di teks jadi: nol depan menggeser semua angka, titik otomatis menggeser angka sesudah jam.
    const positionOf = (digit: number): number =>
        digit + (padded ? 1 : 0) + (digit >= hourDigits ? 1 : 0);

    return {
        text: shaped,
        caret: caret === 0 ? 0 : positionOf(caret - 1) + 1,
    };
}

/** Teks yang sudah berpemisah: jam satu angka 3–9 diberi nol di depan, kecuali saat menghapus (supaya "08.30" bisa disunting menjadi "18.30"). */
function fromSeparated({ text, caret }: Typed, deleting: boolean): Typed {
    const hour = text.slice(0, text.indexOf(SEPARATOR));

    return !deleting && LONE_HOUR_DIGIT.test(hour)
        ? { text: `0${text}`, caret: caret > 0 ? caret + 1 : 0 }
        : { text, caret };
}

/**
 * Backspace tepat di belakang titik menghapus angka sebelum titik. Titik tetap bila menit masih ada atau jam sudah dua angka,
 * selain itu ikut hilang. Kursor tetap di tempat angka itu berada. `null` bila ubahan bukan Backspace di belakang titik.
 */
function backspaceBehindSeparator(
    raw: string,
    caret: number,
    previous: string,
    inputType: string,
): Typed | null {
    const removedSeparator =
        inputType === 'deleteContentBackward' &&
        caret > 0 &&
        /\d/.test(previous.charAt(caret - 1)) &&
        previous.charAt(caret) === SEPARATOR &&
        previous.slice(0, caret) + previous.slice(caret + 1) === raw;

    if (!removedSeparator) {
        return null;
    }

    const hour = previous.slice(0, caret - 1);
    const minutes = previous.slice(caret + 1);
    const separator =
        minutes !== '' || hour.length >= HOUR_DIGITS ? SEPARATOR : '';

    return { text: `${hour}${separator}${minutes}`, caret: hour.length };
}

/** Delete (maju) tepat di depan titik tidak mengubah apa pun: teks dan kursor semula. `null` bila ubahan bukan itu. */
function deleteForwardOfSeparator(
    raw: string,
    caret: number,
    previous: string,
    inputType: string,
): Typed | null {
    const removedSeparator =
        inputType === 'deleteContentForward' &&
        previous.charAt(caret) === SEPARATOR &&
        previous.slice(0, caret) + previous.slice(caret + 1) === raw;

    return removedSeparator ? { text: previous, caret } : null;
}

/**
 * Teks hasil ketikan dan posisi kursornya (design/04-components/01-buttons-forms.md §9, D-767). Teks tak sah tidak diubah menjadi
 * jam lain. `inputType` kosong (perubahan nilai lewat program, bukan ketikan peramban) tidak dianggap menghapus.
 */
function toTyped(
    raw: string,
    caret: number,
    previous: string,
    inputType: string,
): Typed {
    const unchanged =
        backspaceBehindSeparator(raw, caret, previous, inputType) ??
        deleteForwardOfSeparator(raw, caret, previous, inputType);

    if (unchanged) {
        return unchanged;
    }

    const cleaned = sanitize(raw, caret);
    const deleting = inputType.startsWith('delete');
    const shaped = cleaned.text.includes(SEPARATOR)
        ? fromSeparated(cleaned, deleting)
        : fromDigits(cleaned);

    // Kursor melompati titik yang menyusul jam dua angka ("0|.30" + 9 menjadi "09.|30"). Saat menghapus hanya bila titik itu karakter
    // terakhir ("08|." sesudah menit dihapus), supaya angka berikutnya tidak menempel di depan titik.
    const jumpsOverSeparator =
        shaped.caret === HOUR_DIGITS &&
        shaped.text.charAt(HOUR_DIGITS) === SEPARATOR &&
        (!deleting || shaped.text.length === HOUR_DIGITS + 1);

    return jumpsOverSeparator
        ? { text: shaped.text, caret: shaped.caret + 1 }
        : shaped;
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
 * Isian jam formulir (design/04-components/01-buttons-forms.md §9, D-766, D-767): isian teks numerik `HH.mm` 24 jam yang sama di semua
 * peramban (bukan kontrol `time` bawaan peramban yang mengikuti bahasa peramban), dengan ikon jam di kiri. Diketik: "830" dan "0830"
 * menjadi "08.30"; Backspace di belakang titik menghapus angka sebelum titik. Nilai keluar `HH:mm`; teks yang kosong keluar `''`, dan teks tak sah atau belum lengkap keluar apa adanya supaya server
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
        const input = event.currentTarget;
        const inputType =
            event.nativeEvent instanceof InputEvent
                ? event.nativeEvent.inputType
                : '';
        const { text: typed, caret } = toTyped(
            input.value,
            input.selectionStart ?? input.value.length,
            text,
            inputType,
        );
        const next = toValue(typed);

        // Hasilnya ditulis ke elemen sebelum React merender: nilai elemen sudah sama dengan state, jadi React tidak menyentuhnya
        // dan kursor tidak loncat ke akhir (juga saat ketikan ditolak dan state tidak berubah).
        input.value = typed;
        input.setSelectionRange(caret, caret);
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
