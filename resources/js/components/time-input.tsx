import { Clock } from 'lucide-react';
import { useState } from 'react';
import type { ChangeEvent, ComponentProps, FocusEvent } from 'react';
import { Input } from '@/components/ui/input';
import {
    effectiveInputType,
    toDisplay,
    toTyped,
    toValue,
} from '@/lib/time-input-text';
import { cn } from '@/lib/utils';

/** Teks isian jam yang kosong (design/04-components/01-buttons-forms.md §9, D-766). */
export const TIME_INPUT_PLACEHOLDER = '--.--';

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
 * Isian jam formulir (design/04-components/01-buttons-forms.md §9, D-766, D-767, D-768): isian teks numerik `HH.mm` 24 jam yang sama di
 * semua peramban, dengan ikon jam di kiri. Penyuntingan teks ada di `lib/time-input-text.ts`. Nilai keluar `HH:mm`, `''` bila
 * kosong, selain itu teks apa adanya supaya server yang menolaknya. Terkontrol (`value` + `onChange`) atau tak terkontrol
 * (`defaultValue` + `name`).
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
        const native = event.nativeEvent;
        const inputType =
            native instanceof InputEvent
                ? effectiveInputType(
                      native.inputType,
                      native.data,
                      input.value,
                      text,
                  )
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
                // Tanpa atribut `maxLength`: peramban memotong teks sekaligus sebelum `onChange` ("02:30 PM" menjadi "02:30"); batasnya di `toTyped`.
                maxLength={undefined}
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
