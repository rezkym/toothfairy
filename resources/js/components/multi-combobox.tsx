import { Check, ChevronsUpDown, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import {
    Command,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    bottomCollisionPadding,
    POPOVER_EDGE_PADDING,
} from '@/lib/popover-collision';

export type ComboboxOption = { value: string; label: string };

type MultiComboboxProps = {
    /** Id tombol pemicu = kunci galat form (`FocusFirstError` mencarinya lewat `document.getElementById`). */
    id: string;
    /** Label yang tampak di atas pemicu. */
    label: ReactNode;
    /** Nama polos untuk pembaca layar, misalnya "Tindakan". */
    name: string;
    /** Butir yang boleh dipilih, sesuai urutan tampilnya. */
    options: ComboboxOption[];
    /** Butir terpilih lengkap dengan namanya; boleh memuat butir yang tidak ada di `options`. */
    value: ComboboxOption[];
    onChange: (value: ComboboxOption[]) => void;
    placeholder: string;
    searchLabel: string;
    emptyText: string;
    disabled?: boolean;
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
    'data-test'?: string;
};

/**
 * Kotak pilihan banyak (design/04-components/01-buttons-forms.md §12): label, tombol yang membuka daftar berpencarian, lalu
 * label terpilih yang bisa dilepas. Terkontrol saja dan tanpa input tersembunyi: formulir pemakai yang mengirim datanya.
 * Pemanggil membungkusnya bersama teks bantuan dan `InputError` dalam satu `grid gap-2`.
 */
export function MultiCombobox({
    id,
    label,
    name,
    options,
    value,
    onChange,
    placeholder,
    searchLabel,
    emptyText,
    disabled,
    'aria-invalid': ariaInvalid,
    'aria-describedby': ariaDescribedBy,
    'data-test': testId,
}: MultiComboboxProps) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [announcement, setAnnouncement] = useState('');
    const [bottomPadding, setBottomPadding] = useState(POPOVER_EDGE_PADDING);
    const trigger = useRef<HTMLButtonElement>(null);
    const searchInput = useRef<HTMLInputElement>(null);
    const selectedList = useRef<HTMLUListElement>(null);
    const selected = new Set(value.map((item) => item.value));
    const query = search.trim().toLowerCase();
    const matches = options.filter((option) =>
        option.label.toLowerCase().includes(query),
    );

    /** Letak footer dibaca saat daftar dibuka: sheet dan dialog bisa berbeda tinggi tiap kali. */
    function changeOpen(next: boolean): void {
        if (next) {
            setSearch('');
            setBottomPadding(bottomCollisionPadding(trigger.current));
        }

        setOpen(next);
    }

    /** Layar berubah ukuran atau diputar saat daftar terbuka: batas bawah dihitung ulang. */
    useEffect(() => {
        if (!open) {
            return;
        }

        const recalculate = () =>
            setBottomPadding(bottomCollisionPadding(trigger.current));

        window.addEventListener('resize', recalculate);

        return () => window.removeEventListener('resize', recalculate);
    }, [open]);

    function toggle(option: ComboboxOption): void {
        const removing = selected.has(option.value);

        onChange(
            removing
                ? value.filter((item) => item.value !== option.value)
                : [...value, option],
        );
        setAnnouncement(`${option.label} ${removing ? 'dilepas' : 'dipilih'}.`);
        setSearch('');
        // Menarik batang gulir memindahkan fokus ke daftar; sesudah memilih, ketikan harus masuk ke kotak cari lagi.
        searchInput.current?.focus();
    }

    /** Fokus pindah lebih dulu, selagi tombol tetangganya masih ada: tombol berikutnya, sebelumnya, atau pemicu. */
    function release(released: ComboboxOption, index: number): void {
        const buttons = selectedList.current?.querySelectorAll('button');

        (
            buttons?.[index + 1] ??
            buttons?.[index - 1] ??
            trigger.current
        )?.focus();
        onChange(value.filter((item) => item.value !== released.value));
        setAnnouncement(`${released.label} dilepas.`);
    }

    return (
        <>
            <Label id={`${id}-label`} htmlFor={id}>
                {label}
            </Label>
            <Popover open={open} onOpenChange={changeOpen}>
                <PopoverTrigger asChild>
                    <Button
                        ref={trigger}
                        id={id}
                        type="button"
                        variant="outline"
                        disabled={disabled}
                        data-test={testId}
                        aria-labelledby={`${id}-label ${id}-value`}
                        aria-invalid={ariaInvalid}
                        aria-describedby={ariaDescribedBy}
                        className="w-full justify-start text-base font-normal md:text-sm"
                    >
                        <span
                            id={`${id}-value`}
                            className="truncate text-muted-foreground"
                        >
                            {placeholder}
                        </span>
                        <ChevronsUpDown
                            aria-hidden
                            className="ml-auto opacity-50"
                        />
                    </Button>
                </PopoverTrigger>
                <PopoverContent
                    aria-label={name}
                    align="start"
                    collisionPadding={{
                        top: POPOVER_EDGE_PADDING,
                        left: POPOVER_EDGE_PADDING,
                        right: POPOVER_EDGE_PADDING,
                        bottom: bottomPadding,
                    }}
                    className="flex max-h-(--radix-popover-content-available-height) w-(--radix-popover-trigger-width) flex-col overflow-hidden p-0"
                >
                    <Command
                        label={searchLabel}
                        shouldFilter={false}
                        vimBindings={false}
                    >
                        <CommandInput
                            ref={searchInput}
                            placeholder={searchLabel}
                            value={search}
                            onValueChange={setSearch}
                        />
                        <div
                            role="status"
                            className="px-4 text-sm text-muted-foreground"
                        >
                            {matches.length === 0 && (
                                <p className="pb-3">{emptyText}</p>
                            )}
                        </div>
                        <CommandList label={name}>
                            {matches.map((option) => (
                                <CommandItem
                                    key={option.value}
                                    value={option.value}
                                    aria-checked={selected.has(option.value)}
                                    onSelect={() => toggle(option)}
                                    // Klik atau sentuhan tidak boleh memindahkan fokus dari kotak cari.
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                >
                                    <span className="min-w-0 break-words">
                                        {option.label}
                                    </span>
                                    {selected.has(option.value) && (
                                        <Check
                                            aria-hidden
                                            className="absolute right-2"
                                        />
                                    )}
                                </CommandItem>
                            ))}
                        </CommandList>
                    </Command>
                </PopoverContent>
            </Popover>
            {value.length > 0 && (
                <ul
                    ref={selectedList}
                    aria-label={`${name} terpilih`}
                    className="flex flex-wrap gap-2"
                >
                    {value.map((item, index) => (
                        <li
                            key={item.value}
                            className="flex max-w-full min-w-0 items-center gap-1 rounded-md bg-muted pl-3 text-sm text-foreground"
                        >
                            <span className="min-w-0 py-1 break-words">
                                {item.label}
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                disabled={disabled}
                                aria-label={`Lepas ${item.label}`}
                                onClick={() => release(item, index)}
                                className="shrink-0 md:size-8"
                            >
                                <X aria-hidden />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            <p aria-live="polite" className="sr-only">
                {announcement}
            </p>
        </>
    );
}
