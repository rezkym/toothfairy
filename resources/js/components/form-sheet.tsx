import type { ReactNode } from 'react';
import { useEffect } from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { useIsPhone } from '@/hooks/use-is-phone';

export type Errors = Partial<Record<string, string>>;

/** Tinggi kontrol 44px di ponsel, 40px mulai tablet (design/04-components/01-buttons-forms.md §1, §11). */
export const CONTROL_SIZE = 'h-11 md:h-10';

/**
 * Atribut field yang menautkan pesan error (design/04-components/01-buttons-forms.md §5): `aria-invalid` + `aria-describedby`.
 * `helpIds` (satu id atau daftar) memuat teks bantuan isian; urutan deskripsi galat lalu bantuan dan bantuan tidak hilang saat
 * ada galat (design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis).
 */
export function errorProps(
    errors: Errors,
    field: string,
    helpIds: string | string[] = [],
) {
    const ids = [
        ...(errors[field] ? [`${field}-error`] : []),
        ...(Array.isArray(helpIds) ? helpIds : [helpIds]),
    ];

    return {
        'aria-invalid': errors[field] ? true : undefined,
        'aria-describedby': ids.length > 0 ? ids.join(' ') : undefined,
    } as const;
}

/**
 * Sheet dibuka lewat state (bukan SheetTrigger), jadi Radix tidak tahu pemicunya: fokus dikembalikan
 * manual ke tombol pemicu (`data-test`) setelah sheet tertutup (design/04-components/05-overlays-feedback.md §1, design/06-accessibility.md §Fokus keyboard).
 */
export function focusTrigger(event: Event, testId: string) {
    event.preventDefault();
    document.querySelector<HTMLElement>(`[data-test="${testId}"]`)?.focus();
}

/**
 * Setelah submit gagal, fokus pindah ke field error pertama (design/04-components/01-buttons-forms.md §5). `fields` berisi `id`
 * elemen sekaligus kunci error, urut seperti tampilan; berikan array konstan agar efek tidak berulang.
 */
export function FocusFirstError({
    errors,
    processing,
    fields,
}: {
    errors: Errors;
    processing: boolean;
    fields: string[];
}) {
    useEffect(() => {
        if (processing) {
            return;
        }

        const field = fields.find((name) => errors[name]);

        if (field) {
            document.getElementById(field)?.focus();
        }
    }, [errors, processing, fields]);

    return null;
}

/**
 * Sheet samping design/04-components/05-overlays-feedback.md §2: 440px dari kanan (radius 16 sisi dalam), ponsel penuh layar dari
 * bawah; judul 20px/600; isi bergulir; footer tombol menempel di bawah (D-71).
 */
export function FormSheet({
    open,
    onOpenChange,
    onCloseAutoFocus,
    title,
    description,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus?: (event: Event) => void;
    title: string;
    description?: ReactNode;
    children: ReactNode;
}) {
    const isPhone = useIsPhone();

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side={isPhone ? 'bottom' : 'right'}
                onCloseAutoFocus={onCloseAutoFocus}
                {...(description ? {} : { 'aria-describedby': undefined })}
                className={
                    isPhone
                        ? 'h-svh gap-0 border-t-0'
                        : 'w-full gap-0 rounded-l-2xl sm:max-w-110'
                }
            >
                <SheetHeader className="gap-1 p-4 pr-14 md:p-6 md:pr-14">
                    <SheetTitle className="text-xl font-semibold break-words">
                        {title}
                    </SheetTitle>
                    {description && (
                        <SheetDescription className="tabular-nums">
                            {description}
                        </SheetDescription>
                    )}
                </SheetHeader>
                {children}
            </SheetContent>
        </Sheet>
    );
}

/**
 * Tombol footer: penuh lebar & bertumpuk di ponsel (utama di atas), rata kanan di desktop (design/04-components/01-buttons-forms.md §11).
 * `saveLabel` bawaan "Simpan"; dipakai "Ajukan permintaan" oleh sheet permintaan delegasi (D-174).
 */
export function SheetActions({
    processing,
    saveTestId,
    cancelTestId,
    saveLabel = 'Simpan',
}: {
    processing: boolean;
    saveTestId: string;
    cancelTestId: string;
    saveLabel?: string;
}) {
    return (
        <SheetFooter className="mt-0 border-t border-border p-4 md:flex-row-reverse md:justify-start md:p-6">
            <Button type="submit" disabled={processing} data-test={saveTestId}>
                {processing && <Spinner />}
                {saveLabel}
            </Button>
            <SheetClose asChild>
                <Button
                    type="button"
                    variant="outline"
                    data-test={cancelTestId}
                >
                    Kembali
                </Button>
            </SheetClose>
        </SheetFooter>
    );
}
